<?php

namespace App\Services\Agents;

use App\Models\Agent;
use App\Models\AgentAction;
use App\Models\AgentEvent;
use App\Models\ThirdPartner;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * « Créer le fournisseur Espace Équipement » (ou « nouveau client … ») : la fiche est PROPOSÉE, puis créée au clic.
 * Le clic permet de relire le nom avant qu'il n'entre dans la base (faute de frappe, doublon). Aucun modèle de langage.
 *
 * Coordonnées facultatives à la suite du nom : « …, tél 0522 00 00 00, ICE 001234567000089, email a@b.ma, ville Casablanca ».
 */
class ThirdPartnerAssistant
{
    public const TYPE = 'tiers_creation';

    /** La phrase doit COMMENCER par le verbe (ou « nouveau ») suivi du mot fournisseur / client : « créer une facture pour le client X » n'en est pas une. */
    private const REQUEST = '/^\s*(?:(?:peux[- ]tu|pouvez[- ]vous|merci de|svp|stp)\s+)?(?:(?:cr[ée]+[a-z]*|ajoute[rz]?|enregistre[rz]?)\s+(?:(?:le|la|un|une|ce|mon|nouveau|nouvel|nouvelle)\s+)*|(?:nouveau|nouvel|nouvelle)\s+)(fournisseur|client)(?![\p{L}])(.*)$/iu';

    /** Étiquette écrite => colonne. */
    private const FIELDS = [
        'ice' => 'tp_Ice_Number', 'tel' => 'tp_phone', 'tél' => 'tp_phone', 'telephone' => 'tp_phone', 'téléphone' => 'tp_phone',
        'email' => 'tp_email', 'e-mail' => 'tp_email', 'mail' => 'tp_email', 'ville' => 'tp_city', 'adresse' => 'tp_address',
    ];

    private const LABELS = ['tp_Ice_Number' => 'ICE', 'tp_phone' => 'Téléphone', 'tp_email' => 'E-mail', 'tp_city' => 'Ville', 'tp_address' => 'Adresse'];

    /** La phrase demande-t-elle la création d'un tiers ? */
    public function matches(string $text): bool
    {
        // « ajoute le fournisseur X au produit Y » rattache un fournisseur existant : ce n'est pas une création.
        return preg_match(self::REQUEST, $text, $m) === 1
            && !preg_match('/\s(au|aux|à la|a la|dans|sur)\s+(la\s+|le\s+|les\s+)?(produit|article|fiche|liste|facture|devis|bon)/iu', $m[2]);
    }

    public function propose(User $admin, string $text): array
    {
        preg_match(self::REQUEST, $text, $m);
        $role = mb_strtolower($m[1]) === 'client' ? 'customer' : 'supplier';
        $word = $role === 'customer' ? 'client' : 'fournisseur';

        [$name, $fields] = $this->parse($m[2]);
        if (mb_strlen($name) < 2) {
            return $this->reply("Quel est le nom du {$word} ? Par exemple : « créer le {$word} Espace Équipement ». Vous pouvez ajouter « , tél …, ICE …, email …, ville … ».");
        }

        $check = Validator::make(['tp_title' => $name] + $fields, ['tp_title' => 'max:255', 'tp_email' => 'nullable|email|max:255', 'tp_phone' => 'nullable|max:50', 'tp_Ice_Number' => 'nullable|max:50', 'tp_city' => 'nullable|max:100', 'tp_address' => 'nullable|max:500']);
        if ($check->fails()) {
            return $this->reply('Je ne peux pas préparer cette fiche : ' . $check->errors()->first(), error: true);
        }

        if ($existing = $this->existing($name, $role)) {
            return $this->already($existing, $role);
        }

        $similar = $this->similar($name);
        $event = AgentEvent::create([
            'type'     => self::TYPE,
            'source'   => 'orchestrator',
            'status'   => AgentEvent::STATUS_ROUTED,
            'agent_id' => Agent::where('domain', $role === 'customer' ? 'ventes' : 'achats')->value('id'),
            'payload'  => ['text' => "Nouveau {$word} : {$name}", 'name' => $name, 'role' => $role, 'fields' => $fields, 'requested_by' => $admin->name],
        ]);

        $details = '';
        foreach ($fields as $column => $value) {
            $details .= "\n• " . self::LABELS[$column] . " : {$value}";
        }

        return $this->reply(
            "Fiche {$word} à créer (lot #{$event->id}) :\n\n• Nom : {$name}{$details}"
            . ($similar !== [] ? "\n\nAttention, des noms proches existent déjà : " . implode(', ', $similar) . '.' : '')
            . "\n\nVérifiez l'orthographe du nom. Pour corriger, ignorez ce lot et redemandez avec le bon nom.",
            suggestions: [['label' => "Créer le {$word}", 'text' => "applique le lot #{$event->id}"], ['label' => 'Ignorer', 'text' => "ignore le lot #{$event->id}"]],
            eventId: $event->id,
        );
    }

    public function apply(User $admin, AgentEvent $event): array
    {
        $payload = $event->payload ?? [];
        $name = (string) $payload['name'];
        $role = (string) $payload['role'];
        $word = $role === 'customer' ? 'client' : 'fournisseur';

        // La fiche a pu être créée entre la proposition et le clic.
        if ($existing = $this->existing($name, $role)) {
            $event->update(['status' => AgentEvent::STATUS_REJECTED]);

            return $this->already($existing, $role);
        }

        $partner = ThirdPartner::create(['tp_title' => $name, 'tp_Role' => $role, 'tp_status' => true] + ($payload['fields'] ?? []));

        $event->update(['status' => AgentEvent::STATUS_DONE, 'payload' => array_merge($payload, ['third_partner_id' => $partner->id, 'applied_by' => $admin->name])]);
        AgentAction::create(['agent_id' => $event->agent_id, 'event_id' => $event->id, 'action' => 'third_partner_created', 'level' => 'approval', 'input' => ['requested_by' => $payload['requested_by'] ?? null], 'result' => ['third_partner_id' => $partner->id, 'name' => $name]]);

        return $this->reply(ucfirst($word) . " « {$name} » créé" . ($partner->tp_code ? " (code {$partner->tp_code})" : '') . '. Complétez sa fiche si besoin.', links: [$this->link($role)], eventId: $event->id);
    }

    /** @return array{0: string, 1: array<string, string>} le nom et les coordonnées écrites après lui */
    private function parse(string $rest): array
    {
        $labels = implode('|', array_map(fn ($l) => preg_quote($l, '/'), array_keys(self::FIELDS)));
        $parts = preg_split('/(?:\s*[,;]\s*|\s+)(' . $labels . ')(?![\p{L}])\s*[:=]?\s*/iu', $rest, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [''];

        $name = trim((string) array_shift($parts), " \t\n\r:,;.!?\"'«»-");
        $name = trim(preg_replace('/^(nomm[ée]e?|appel[ée]e?|qui s\'appelle)\s+/iu', '', $name) ?? $name);
        if ($name !== '' && $name === mb_strtolower($name)) {
            $name = Str::title($name);
        }

        $fields = [];
        for ($i = 0; $i + 1 < count($parts); $i += 2) {
            $value = trim($parts[$i + 1], " \t\n\r:,;.");
            if ($value !== '') {
                $fields[self::FIELDS[mb_strtolower($parts[$i])]] = $value;
            }
        }

        return [$name, $fields];
    }

    /** Une fiche du même nom (sans tenir compte des majuscules) et du même rôle, corbeille comprise. */
    private function existing(string $name, string $role): ?ThirdPartner
    {
        return ThirdPartner::withTrashed()->whereRaw('LOWER(tp_title) = ?', [mb_strtolower($name)])->whereIn('tp_Role', [$role, 'both'])->first();
    }

    /** @return array<int, string> fiches dont le nom ressemble à celui demandé (trois au plus) */
    private function similar(string $name): array
    {
        $key = fn (string $s) => preg_replace('/[^a-z0-9]+/', '', Str::lower(Str::ascii($s))) ?? '';
        $wanted = $key($name);

        return ThirdPartner::query()->pluck('tp_title')->filter(function ($title) use ($key, $wanted) {
            $other = $key((string) $title);
            similar_text($wanted, $other, $percent);

            return $other !== '' && $percent >= 80;
        })->unique()->take(3)->values()->all();
    }

    private function already(ThirdPartner $partner, string $role): array
    {
        $word = $role === 'customer' ? 'client' : 'fournisseur';
        $where = $partner->trashed() ? ' Il est dans la corbeille : restaurez-le plutôt que de le recréer.' : '';

        return $this->reply("Le {$word} « {$partner->tp_title} » existe déjà : je n'ai rien créé.{$where}", links: [$this->link($role)]);
    }

    /** @return array{label: string, to: string} */
    private function link(string $role): array
    {
        return $role === 'customer' ? ['label' => 'Clients', 'to' => '/customers'] : ['label' => 'Fournisseurs', 'to' => '/suppliers'];
    }

    /**
     * @param array<int, array{label: string, to: string}> $links
     * @param array<int, array{label: string, text: string}> $suggestions
     * @return array{body: string, meta: array<string, mixed>}
     */
    private function reply(string $body, array $links = [], array $suggestions = [], bool $error = false, ?int $eventId = null): array
    {
        return ['body' => $body, 'meta' => array_filter([
            'intent'      => 'third_partner',
            'links'       => $links ?: null,
            'suggestions' => $suggestions ?: null,
            'error'       => $error ?: null,
            'event_id'    => $eventId,
        ], fn ($v) => $v !== null)];
    }
}

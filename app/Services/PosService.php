<?php

namespace App\Services;

use App\Models\CashAccount;
use App\Models\CashCategory;
use App\Models\CashTransaction;
use App\Models\DocumentHeader;
use App\Models\Payment;
use App\Models\PosSession;
use App\Models\PosTerminal;
use App\Models\Product;
use App\Models\Setting;
use App\Models\ThirdPartner;
use App\Repositories\Contracts\DocumentFooterRepositoryInterface;
use App\Repositories\Contracts\DocumentHeaderRepositoryInterface;
use App\Repositories\Contracts\DocumentIncrementorRepositoryInterface;
use App\Repositories\Contracts\DocumentLigneRepositoryInterface;
use App\Repositories\Contracts\PosSessionRepositoryInterface;
use App\Repositories\Contracts\WarehouseStockRepositoryInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PosService
{
    public function __construct(
        private PosSessionRepositoryInterface $sessions,
        private DocumentHeaderRepositoryInterface $documents,
        private DocumentIncrementorRepositoryInterface $incrementors,
        private DocumentLigneRepositoryInterface $lignes,
        private DocumentFooterRepositoryInterface $footers,
        private DocumentIncrementorService $incrementorService,
        private StockMouvementService $stockService,
        private WarehouseStockRepositoryInterface $stocks,
    ) {
    }

    /**
     * Open a new POS session.
     */
    public function openSession(int $terminalId, int $userId, float $openingCash): PosSession
    {
        $terminal = PosTerminal::findOrFail($terminalId);

        if (!$terminal->is_active) {
            abort(422, 'Ce terminal est désactivé.');
        }

        // Check no open session on this terminal
        $existing = PosSession::where('pos_terminal_id', $terminalId)
            ->whereNull('closed_at')
            ->first();

        if ($existing) {
            // Same user → let them resume
            if ($existing->user_id === $userId) {
                return $existing->load('terminal.warehouse');
            }
            abort(422, 'Une session est déjà ouverte sur ce terminal par un autre utilisateur.');
        }

        return PosSession::create([
            'pos_terminal_id' => $terminalId,
            'user_id'         => $userId,
            'opened_at'       => now(),
            'opening_cash'    => $openingCash,
        ]);
    }

    /**
     * Factures produites par la derniere cloture, pour que l'appelant puisse
     * les annoncer sans les rechercher.
     *
     * @var array<int, array{reference: string, partner: string, total: float, tickets: int}>
     */
    public array $lastGeneratedInvoices = [];

    /**
     * Close an existing session.
     */
    public function closeSession(PosSession $session, float $closingCash, ?string $notes = null): PosSession
    {
        if (!$session->isOpen()) {
            abort(422, 'Cette session est déjà fermée.');
        }

        // Calculate expected cash: opening + cash payments during session
        $cashPayments = Payment::whereHas('document', function ($q) use ($session) {
            $q->where('pos_session_id', $session->id);
        })->where('method', 'cash')->sum('amount');

        $expectedCash = $session->opening_cash + $cashPayments;

        $session->update([
            'closed_at'       => now(),
            'closing_cash'    => $closingCash,
            'expected_cash'   => $expectedCash,
            'cash_difference' => $closingCash - $expectedCash,
            'notes'           => $notes,
        ]);

        // Facturation des tickets, si le tenant l'a activee. Comme l'envoi du
        // rapport de cloture, elle ne doit jamais faire echouer la fermeture :
        // un caissier qui ferme sa caisse ne peut pas rester bloque parce
        // qu'un document n'a pas pu etre cree.
        $this->lastGeneratedInvoices = [];

        if (Setting::get('pos', 'facture_cloture', 'false') === 'true') {
            try {
                $this->lastGeneratedInvoices = $this->invoiceSessionTickets($session);
            } catch (\Throwable $e) {
                Log::error('Facturation des tickets a la cloture impossible', [
                    'session_id' => $session->id,
                    'message'    => $e->getMessage(),
                ]);
            }
        }

        return $session->fresh();
    }

    /**
     * Recapitule les tickets d'une session en factures de vente.
     *
     * Une facture par client, jamais une seule pour toute la session : une
     * session melange couramment des ventes au comptoir et des ventes
     * nominatives, et les fondre en un document attribuerait le chiffre
     * d'affaires — et la possibilite d'un avoir — au mauvais tiers.
     *
     * Les tickets ne sont pas supprimes : ils restent le justificatif remis au
     * client. Ils passent en 'converted', ce qui les empeche d'etre factures
     * deux fois si la session est refermee ou reprise a la main.
     *
     * @return array<int, array{reference: string, partner: string, total: float, tickets: int}>
     */
    public function invoiceSessionTickets(PosSession $session): array
    {
        $tickets = DocumentHeader::where('pos_session_id', $session->id)
            ->where('document_type', 'TicketSale')
            ->whereNotIn('status', ['cancelled', 'converted'])
            ->whereDoesntHave('children', fn ($q) => $q->where('document_type', 'InvoiceSale'))
            ->with(['lignes', 'footer', 'payments', 'thirdPartner'])
            ->get();

        if ($tickets->isEmpty()) {
            return [];
        }

        $grouping = app(DocumentGroupingService::class);
        $created  = [];

        foreach ($tickets->groupBy('thirdPartner_id') as $partnerId => $group) {
            if (!$partnerId) {
                // Un ticket sans tiers ne peut pas porter une facture : on le
                // laisse tel quel plutot que de l'attribuer d'office.
                Log::warning('Tickets sans tiers ignores a la facturation de cloture', [
                    'session_id' => $session->id,
                    'tickets'    => $group->pluck('reference')->all(),
                ]);
                continue;
            }

            $result = $grouping->fromTickets(
                $group->values(),
                $session->closed_at?->toDateString(),
                'Session caisse #' . $session->id,
            );

            $created[] = [
                'reference' => $result['invoice']->reference,
                'partner'   => $result['invoice']->thirdPartner?->tp_title ?? '—',
                'total'     => (float) ($result['invoice']->footer?->total_ttc ?? 0),
                'tickets'   => $result['replaced'],
            ];
        }

        return $created;
    }

    /**
     * Validation d'une session par un responsable.
     *
     * C'est ce geste, et lui seul, qui fait entrer l'argent de la caisse en
     * tresorerie. Tant qu'une session n'est pas validee, ses encaissements
     * restent hors du journal (voir TreasuryService::POS_EXCLUSION_SQL) : la
     * recette theorique et les especes reellement en tiroir peuvent differer,
     * et c'est le comptage endosse par un responsable qui tranche.
     *
     * Deux ecritures en sortent :
     *   - les recettes, une par client et par moyen de paiement, imputees au
     *     compte que ce moyen alimente ;
     *   - l'ecart, s'il y en a un, en moins quand la caisse est courte, avec le
     *     proces-verbal en note. Sans explication ecrite, la validation est
     *     refusee : un manque non justifie ne doit pas pouvoir etre absorbe
     *     d'un clic.
     *
     * @return array{recettes: array<int, CashTransaction>, ecart: ?CashTransaction}
     */
    public function validateSession(PosSession $session, ?string $varianceReason, ?int $validatorId): array
    {
        if ($session->isOpen()) {
            abort(422, 'Cette session n\'est pas encore cloturee.');
        }

        if ($session->isValidated()) {
            abort(422, 'Cette session a deja ete validee.');
        }

        if ($session->hasVariance() && !trim((string) $varianceReason)) {
            abort(422, 'La caisse presente un ecart de '
                . number_format((float) $session->cash_difference, 2, ',', ' ')
                . ' : un proces-verbal expliquant l\'ecart est obligatoire.');
        }

        return DB::transaction(function () use ($session, $varianceReason, $validatorId) {
            $recettes = $this->postSessionTakings($session, $validatorId);
            $ecart    = $this->postSessionVariance($session, $varianceReason, $validatorId);

            $session->update([
                'validated_at'            => now(),
                'validated_by'            => $validatorId,
                'variance_reason'         => $varianceReason,
                'variance_transaction_id' => $ecart?->id,
            ]);

            return ['recettes' => $recettes, 'ecart' => $ecart];
        });
    }

    /**
     * Les recettes de la session, une ecriture par client et par moyen.
     *
     * Le regroupement par moyen n'est pas cosmetique : c'est lui qui decide du
     * compte credite. Des especes vont en caisse, une carte en banque — les
     * fondre en une ligne rendrait tout solde de compte faux.
     *
     * @return array<int, CashTransaction>
     */
    private function postSessionTakings(PosSession $session, ?int $validatorId): array
    {
        $payments = Payment::query()
            ->join('document_headers as dh', 'dh.id', '=', 'payments.document_header_id')
            ->where('dh.pos_session_id', $session->id)
            ->whereIn('dh.document_type', ['TicketSale', 'InvoiceSale'])
            ->whereNotIn('payments.method', ['credit'])
            ->whereNull('dh.deleted_at')
            ->where('dh.status', '!=', 'cancelled')
            ->selectRaw('dh.thirdPartner_id as partner_id, payments.method as method, SUM(payments.amount) as total')
            ->groupBy('dh.thirdPartner_id', 'payments.method')
            ->get();

        $created = [];

        foreach ($payments as $row) {
            $amount = round((float) $row->total, 2);

            if ($amount <= 0) {
                continue;
            }

            $account = CashAccount::where('ca_payment_method', $row->method)->first();

            if (!$account) {
                abort(422, "Aucun compte de tresorerie n'est rattache au moyen de paiement '{$row->method}' : "
                    . 'renseignez-le dans Tresorerie > Comptes avant de valider la session.');
            }

            $partner = $row->partner_id ? ThirdPartner::find($row->partner_id) : null;

            $created[] = CashTransaction::create([
                'cash_account_id'  => $account->id,
                'cash_category_id' => $this->salesCategoryId(),
                'ct_direction'     => 'in',
                'ct_amount'        => $amount,
                'ct_date'          => $session->closed_at?->toDateString() ?? now()->toDateString(),
                'ct_label'         => 'Recette caisse — ' . ($partner?->tp_title ?? 'Client comptoir')
                                      . ' — session #' . $session->id,
                'ct_method'        => $row->method,
                'ct_reference'     => 'POS-' . $session->id,
                'thirdPartner_id'  => $row->partner_id,
                'user_id'          => $validatorId,
                'ct_notes'         => 'Encaissements de la session de caisse #' . $session->id
                                      . ', valides le ' . now()->format('d/m/Y') . '.',
            ]);
        }

        return $created;
    }

    /**
     * L'ecart de caisse : ce qui manque ou ce qui reste en trop.
     *
     * Il est ecrit tel quel, en moins si la caisse est courte. Le lisser dans
     * les recettes reviendrait a effacer l'incident du jour ou il a eu lieu.
     */
    private function postSessionVariance(PosSession $session, ?string $reason, ?int $validatorId): ?CashTransaction
    {
        if (!$session->hasVariance()) {
            return null;
        }

        $difference = (float) $session->cash_difference;
        $account    = CashAccount::where('ca_payment_method', 'cash')->first();

        if (!$account) {
            abort(422, "Aucun compte de tresorerie n'est rattache aux especes : "
                . 'renseignez-le dans Tresorerie > Comptes avant de valider la session.');
        }

        $category = CashCategory::firstOrCreate(
            ['cc_title' => 'Ecart de caisse'],
            ['cc_direction' => 'both', 'cc_status' => true],
        );

        return CashTransaction::create([
            'cash_account_id'  => $account->id,
            'cash_category_id' => $category->id,
            'ct_direction'     => $difference < 0 ? 'out' : 'in',
            'ct_amount'        => abs(round($difference, 2)),
            'ct_date'          => $session->closed_at?->toDateString() ?? now()->toDateString(),
            'ct_label'         => ($difference < 0 ? 'Manque' : 'Excedent') . ' de caisse — session #' . $session->id,
            'ct_method'        => 'cash',
            'ct_reference'     => 'POS-' . $session->id,
            'user_id'          => $validatorId,
            'ct_notes'         => "Proces-verbal : " . trim((string) $reason),
        ]);
    }

    /** Le poste ou atterrissent les recettes de caisse. */
    private function salesCategoryId(): int
    {
        return CashCategory::firstOrCreate(
            ['cc_title' => 'Ventes comptoir'],
            ['cc_direction' => 'in', 'cc_status' => true],
        )->id;
    }

    /**
     * Create a POS ticket (TicketSale document + lines + footer + payments + stock).
     */
    public function createTicket(
        PosSession $session,
        array $items,
        array $payments,
        ?int $customerId = null
    ): DocumentHeader {
        return DB::transaction(function () use ($session, $items, $payments, $customerId) {
            $session->loadMissing('terminal');
            $warehouseId = $session->terminal->warehouse_id;

            // Default to "Client Comptoir" if no customer selected
            if (!$customerId) {
                $comptoir = ThirdPartner::where('tp_code', 'CLIENT-COMPTOIR')->first();
                $customerId = $comptoir?->id;
            }

            // Determine if this is a credit/encours sale.
            // Credit sales are stored as DeliveryNote (BL is just the French
            // label); using 'DeliveryNote' lets us reuse the existing
            // DeliveryNote incrementor and stays consistent with the rest
            // of the codebase (voidTicket queries document_type = 'DeliveryNote',
            // and DocumentVenteController maps DeliveryNote => 'BL' for UI).
            $isCreditSale = collect($payments)->some(fn ($p) => $p['method'] === 'credit');
            $documentType = $isCreditSale ? 'DeliveryNote' : 'TicketSale';
            $documentTitle = $isCreditSale ? 'Bon de Livraison (POS)' : 'Ticket POS';

            // Find the appropriate incrementor
            $incrementor = $this->incrementors->findByModel($documentType);
            if (!$incrementor) {
                $label = $isCreditSale ? 'BL' : $documentType;
                abort(422, "Aucun numéroteur configuré pour les documents POS ({$label}).");
            }

            $reference = $this->incrementorService->consumeNext($incrementor);

            // Create document header
            /** @var DocumentHeader $document */
            $document = $this->documents->create([
                'document_incrementor_id' => $incrementor->id,
                'reference'               => $reference,
                'document_type'           => $documentType,
                'document_title'          => $documentTitle,
                'thirdPartner_id'         => $customerId,
                'company_role'            => 'seller',
                'user_id'                 => $session->user_id,
                'warehouse_id'            => $warehouseId,
                'pos_session_id'          => $session->id,
                'status'                  => 'confirmed',
                'issued_at'               => now(),
            ]);

            // Create lines
            $totalHt = 0;
            $totalTax = 0;

            // Le poste peut vendre en dessous du tarif, mais pas en silence.
            //
            // `isAdmin() ||` suit la convention du code : hasPermission() reste
            // littéral et l'appelant ajoute la dérogation administrateur, comme
            // le fait Product::canViewCost(). C'est aussi ce que fait le
            // middleware CheckPermission, dont ce contrôle est le miroir.
            $user = $session->user;
            $mayOverridePrice = (bool) ($user?->isAdmin() || $user?->hasPermission('pos.override_price'));
            $customer = $customerId ? ThirdPartner::find($customerId) : null;

            foreach ($items as $i => $item) {
                // Le tarif fait foi : il est résolu ici, pas repris du poste.
                // Sans cela le prix envoyé par le client était accepté tel
                // quel, et une caisse pouvait vendre à n'importe quel montant.
                $reference = $this->referencePriceFor(
                    (int) $item['product_id'],
                    $customer,
                    (int) $item['quantity'],
                );

                $submitted = round((float) $item['unit_price'], 2);
                $override  = $reference !== null && $submitted !== $reference;

                if ($override && ! $mayOverridePrice) {
                    abort(422, sprintf(
                        '%s : le tarif est de %.2f MAD, %.2f MAD demandé. '
                        . 'Une remise en caisse demande la permission « %s ».',
                        $item['designation'] ?? 'Article',
                        $reference,
                        $submitted,
                        'pos.override_price',
                    ));
                }

                // Option TVA désactivée : le taux de la fiche produit (ou celui envoyé par le poste) est ignoré.
                $taxRate = TaxService::effectiveRate($item['tax_percent'] ?? 0);
                $lineHt  = $item['quantity'] * $submitted * (1 - ($item['discount_percent'] ?? 0) / 100);
                $lineTax = $lineHt * $taxRate / 100;
                $totalHt  += $lineHt;
                $totalTax += $lineTax;

                $this->lignes->createForDocument($document, [
                    'sort_order'       => $i + 1,
                    'product_id'       => $item['product_id'],
                    'variant_id'       => $item['variant_id'] ?? null,
                    'line_type'        => 'product',
                    'designation'      => $item['designation'] ?? '',
                    'reference'        => $item['reference'] ?? null,
                    'quantity'         => $item['quantity'],
                    'unit'             => $item['unit'] ?? 'pcs',
                    'unit_price'       => $submitted,
                    // Renseigné seulement en cas d'écart : la ligne garde ainsi
                    // la trace du tarif qui aurait dû s'appliquer, et l'écart
                    // se relit sans avoir à rejouer la résolution tarifaire.
                    'reference_price'  => $override ? $reference : null,
                    'discount_percent' => $item['discount_percent'] ?? 0,
                    'tax_percent'      => $taxRate,
                ]);
            }

            $totalTtc = $totalHt + $totalTax;

            // ── Credit payment logic ─────────────────────────────────
            $paidAmount = 0;
            $creditAmount = 0;

            foreach ($payments as $payment) {
                if ($payment['method'] === 'credit') {
                    $creditAmount += $payment['amount'];
                } else {
                    $paidAmount += $payment['amount'];
                }
            }

            // The règlement must cover the ticket. Without this the status
            // computed below reads only $creditAmount, so a 5 000 MAD ticket
            // settled with 1 MAD in cash was stored as 'paid' while the footer
            // still carried the 4 999 MAD due — the sale looked collected on
            // every screen filtering on status, and the shortfall only ever
            // surfaced in the credit-clients report.
            //
            // Rounded to the centime on both sides: line totals are computed
            // in floats, so an exact payment can land a fraction under the
            // total and must not be treated as a shortfall.
            $tendered = round($paidAmount + $creditAmount, 2);
            $ticketDue = round($totalTtc, 2);

            if ($tendered < $ticketDue) {
                abort(422, sprintf(
                    'Le règlement (%.2f MAD) ne couvre pas le total du ticket (%.2f MAD). Manque %.2f MAD.',
                    $tendered,
                    $ticketDue,
                    $ticketDue - $tendered,
                ));
            }

            // ── Rendu de monnaie ─────────────────────────────────────
            //
            // Un billet de 200 sur un ticket de 170 laisse 170 dans le tiroir,
            // pas 200. Enregistrer le montant tendu faussait la clôture de
            // caisse d'autant, puisqu'elle somme les paiements en espèces.
            //
            // Le rendu ne sort donc que du tiroir : on ne rend pas de monnaie
            // sur une carte, un chèque ni un paiement en compte. Les paiements
            // écrits plus bas portent le net encaissé, et l'écart est conservé
            // sur le pied de document pour que le ticket imprimé puisse
            // afficher « reçu » et « rendu ».
            $change = round($tendered - $ticketDue, 2);

            if ($change > 0) {
                $cashTendered = round(
                    collect($payments)
                        ->where('method', 'cash')
                        ->sum(fn ($p) => (float) $p['amount']),
                    2,
                );

                if ($cashTendered < $change) {
                    abort(422, sprintf(
                        'Impossible de rendre %.2f MAD : seuls %.2f MAD ont été reçus en espèces. '
                        . 'Un règlement par carte, chèque ou en compte doit être exact.',
                        $change,
                        $cashTendered,
                    ));
                }
            }

            // Validate credit payment requirements
            if ($creditAmount > 0) {
                if (!$customerId) {
                    abort(422, 'Un client doit être sélectionné pour un paiement en compte.');
                }

                // Verrou sur la ligne client pour toute la transaction.
                //
                // Sans lui, deux tickets à crédit émis au même instant sur deux
                // caisses lisent le même encours de départ : les deux passent
                // le contrôle, et le plafond est dépassé du montant du second.
                // Même motif de course que celle corrigée sur le stock.
                $customer = ThirdPartner::whereKey($customerId)->lockForUpdate()->firstOrFail();

                if (!$customer->isEnCompte()) {
                    abort(422, 'Ce client n\'a pas de compte "en compte". Seuls les clients en compte peuvent payer à crédit.');
                }

                // L'encours est recalculé depuis les documents plutôt que lu
                // sur la colonne dénormalisée : celle-ci n'est rafraîchie
                // qu'après coup et peut avoir dérivé — un plafond contrôlé
                // contre une valeur périmée ne protège de rien.
                //
                // `persist: false` : on ne réécrit pas la colonne ici, la
                // recalculer sert seulement à décider.
                $encours = $customer->recalculateEncours(persist: false);

                if ($customer->seuil_credit > 0 && ($encours + $creditAmount) > $customer->seuil_credit) {
                    abort(422, sprintf(
                        'Plafond crédit dépassé. Encours actuel: %.2f MAD, Plafond: %.2f MAD, Montant crédit demandé: %.2f MAD.',
                        $encours,
                        $customer->seuil_credit,
                        $creditAmount
                    ));
                }
            }

            // Create footer
            // `amount_paid` porte le net encaissé, montant rendu déduit : c'est
            // ce qui reste effectivement en caisse.
            $this->footers->upsertForDocument($document, [
                'total_ht'       => $totalHt,
                'total_discount' => 0,
                'total_tax'      => $totalTax,
                'total_ttc'      => $totalTtc,
                'amount_paid'    => round($paidAmount - $change, 2),
                'amount_due'     => $creditAmount,
                'change_given'   => $change > 0 ? $change : null,
            ]);

            // Process stock movements
            $document->load('lignes');
            $this->stockService->processDocument($document);

            // Create payments (skip notifications for POS)
            $oldSkip = Payment::$skipNotification;
            Payment::$skipNotification = true;

            try {
                // Le rendu se déduit des lignes en espèces, dans l'ordre de
                // saisie. La somme des paiements écrits égale donc exactement
                // le total du ticket, ce dont dépend la clôture de caisse.
                $changeLeft = $change;

                foreach ($payments as $payment) {
                    $amount = round((float) $payment['amount'], 2);

                    if ($changeLeft > 0 && $payment['method'] === 'cash') {
                        $deducted   = min($changeLeft, $amount);
                        $amount     = round($amount - $deducted, 2);
                        $changeLeft = round($changeLeft - $deducted, 2);
                    }

                    // Une ligne entièrement rendue n'a pas laissé d'argent en
                    // caisse : elle n'a rien à enregistrer.
                    if ($amount <= 0) {
                        continue;
                    }

                    Payment::create([
                        'payment_code'       => 'POS-' . strtoupper(uniqid()),
                        'document_header_id' => $document->id,
                        'amount'             => $amount,
                        'method'             => $payment['method'],
                        'paid_at'            => now(),
                        'reference'          => $payment['reference'] ?? null,
                        'user_id'            => $session->user_id,
                        'notes'              => $payment['method'] === 'credit'
                            ? 'Paiement en compte (crédit)'
                            : 'Paiement POS',
                    ]);
                }
            } finally {
                Payment::$skipNotification = $oldSkip;
            }

            // Update customer encours if credit was used (recalculate from source data)
            if ($creditAmount > 0 && $customerId) {
                ThirdPartner::find($customerId)?->recalculateEncours();
            }

            // Set document status
            //   - TicketSale (cash/mixed): paid / partial / pending based on amounts.
            //   - DeliveryNote (POS credit sale): always 'confirmed' — the goods
            //     are handed over to the customer immediately at the till, so the
            //     BL represents a delivered (not pending) shipment even though the
            //     invoice is still to come. Payment state is tracked on amount_due
            //     of the footer, not on header status.
            if ($documentType === 'DeliveryNote') {
                $status = 'confirmed';
            } else {
                $status = $creditAmount <= 0 ? 'paid' : ($paidAmount > 0 ? 'partial' : 'pending');
            }
            $document->update(['status' => $status]);

            return $document->load(['lignes', 'footer', 'payments']);
        });
    }

    /**
     * Tarif applicable à un produit au comptoir, ou null si on ne sait pas le
     * déterminer — produit introuvable, ou vendu sans fiche.
     *
     * Un null ne bloque pas la vente : on ne refuse pas d'encaisser parce que
     * la tarification est muette. Il désactive seulement le contrôle d'écart
     * pour cette ligne.
     */
    private function referencePriceFor(int $productId, ?ThirdPartner $customer, int $quantity): ?float
    {
        $product = Product::find($productId);

        if (! $product) {
            return null;
        }

        return round(
            app(PriceResolver::class)->resolve($product, $customer, max($quantity, 1), 'pos')['price_ht'],
            2,
        );
    }

    /**
     * Return (retour) a POS document. Dispatches by document type:
     *   - TicketSale   → reverse stock & cancel (voidTicket).
     *   - DeliveryNote → create a ReturnSale (BR) linked to the BL,
     *     stock moves IN, customer encours is recalculated.
     * Any other type is rejected so the POS UI can't accidentally
     * mutate sales-module documents.
     */
    public function returnTicket(DocumentHeader $document): DocumentHeader
    {
        return match ($document->document_type) {
            'TicketSale'   => $this->voidTicket($document),
            'DeliveryNote' => $this->createReturnSaleFromDeliveryNote($document),
            default        => abort(422, 'Type de document non pris en charge pour un retour POS.'),
        };
    }

    /**
     * Void a ticket — cancel document, reverse stock, delete payments.
     */
    public function voidTicket(DocumentHeader $ticket): DocumentHeader
    {
        if ($ticket->document_type !== 'TicketSale') {
            abort(422, 'Ce document n\'est pas un ticket POS.');
        }

        if ($ticket->status === 'cancelled') {
            abort(422, 'Ce ticket est déjà annulé.');
        }

        // Une caisse fermee a des chiffres arretes : annuler un ticket apres
        // coup contrepasserait le stock et ferait mentir un comptage deja
        // signe. Seul un responsable peut encore corriger.
        if ($ticket->isSealedFor(auth()->user())) {
            abort(403, 'Cette caisse est clôturée : seul un responsable peut annuler ce ticket.');
        }

        return DB::transaction(function () use ($ticket) {
            // Reverse stock
            $ticket->loadMissing(['lignes', 'stockMouvements']);

            foreach ($ticket->stockMouvements as $mouvement) {
                // Create reverse movement
                $variantId = $mouvement->variant_id ?? null;
                $currentStock = $this->stocks->lockStockLevel(
                    $mouvement->product_id,
                    $mouvement->warehouse_id,
                    $variantId
                );

                $reverseDirection = $mouvement->direction === 'out' ? 'in' : 'out';
                $stockAfter = $reverseDirection === 'in'
                    ? $currentStock + $mouvement->quantity
                    : $currentStock - $mouvement->quantity;

                \App\Models\StockMouvement::create([
                    'product_id'         => $mouvement->product_id,
                    'variant_id'         => $variantId,
                    'warehouse_id'       => $mouvement->warehouse_id,
                    'document_header_id' => $ticket->id,
                    'document_reference' => $ticket->reference,
                    'document_type'      => 'TicketSale',
                    'direction'          => $reverseDirection,
                    'reason'             => 'pos_void',
                    'quantity'           => $mouvement->quantity,
                    'unit_cost'          => $mouvement->unit_cost,
                    'stock_before'       => $currentStock,
                    'stock_after'        => $stockAfter,
                    'user_id'            => auth()->id(),
                    'notes'              => 'Annulation ticket ' . $ticket->reference,
                ]);

                $this->stocks->upsertStock($mouvement->product_id, $mouvement->warehouse_id, [
                    'stockLevel'  => $stockAfter,
                    'stockAtTime' => now(),
                    'user_id'     => auth()->id(),
                ], $variantId);
            }

            // Delete payments (soft: skip notification reversal, just delete)
            $oldSkip = Payment::$skipNotification;
            Payment::$skipNotification = true;
            try {
                $ticket->payments()->delete();
            } finally {
                Payment::$skipNotification = $oldSkip;
            }

            // Update footer
            if ($ticket->footer) {
                $ticket->footer->update([
                    'amount_paid' => 0,
                    'amount_due'  => 0,
                ]);
            }

            // Reverse customer encours: ticket is about to be cancelled, recalc
            // after the status change below. Track whether we need to recalc.
            $needsEncoursRecalc = $ticket->thirdPartner_id
                && $ticket->payments()->where('method', 'credit')->exists();

            // Cancel the document
            $ticket->update(['status' => 'cancelled']);

            // Cancel associated BL (DeliveryNote) if exists
            $associatedBl = DocumentHeader::where('parent_id', $ticket->id)
                ->where('document_type', 'DeliveryNote')
                ->where('status', '!=', 'cancelled')
                ->where('status', '!=', 'converted')
                ->first();

            if ($associatedBl) {
                $associatedBl->update(['status' => 'cancelled']);
                if ($associatedBl->footer) {
                    $associatedBl->footer->update(['amount_paid' => 0, 'amount_due' => 0]);
                }
            }

            if ($needsEncoursRecalc) {
                ThirdPartner::find($ticket->thirdPartner_id)?->recalculateEncours();
            }

            return $ticket->fresh(['lignes', 'footer']);
        });
    }

    /**
     * Retour client (BL → BR): creates a ReturnSale linked to the given
     * DeliveryNote, restores stock (direction IN via StockMouvementService)
     * and refreshes the customer's encours so credit is released.
     *
     * The parent BL stays as-is; the BR is the counter-document that
     * offsets it (matching the sales-module retour_client behaviour).
     */
    private function createReturnSaleFromDeliveryNote(DocumentHeader $bl): DocumentHeader
    {
        if ($bl->document_type !== 'DeliveryNote') {
            abort(422, 'Seul un BL peut être converti en BR.');
        }

        if ($bl->status === 'cancelled') {
            abort(422, 'Ce BL est annulé et ne peut pas faire l\'objet d\'un retour.');
        }

        $brIncrementor = $this->incrementors->findByModel('CreditNoteSale');
        if (!$brIncrementor) {
            abort(422, 'Aucun numéroteur configuré pour les avoirs clients.');
        }

        $bl->loadMissing(['lignes', 'footer']);

        return DB::transaction(function () use ($bl, $brIncrementor) {
            $now = now();

            $reference = $this->incrementorService->consumeNext($brIncrementor);

            /** @var DocumentHeader $br */
            $br = $this->documents->create([
                'document_incrementor_id' => $brIncrementor->id,
                'reference'               => $reference,
                'document_type'           => 'CreditNoteSale',
                'goods_returned'          => true,
                'document_title'          => 'Avoir - retour de marchandise (POS)',
                'parent_id'               => $bl->id,
                'thirdPartner_id'         => $bl->thirdPartner_id,
                'company_role'            => $bl->company_role,
                'user_id'                 => auth()->id() ?? $bl->user_id,
                'warehouse_id'            => $bl->warehouse_id,
                'pos_session_id'          => $bl->pos_session_id,
                'status'                  => 'confirmed',
                'issued_at'               => $now,
                'notes'                   => 'Retour POS du BL ' . $bl->reference,
            ]);

            // Copy all lines from the BL onto the BR (full return).
            $totalHt = 0;
            $totalTax = 0;
            foreach ($bl->lignes as $i => $ligne) {
                $lineHt  = $ligne->quantity * $ligne->unit_price * (1 - ($ligne->discount_percent ?? 0) / 100);
                $lineTax = $lineHt * (($ligne->tax_percent ?? 0) / 100);
                $totalHt  += $lineHt;
                $totalTax += $lineTax;

                $this->lignes->createForDocument($br, [
                    'sort_order'       => $i + 1,
                    'product_id'       => $ligne->product_id,
                    'line_type'        => $ligne->line_type ?? 'product',
                    'designation'      => $ligne->designation,
                    'reference'        => $ligne->reference,
                    'quantity'         => $ligne->quantity,
                    'unit'             => $ligne->unit ?? 'pcs',
                    'unit_price'       => $ligne->unit_price,
                    'discount_percent' => $ligne->discount_percent ?? 0,
                    'tax_percent'      => $ligne->tax_percent ?? 0,
                ]);
            }

            $this->footers->upsertForDocument($br, [
                'total_ht'       => $totalHt,
                'total_discount' => 0,
                'total_tax'      => $totalTax,
                'total_ttc'      => $totalHt + $totalTax,
                'amount_paid'    => 0,
                'amount_due'     => 0,
            ]);

            // Stock: CreditNoteSale direction = IN (goods come back).
            $br->load('lignes');
            $this->stockService->processDocument($br);

            // Refresh the customer's encours so the BL amount is released.
            if ($bl->thirdPartner_id) {
                ThirdPartner::find($bl->thirdPartner_id)?->recalculateEncours();
            }

            return $br->fresh(['lignes', 'footer']);
        });
    }

    /**
     * Search products for POS with stock info.
     */
    public function searchProducts(string $query, int $warehouseId, ?int $categoryId = null, int $limit = 50, ?float $minPrice = null, ?float $maxPrice = null): array
    {
        $q = Product::where('p_status', true)
            ->where(function ($builder) use ($query) {
                $builder->where('p_title', 'like', "%{$query}%")
                    ->orWhere('p_sku', 'like', "%{$query}%")
                    ->orWhere('p_ean13', $query)
                    ->orWhere('p_code', 'like', "%{$query}%");
            });

        if ($categoryId) {
            $q->where('category_id', $categoryId);
        }

        if ($minPrice !== null || $maxPrice !== null) {
            $min = $minPrice ?? 0;
            $max = $maxPrice ?? PHP_FLOAT_MAX;
            $q->whereBetween('p_salePrice', [$min, $max]);
        }

        $products = $q->with(['category', 'brand', 'primaryImage', 'variants'])
            ->limit($limit)
            ->get();

        // Attach stock levels and variants
        return $products->map(function (Product $product) use ($warehouseId) {
            $arr = $product->toArray();
            $arr['stock'] = $this->stocks->getStockLevel($product->id, $warehouseId);
            // Attach per-variant stock
            $arr['variants'] = $product->variants->map(function ($v) use ($warehouseId) {
                return [
                    'id'    => $v->id,
                    'label' => $v->label,
                    'sku'   => $v->sku,
                    'price' => $v->price,
                    'stock' => $this->stocks->getStockLevel($v->product_id, $warehouseId, $v->id),
                ];
            })->values()->toArray();
            return $arr;
        })->toArray();
    }

    /**
     * Create a DeliveryNote (BL) linked to an "en compte" ticket.
     * The BL can later be converted to an Invoice at end of month.
     * Stock is NOT deducted again (already handled by TicketSale).
     */
    private function createDeliveryNoteFromTicket(
        DocumentHeader $ticket,
        PosSession $session,
        int $warehouseId,
        int $customerId,
        array $items,
        float $totalHt,
        float $totalTax,
        float $totalTtc,
        float $creditAmount,
    ): DocumentHeader {
        // Find the DeliveryNote incrementor
        $blIncrementor = $this->incrementors->findByModel('DeliveryNote');
        if (!$blIncrementor) {
            // If no BL incrementor configured, skip silently
            return $ticket;
        }

        $blReference = $this->incrementorService->consumeNext($blIncrementor);

        /** @var DocumentHeader $bl */
        $bl = $this->documents->create([
            'document_incrementor_id' => $blIncrementor->id,
            'reference'               => $blReference,
            'document_type'           => 'DeliveryNote',
            'document_title'          => 'Bon de Livraison',
            'parent_id'               => $ticket->id,
            'thirdPartner_id'         => $customerId,
            'company_role'            => 'seller',
            'user_id'                 => $session->user_id,
            'warehouse_id'            => $warehouseId,
            'pos_session_id'          => $session->id,
            'status'                  => 'confirmed',
            'issued_at'               => now(),
            'notes'                   => 'Généré automatiquement depuis ticket POS ' . $ticket->reference,
        ]);

        // Copy lines from ticket
        foreach ($items as $i => $item) {
            $this->lignes->createForDocument($bl, [
                'sort_order'       => $i + 1,
                'product_id'       => $item['product_id'],
                'line_type'        => 'product',
                'designation'      => $item['designation'] ?? '',
                'reference'        => $item['reference'] ?? null,
                'quantity'         => $item['quantity'],
                'unit'             => $item['unit'] ?? 'pcs',
                'unit_price'       => $item['unit_price'],
                'discount_percent' => $item['discount_percent'] ?? 0,
                'tax_percent'      => TaxService::effectiveRate($item['tax_percent'] ?? 0),
            ]);
        }

        // Create footer — amount_due = credit amount (to be invoiced)
        $this->footers->upsertForDocument($bl, [
            'total_ht'       => $totalHt,
            'total_discount' => 0,
            'total_tax'      => $totalTax,
            'total_ttc'      => $totalTtc,
            'amount_paid'    => 0,
            'amount_due'     => $creditAmount,
        ]);

        return $bl;
    }
}

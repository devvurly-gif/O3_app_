<?php

namespace App\Http\Middleware;

use App\Models\DocumentHeader;
use App\Models\Payment;
use App\Policies\DocumentHeaderPolicy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Droits sur les documents : un droit par TYPE et par ACTION
 * (`doc_InvoicePurchase.create`). Les règlements exigent en plus `payments.*`
 * et la consultation du type réglé.
 */
class CheckDocumentAccess
{
    /** Paramètres de route qui désignent un document. */
    private const DOCUMENT_PARAMS = ['documentHeader', 'document', 'devis', 'bc', 'bl', 'br', 'commande', 'facture'];

    /** Actions qui produisent un nouveau document : méthode => type produit. */
    private const PRODUCES = [
        'generer_bc'          => 'CustomerOrder',
        'generer_bl'          => 'DeliveryNote',
        'confirmer_reception' => 'InvoiceSale',
        'regrouper_bls'       => 'InvoiceSale',
        'retour_client'       => 'CreditNoteSale',
        'generer_reception'   => 'ReceiptNotePurchase',
        'confirmer_facture'   => 'InvoicePurchase',
        'regrouper_bons'      => 'InvoicePurchase',
        'retour_fournisseur'  => 'CreditNotePurchase',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if ($user->isAdmin()) {
            return $next($request);
        }

        // Sans droit de création sur aucun type, inutile d'aller jusqu'à la validation.
        if ($request->isMethod('post') && $request->is('*api/documents') && ! (new DocumentHeaderPolicy())->create($user)) {
            return response()->json(['message' => 'Votre rôle ne permet pas de créer des documents.'], 403);
        }

        foreach ($this->requirements($request) as [$type, $action]) {
            if (! $user->canDocument($type, $action)) {
                return $this->deny($type, $action);
            }
        }

        if ($this->isPayment($request)) {
            $permission = match (true) {
                $request->isMethodSafe()     => 'payments.view',
                $request->isMethod('delete') => 'payments.delete',
                default                      => 'payments.create',
            };

            if (! $user->hasPermission($permission)) {
                return response()->json(['message' => "Votre rôle ne permet pas cette action ({$permission})."], 403);
            }
        }

        return $next($request);
    }

    private function isPayment(Request $request): bool
    {
        return $request->route('payment') !== null || $request->is('*payments*');
    }

    /** @return array<int, array{0: string, 1: string}> couples [type, action] exigés */
    private function requirements(Request $request): array
    {
        $documents = $this->documents($request);
        $method = (string) $request->route()->getActionMethod();

        if ($this->isPayment($request) || $request->isMethodSafe()) {
            return array_map(fn (DocumentHeader $d) => [$d->document_type, 'view'], $documents);
        }

        // Saisie OCR : toujours une facture d'achat.
        if ($request->is('*achats/ocr/*')) {
            return [['InvoicePurchase', 'create']];
        }

        if ($produced = self::PRODUCES[$method] ?? null) {
            $required = [[$produced, 'create']];
            foreach ($documents as $document) {
                $required[] = [$document->document_type, 'view'];
                // Facturer un bon encore en brouillon le confirme au passage.
                if (str_starts_with($method, 'confirmer_') && $document->status === 'draft') {
                    $required[] = [$document->document_type, 'confirm'];
                }
            }

            return $required;
        }

        // Création directe : le type est dans la requête.
        if ($documents === []) {
            $type = $request->input('document_type');

            return is_string($type) && $type !== '' ? [[$type, 'create']] : [];
        }

        $actions = $this->actions($request, $method);

        $required = [];
        foreach ($documents as $document) {
            foreach ($actions as $action) {
                $required[] = [$document->document_type, $action];
            }
        }

        return $required;
    }

    /** @return string[] actions exigées sur un document existant */
    private function actions(Request $request, string $method): array
    {
        if (str_starts_with($method, 'confirm') || $method === 'appliquer') {
            return ['confirm'];
        }
        if (str_starts_with($method, 'annuler')) {
            return ['cancel'];
        }
        if ($request->is('*documents/*/lines*', '*documents/*/footer', '*documents/*/import-lines')) {
            return ['update'];
        }
        if ($request->isMethod('delete')) {
            return ['delete'];
        }

        return match ($request->input('status')) {
            'cancelled' => ['update', 'cancel'],
            'confirmed' => ['update', 'confirm'],
            default     => ['update'],
        };
    }

    /** @return DocumentHeader[] */
    private function documents(Request $request): array
    {
        $found = [];

        foreach (self::DOCUMENT_PARAMS as $name) {
            $value = $request->route($name);
            if ($value instanceof DocumentHeader) {
                $found[] = $value;
            }
        }

        $payment = $request->route('payment');
        if ($payment instanceof Payment && $payment->document) {
            $found[] = $payment->document;
        }

        $id = $request->input('document_header_id');
        if ($request->isMethod('post') && is_numeric($id) && ($doc = DocumentHeader::find($id))) {
            $found[] = $doc;
        }

        return $found;
    }

    private function deny(string $type, string $action): Response
    {
        $label = DocumentHeader::TYPE_LABELS[$type] ?? $type;
        $verb = mb_strtolower(DocumentHeader::ACTION_LABELS[$action] ?? $action);

        return response()->json(['message' => "Votre rôle ne permet pas de {$verb} ce type de document : {$label}."], 403);
    }
}

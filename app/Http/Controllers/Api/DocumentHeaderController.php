<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDocumentHeaderRequest;
use App\Http\Requests\UpdateDocumentHeaderRequest;
use App\Models\DocumentHeader;
use App\Models\Product;
use App\Models\ThirdPartner;
use App\Repositories\Contracts\DocumentHeaderRepositoryInterface;
use App\Services\CacheService;
use App\Services\DocumentHeaderService;
use App\Services\StockMouvementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DocumentHeaderController extends Controller
{
    public function __construct(
        private DocumentHeaderRepositoryInterface $documents,
        private DocumentHeaderService $documentService,
        private StockMouvementService $stockService,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $query = DocumentHeader::with(['thirdPartner', 'user', 'warehouse', 'footer']);

        // La liste ne montre que les domaines ouverts au rôle.
        if (! $request->user()->isAdmin()) {
            $query->whereIn('document_type', $request->user()->visibleDocumentTypes());
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('reference', 'like', "%{$search}%")
                  ->orWhere('document_title', 'like', "%{$search}%")
                  ->orWhere('notes', 'like', "%{$search}%");
            });
        }

        if ($request->filled('domain') && isset(DocumentHeader::DOMAIN_TYPES[$request->domain])) {
            $query->whereIn('document_type', DocumentHeader::DOMAIN_TYPES[$request->domain]);
        }

        if ($request->filled('document_type')) {
            $query->where('document_type', $request->document_type);
        }

        // Filtrer par tiers : l'ecran des achats s'en sert pour ne montrer que
        // les bons d'un fournisseur avant de les facturer ensemble.
        if ($request->filled('thirdPartner_id')) {
            $query->where('thirdPartner_id', $request->thirdPartner_id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Factures de vente avec un reste à payer (bouton de la caisse).
        if ($request->boolean('to_collect')) {
            $query->where('document_type', 'InvoiceSale')
                ->whereIn('status', ['confirmed', 'pending', 'partial'])
                ->whereHas('footer', fn ($q) => $q->where('amount_due', '>', 0));
        }

        return response()->json(
            $query->orderBy(
                $request->input('sort', 'issued_at'),
                $request->input('order', 'desc')
            )->paginate((int) $request->input('per_page', 15))
        );
    }

    public function store(StoreDocumentHeaderRequest $request): JsonResponse
    {
        $headerData = $request->headerData();
        $headerData['user_id'] = $request->user()->id;

        $document = $this->documentService->createWithLinesAndFooter(
            $headerData,
            $request->linesData(),
            $request->footerData()
        );

        // Stock movements for BL / BR: pending if draft, applied if confirmed
        if (in_array($document->document_type, ['DeliveryNote', 'ReceiptNotePurchase']) && $document->warehouse_id) {
            $isPending = in_array($document->status, ['draft', 'pending']);
            $this->stockService->processDocument($document, pending: $isPending);
        }

        // Invoices created directly (not from BL/BR) → impact stock
        $isDirectInvoice = in_array($document->document_type, ['InvoiceSale', 'InvoicePurchase'])
            && !$document->parent_id;

        if ($isDirectInvoice && $document->warehouse_id) {
            $this->stockService->processDocument($document);
        }

        CacheService::flushDocuments();

        return response()->json(
            $document->load(['thirdPartner', 'user', 'warehouse', 'lignes.product', 'footer']),
            201
        );
    }

    public function show(DocumentHeader $documentHeader): JsonResponse
    {
        return response()->json(
            $documentHeader->load(['thirdPartner', 'user', 'warehouse', 'lignes.product', 'footer', 'payments', 'parent:id,reference,document_type', 'children:id,reference,document_type,parent_id'])
        );
    }

    /**
     * Statuses past which a document has left the draft stage: its stock has
     * been applied and its numbering is committed. Mirrors destroy().
     */
    private const COMMITTED_STATUSES = ['confirmed', 'delivered', 'received', 'pending', 'paid', 'partial'];

    public function update(UpdateDocumentHeaderRequest $request, DocumentHeader $documentHeader): JsonResponse
    {
        $statusBefore = $documentHeader->status;

        // A committed document is not cancelled, it is returned: the goods
        // physically moved and the reversal belongs on its own document, with
        // its own reference and trail. Same rule destroy() already applies.
        if ($request->input('status') === 'cancelled' && in_array($statusBefore, self::COMMITTED_STATUSES, true)) {
            return response()->json([
                'message' => 'Un document confirmé ne peut pas être annulé. ' . $this->reversalHint($documentHeader),
            ], 422);
        }

        $this->documents->update($documentHeader, $request->headerData());

        $linesData = $request->linesData();
        if ($linesData !== null) {
            $documentHeader->lignes()->delete();
            foreach ($linesData as $i => $lineData) {
                $documentHeader->lignes()->create(array_merge($lineData, ['sort_order' => $i + 1]));
            }
        }

        $footerData = $request->footerData();
        if ($footerData) {
            $existingFooter = $documentHeader->footer;
            if ($existingFooter) {
                $existingFooter->update($footerData);
            } else {
                $documentHeader->footer()->create($footerData);
            }
        }

        // Cancelling has to give the stock back. Every "Annuler" button in the
        // app comes through here (PATCH /documents/{id} with a status), and
        // this used to flip the flag only: a cancelled BR kept crediting its
        // received quantity to the warehouse, a cancelled BL kept its exit.
        // cancelDocumentMovements() cancels pending movements and writes
        // compensating entries for applied ones; it is a no-op for a document
        // that never moved stock, and idempotent on re-cancellation.
        if ($statusBefore !== 'cancelled' && $documentHeader->fresh()->status === 'cancelled') {
            $this->stockService->cancelDocumentMovements($documentHeader);
        }

        // A draft BL reserves stock through 'pending' movements built from its
        // lines. The lines were just replaced: rebuild the reservation, or the
        // old quantities stay reserved (and get applied at confirmation).
        $fresh = $documentHeader->fresh();
        if ($linesData !== null && $fresh->document_type === 'DeliveryNote' && $fresh->status === 'draft'
            && $fresh->stockMouvements()->where('status', 'pending')->exists()) {
            $this->stockService->resyncPending($fresh);
        }

        CacheService::flushDocuments();

        return response()->json(
            $documentHeader->fresh(['thirdPartner', 'user', 'warehouse', 'lignes.product', 'footer', 'payments'])
        );
    }

    /**
     * How to undo this document now that it is committed.
     */
    private function reversalHint(DocumentHeader $documentHeader): string
    {
        return match (true) {
            in_array($documentHeader->document_type, ['DeliveryNote', 'InvoiceSale'])
                => 'Créez un Retour Client à la place.',
            in_array($documentHeader->document_type, ['ReceiptNotePurchase', 'InvoicePurchase'])
                => 'Créez un Retour Fournisseur à la place.',
            default => '',
        };
    }

    public function destroy(DocumentHeader $documentHeader): JsonResponse
    {
        // Confirmed documents cannot be deleted — must use return documents
        if (in_array($documentHeader->status, self::COMMITTED_STATUSES)) {
            return response()->json([
                'message' => 'Un document confirmé ne peut pas être supprimé. ' . $this->reversalHint($documentHeader),
            ], 422);
        }

        // Draft/cancelled documents: cancel any pending stock movements first
        if (in_array($documentHeader->document_type, ['DeliveryNote', 'ReceiptNotePurchase'])) {
            $this->stockService->cancelDocumentMovements($documentHeader);
        }

        $this->documents->delete($documentHeader);
        CacheService::flushDocuments();

        return response()->json(null, 204);
    }

    /**
     * Suppression définitive (admin) : le document, ses lignes, son pied, ses règlements et ses mouvements
     * de stock disparaissent ; le stock déjà appliqué est contrepassé avant. Refusée si un document en dérive
     * (facture, retour…) ou si la marchandise reçue a déjà été consommée (le stock deviendrait négatif).
     * La trace reste dans le journal d'activité.
     */
    public function forceDestroy(DocumentHeader $documentHeader): JsonResponse
    {
        $children = $documentHeader->children()->pluck('reference');
        if ($children->isNotEmpty()) {
            return response()->json(['message' => 'Des documents en dérivent : ' . $children->take(5)->implode(', ') . '. Supprimez-les d\'abord.'], 422);
        }

        // Ce que la contrepassation retirerait du stock (entrées appliquées), à comparer au stock actuel.
        $short = $documentHeader->stockMouvements()->where('status', 'applied')->get()
            ->groupBy(fn ($m) => $m->product_id . '-' . $m->warehouse_id)
            ->filter(function ($rows) {
                $delta = $rows->where('direction', 'in')->sum('quantity') - $rows->where('direction', 'out')->sum('quantity');
                $stock = (float) DB::table('warehouse_has_stock')
                    ->where('product_id', $rows->first()->product_id)->where('warehouse_id', $rows->first()->warehouse_id)->sum('stockLevel');

                return $delta > 0 && $stock < $delta;
            })
            ->map(fn ($rows) => Product::whereKey($rows->first()->product_id)->value('p_sku') ?? '#' . $rows->first()->product_id);
        if ($short->isNotEmpty()) {
            return response()->json(['message' => 'Le stock reçu est déjà consommé pour : ' . $short->take(5)->implode(', ') . '. La suppression le rendrait négatif.'], 422);
        }

        $snapshot = [
            'reference' => $documentHeader->reference, 'type' => $documentHeader->document_type, 'status' => $documentHeader->status,
            'total_ttc' => $documentHeader->footer?->total_ttc, 'payments' => $documentHeader->payments()->count(),
        ];

        DB::transaction(function () use ($documentHeader) {
            $this->stockService->cancelDocumentMovements($documentHeader);
            $documentHeader->stockMouvements()->delete();
            $documentHeader->payments()->delete();
            $documentHeader->forceDelete();                      // lignes et pied partent en cascade
        });

        activity()->causedBy(auth()->user())->withProperties($snapshot)->log("Document {$snapshot['reference']} supprimé définitivement");
        CacheService::flushDocuments();

        return response()->json(null, 204);
    }
}

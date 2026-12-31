<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentFooter extends Model
{
    use HasFactory;

    protected $fillable = [
        'document_header_id',
        'total_ht',
        'total_discount',
        'total_tax',
        'total_ttc',
        'amount_paid',
        'amount_due',
        'change_given',
        'payment_method',
        'payment_date',
        'total_in_words',
        'is_signed',
        'stamp_path',
        'is_printed',
        'is_sent',
        'sent_via',
        'bank_details',
        'legal_mentions',
    ];

    protected $casts = [
        'total_ht'       => 'decimal:2',
        'total_discount' => 'decimal:2',
        'total_tax'      => 'decimal:2',
        'total_ttc'      => 'decimal:2',
        'amount_paid'    => 'decimal:2',
        'amount_due'     => 'decimal:2',
        'change_given'   => 'decimal:2',
        'is_signed'      => 'boolean',
        'is_printed'     => 'boolean',
        'is_sent'        => 'boolean',
        'sent_via'       => 'array',
        'payment_date'   => 'date',
    ];

    private const CREDIT_TYPES = ['CreditNoteSale', 'CreditNotePurchase'];

    private const CREDITABLE_TYPES = [
        'DeliveryNote', 'InvoiceSale', 'TicketSale', 'ReceiptNotePurchase', 'InvoicePurchase',
    ];

    protected static function booted(): void
    {
        // Le total d'un avoir arrive avec son pied, créé après l'en-tête.
        static::saved(function (DocumentFooter $footer) {
            $header = $footer->header;

            if ($header && in_array($header->document_type, self::CREDIT_TYPES, true)) {
                self::applyCreditNote($header);
            }
        });

        // Une facture issue d'un bon retourné naît déjà diminuée de l'avoir.
        // Sur `created` et non `saved` : ce dernier se redéclenche à chaque
        // `update()`, même sans changement, et bouclait sans fin.
        static::created(function (DocumentFooter $footer) {
            if ($footer->creditedAmount() > 0) {
                $footer->applyCredits();
            }
        });
    }

    public function header(): BelongsTo
    {
        return $this->belongsTo(DocumentHeader::class, 'document_header_id');
    }

    // ── Payment status helpers ─────────────────────────────────────
    public function isPaid(): bool
    {
        return $this->amount_due <= 0;
    }

    public function isPartial(): bool
    {
        return $this->amount_paid > 0 && $this->amount_due > 0;
    }

    // Recalculate amount_due when a payment is added.
    //
    // POS "credit" method payments are IOUs (promise to pay later), not
    // actual cash received — they must NOT reduce amount_due or push
    // documents to 'paid'. Only real payments (cash/bank_transfer/cheque
    // /effet) count toward amount_paid.
    public function recalculateAmountDue(): void
    {
        $totalPaid = $this->header->payments()
            ->where('method', '!=', 'credit')
            ->sum('amount');
        $this->update([
            'amount_paid' => $totalPaid,
            'amount_due'  => max(0, round($this->total_ttc - $totalPaid - $this->creditedAmount(), 2)),
        ]);
    }

    /**
     * Ce que les avoirs retirent du reste à payer de ce document : ceux qui le
     * visent, et pour une facture ceux du bon dont elle est issue (la
     * marchandise a pu revenir avant la facturation).
     */
    public function creditedAmount(): float
    {
        $header = $this->header;

        if (! $header || ! in_array($header->document_type, self::CREDITABLE_TYPES, true)) {
            return 0.0;
        }

        $sources = [$header->id];

        if ($header->parent_id && in_array($header->document_type, ['InvoiceSale', 'InvoicePurchase'], true)) {
            $parentType = DocumentHeader::withTrashed()->whereKey($header->parent_id)->value('document_type');

            if (in_array($parentType, ['DeliveryNote', 'ReceiptNotePurchase'], true)) {
                $sources[] = $header->parent_id;
            }
        }

        return (float) self::query()
            ->whereHas('header', fn ($q) => $q
                ->whereIn('parent_id', $sources)
                ->whereIn('document_type', self::CREDIT_TYPES)
                ->whereNotIn('status', ['draft', 'cancelled']))
            ->sum('total_ttc');
    }

    /**
     * Après un avoir (créé, modifié, annulé, supprimé) : recalcule le reste dû
     * du document visé et des factures qui en sont issues. `amount_paid` n'est
     * pas touché, et un document soldé par le seul avoir ne devient pas « Payé ».
     */
    public static function applyCreditNote(DocumentHeader $creditNote): void
    {
        if (! $creditNote->parent_id || ! in_array($creditNote->document_type, self::CREDIT_TYPES, true)) {
            return;
        }

        $targets = DocumentHeader::query()
            ->whereKey($creditNote->parent_id)
            ->orWhere(fn ($q) => $q
                ->where('parent_id', $creditNote->parent_id)
                ->whereIn('document_type', ['InvoiceSale', 'InvoicePurchase']))
            ->pluck('id');

        foreach (self::query()->whereIn('document_header_id', $targets)->get() as $footer) {
            $footer->applyCredits();
        }
    }

    public function applyCredits(): void
    {
        $this->update([
            'amount_due' => max(0, round($this->total_ttc - $this->amount_paid - $this->creditedAmount(), 2)),
        ]);
    }

    // Auto sync payment status to document header based on real paid amount.
    // Applies to every payable document type including BL: a BL that has
    // been fully paid (in cash/bank/cheque) becomes "Payé". A BL with only
    // an IOU "credit" payment stays "Livré" because the amount_paid is 0.
    //
    // When payments are deleted and the document is no longer paid/partial,
    // the status is reverted to 'confirmed' (the normal pre-payment state)
    // but ONLY if it was previously 'paid' or 'partial' — we never downgrade
    // richer lifecycle states like 'converted', 'cancelled', etc.
    public function syncHeaderStatus(): void
    {
        $header = $this->header;
        if (!$header) return;

        $status = match(true) {
            // Soldé par un avoir sans un sou versé : ce n'est pas « Payé ».
            $this->isPaid() && ($this->amount_paid > 0 || $this->creditedAmount() == 0) => 'paid',
            $this->isPartial() => 'partial',
            default            => null,
        };

        if ($status) {
            $header->update(['status' => $status]);
            return;
        }

        // No payment state → revert 'paid'/'partial' back to 'confirmed'.
        if (in_array($header->status, ['paid', 'partial'], true)) {
            $header->update(['status' => 'confirmed']);
        }
    }
}

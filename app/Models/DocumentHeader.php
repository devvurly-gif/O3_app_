<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class DocumentHeader extends Model
{
    use HasFactory, SoftDeletes, LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['reference', 'document_type', 'status', 'thirdPartner_id'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn (string $eventName) => "Document {$eventName}");
    }

    public const DOMAIN_TYPES = [
        'stock'     => ['StockEntry', 'StockExit', 'StockAdjustmentNote', 'StockTransfer'],
        'purchases' => ['PurchaseOrder', 'InvoicePurchase', 'ReceiptNotePurchase', 'CreditNotePurchase'],
        'sales'     => ['QuoteSale', 'CustomerOrder', 'DeliveryNote', 'InvoiceSale', 'TicketSale', 'CreditNoteSale'],
    ];

    /**
     * Sens de la marchandise, qui est aussi le sens du solde du tiers : chez un
     * client, 'out' ajoute à sa dette et 'in' la diminue ; chez un fournisseur,
     * c'est l'inverse. Un avoir a le sens d'un retour. Devis et commandes ne
     * bougent rien.
     */
    public const DIRECTIONS = [
        'DeliveryNote' => 'out', 'InvoiceSale' => 'out', 'TicketSale' => 'out',
        'CreditNoteSale' => 'in',
        'ReceiptNotePurchase' => 'in', 'InvoicePurchase' => 'in',
        'CreditNotePurchase' => 'out',
    ];

    /** @return string[] types d'un domaine qui vont dans ce sens */
    public static function typesByDirection(string $domain, string $direction): array
    {
        return array_values(array_filter(
            self::DOMAIN_TYPES[$domain],
            fn (string $type) => (self::DIRECTIONS[$type] ?? null) === $direction,
        ));
    }

    public const TYPE_LABELS = [
        'QuoteSale' => 'Devis client', 'CustomerOrder' => 'Commande client', 'DeliveryNote' => 'Bon de livraison',
        'InvoiceSale' => 'Facture de vente', 'TicketSale' => 'Ticket de caisse', 'CreditNoteSale' => 'Avoir client',
        'PurchaseOrder' => 'Commande fournisseur', 'ReceiptNotePurchase' => 'Bon de réception',
        'InvoicePurchase' => "Facture d'achat", 'CreditNotePurchase' => 'Avoir fournisseur',
        'StockEntry' => 'Entrée de stock', 'StockExit' => 'Sortie de stock',
        'StockAdjustmentNote' => 'Ajustement de stock', 'StockTransfer' => 'Transfert de stock',
    ];

    public const ACTION_LABELS = [
        'view' => 'Voir', 'create' => 'Créer', 'update' => 'Modifier',
        'delete' => 'Supprimer', 'confirm' => 'Confirmer', 'cancel' => 'Annuler',
    ];

    /**
     * Un droit par type de document et par action.
     *
     * @return array<string, array{module: string, action: string, display_name: string}>
     */
    public static function permissionCatalogue(): array
    {
        $catalogue = [];
        foreach (self::TYPE_LABELS as $type => $label) {
            foreach (self::ACTION_LABELS as $action => $actionLabel) {
                $catalogue["doc_{$type}.{$action}"] = [
                    'module' => "doc_{$type}", 'action' => $action, 'display_name' => "{$label} — {$actionLabel}",
                ];
            }
        }

        return $catalogue;
    }

    public static function domainOfType(string $type): ?string
    {
        foreach (self::DOMAIN_TYPES as $domain => $types) {
            if (in_array($type, $types, true)) {
                return $domain;
            }
        }

        return null;
    }

    protected $fillable = [
        'document_incrementor_id',
        'reference',
        'document_type',
        'goods_returned',
        'document_title',
        'parent_id',
        'thirdPartner_id',
        'company_role',
        'user_id',
        'warehouse_id',
        'warehouse_dest_id',
        'pos_session_id',
        'status',
        'issued_at',
        'due_at',
        'notes',
        'ship_name',
        'ship_phone',
        'ship_address',
        'ship_city',
    ];

    protected $casts = [
        'goods_returned' => 'boolean',
        'issued_at' => 'date',
        'due_at'    => 'date',
    ];

    // ── Relations ─────────────────────────────────────────────────
    public function incrementor(): BelongsTo
    {
        return $this->belongsTo(DocumentIncrementor::class, 'document_incrementor_id');
    }

    public function thirdPartner(): BelongsTo
    {
        return $this->belongsTo(ThirdPartner::class, 'thirdPartner_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function warehouseDest(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_dest_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(DocumentHeader::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(DocumentHeader::class, 'parent_id');
    }

    /**
     * Whether this BL has been converted to an invoice.
     *
     * Two indicators are checked because we have two sources of truth:
     *  1. status === 'converted' is set explicitly when we invoice the
     *     BL via `DocumentVenteController::confirmer_reception`.
     *  2. The presence of an `InvoiceSale` child as a fallback for
     *     historical BLs converted before the status field carried
     *     'converted' (pre-2026-05-06).
     *
     * Used by frontend listings to grey out "billed" BLs and to skip
     * them in any sales aggregate (avoiding double-accounting).
     */
    public function isBilled(): bool
    {
        if ($this->status === 'converted') {
            return true;
        }
        return $this->document_type === 'DeliveryNote'
            && $this->children()->where('document_type', 'InvoiceSale')->exists();
    }

    /**
     * Ce document appartient-il a une caisse deja fermee ?
     *
     * Une fois la session close, ses chiffres sont arretes : `expected_cash` a
     * ete calcule, l'ecart constate, et le responsable va les endosser.
     * Annuler un ticket apres coup contrepasserait le stock et ferait mentir un
     * comptage deja signe.
     */
    public function belongsToClosedSession(): bool
    {
        if (!$this->pos_session_id) {
            return false;
        }

        return $this->posSession()->whereNotNull('closed_at')->exists();
    }

    /**
     * Le caissier n'a plus la main sur une caisse fermee ; un responsable, si —
     * une correction reste possible, mais elle est faite par quelqu'un d'autre
     * et tracee par le journal d'activite.
     */
    public function isSealedFor(?User $user): bool
    {
        if (!$this->belongsToClosedSession()) {
            return false;
        }

        return !($user?->isAdmin() || $user?->hasPermission('pos.supervise'));
    }

    public function lignes(): HasMany
    {
        return $this->hasMany(DocumentLigne::class, 'document_header_id')
                    ->orderBy('sort_order');
    }

    public function footer(): HasOne
    {
        return $this->hasOne(DocumentFooter::class, 'document_header_id');
    }

    /**
     * Les écritures de trésorerie saisies à la main qui pointent vers ce
     * document — un renvoi, jamais un règlement.
     */
    public function cashTransactions(): HasMany
    {
        return $this->hasMany(CashTransaction::class, 'document_header_id');
    }

    /**
     * Ce document est-il déjà porté par une écriture de trésorerie manuelle ?
     *
     * Le journal réunit deux sources : les écritures saisies et les règlements
     * des documents. Encaisser sur un document que quelqu'un a déjà passé à la
     * main ferait compter la somme deux fois — le solde de caisse serait faux,
     * et rien ne le signalerait.
     *
     * Les documents de caisse en sont exclus : leurs règlements restent hors du
     * journal jusqu'à la validation de la session, il n'y a donc rien à doubler.
     */
    public function hasManualTreasuryEntry(): bool
    {
        if ($this->pos_session_id) {
            return false;
        }

        return $this->cashTransactions()->where('ct_status', 'active')->exists();
    }

    public function stockMouvements(): HasMany
    {
        return $this->hasMany(StockMouvement::class, 'document_header_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'document_header_id');
    }

    public function posSession(): BelongsTo
    {
        return $this->belongsTo(PosSession::class);
    }

    // ── Type helpers ──────────────────────────────────────────────
    public function isType(string $type): bool         { return $this->document_type === $type; }
    public function isInvoiceSale(): bool               { return $this->isType('InvoiceSale'); }
    public function isPurchaseOrder(): bool              { return $this->isType('PurchaseOrder'); }
    public function isDeliveryNote(): bool               { return $this->isType('DeliveryNote'); }
    public function isCreditNoteSale(): bool             { return $this->isType('CreditNoteSale'); }
    public function isCreditNotePurchase(): bool         { return $this->isType('CreditNotePurchase'); }
    public function isQuoteSale(): bool                  { return $this->isType('QuoteSale'); }
    public function isCustomerOrder(): bool              { return $this->isType('CustomerOrder'); }
    public function isReceiptNotePurchase(): bool        { return $this->isType('ReceiptNotePurchase'); }
    public function isInvoicePurchase(): bool            { return $this->isType('InvoicePurchase'); }
    public function isReturnSale(): bool                 { return $this->isType('CreditNoteSale') && $this->goods_returned; }
    public function isReturnPurchase(): bool             { return $this->isType('CreditNotePurchase') && $this->goods_returned; }
    public function isStockEntry(): bool                 { return $this->isType('StockEntry'); }
    public function isStockExit(): bool                  { return $this->isType('StockExit'); }
    public function isStockAdjustment(): bool            { return $this->isType('StockAdjustmentNote'); }
    public function isTicketSale(): bool                  { return $this->isType('TicketSale'); }
    public function isStockTransfer(): bool              { return $this->isType('StockTransfer'); }
    public function isStockDocument(): bool              { return in_array($this->document_type, ['StockEntry','StockExit','StockAdjustmentNote','StockTransfer']); }
    public function isConverted(): bool                  { return $this->status === 'converted'; }
    public function isPaid(): bool                       { return $this->status === 'paid'; }
    public function isDraft(): bool                      { return $this->status === 'draft'; }
    public function isApplied(): bool                    { return $this->status === 'applied'; }

    // Backward-compatible aliases (deprecated)
    public function isInvoice(): bool             { return $this->isInvoiceSale(); }
    public function isQuote(): bool               { return $this->isQuoteSale(); }
    public function isCreditNote(): bool          { return $this->isCreditNoteSale(); }
    public function isReceiptNote(): bool         { return $this->isReceiptNotePurchase(); }
    public function isPurchaseInvoice(): bool     { return $this->isInvoicePurchase(); }

    // ── Conversion matrix ─────────────────────────────────────────
    public function canConvertTo(string $targetType): bool
    {
        $allowed = [
            'QuoteSale'            => ['CustomerOrder'],
            'CustomerOrder'        => ['DeliveryNote'],
            'DeliveryNote'         => ['InvoiceSale'],
            'InvoiceSale'          => ['CreditNoteSale'],
            'PurchaseOrder'        => ['ReceiptNotePurchase'],
            'ReceiptNotePurchase'  => ['InvoicePurchase'],
            'InvoicePurchase'      => ['CreditNotePurchase'],
            // Les documents de stock ne se convertissent pas
        ];

        return !$this->trashed()
            && in_array($targetType, $allowed[$this->document_type] ?? []);
    }
}

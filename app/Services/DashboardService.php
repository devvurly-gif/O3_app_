<?php

namespace App\Services;

use App\Support\BusinessDate;
use App\Models\DocumentFooter;
use App\Models\DocumentHeader;
use App\Models\DocumentLigne;
use App\Models\Payment;
use App\Models\PosSession;
use App\Models\Product;
use App\Models\ThirdPartner;
use App\Models\WarehouseHasStock;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    /** Documents that represent a real sale to a customer. */
    private const SALE_TYPES = ['TicketSale', 'InvoiceSale', 'DeliveryNote'];

    /**
     * Statuses that must never land in a total: not yet committed (draft),
     * void (cancelled), or already superseded by the document it became
     * (converted — the successor carries the amount).
     */
    private const NON_COUNTING_STATUSES = ['cancelled', 'draft', 'converted'];

    public function getKpis(): array
    {
        return CacheService::remember(
            CacheService::dashboardKey(),
            CacheService::TTL_SHORT,
            fn () => $this->buildKpis()
        );
    }

    private function buildKpis(): array
    {
        $now        = BusinessDate::today();
        $startMonth = $now->copy()->startOfMonth();
        $startPrev  = $now->copy()->subMonthNoOverflow()->startOfMonth();
        $endPrev    = $now->copy()->subMonthNoOverflow()->endOfMonth();
        $startToday = $now->copy()->startOfDay();

        return [
            'cards'              => $this->cards($startMonth, $startPrev, $endPrev, $startToday),
            'revenue_chart'      => $this->revenueChart(),
            'sales_purchases_chart' => $this->salesPurchasesChart(),
            'payment_methods'    => $this->paymentMethodsBreakdown($startMonth),
            'top_products'       => $this->topProducts($startMonth),
            'low_stock'          => $this->lowStock(),
            'recent_documents'   => $this->recentDocuments(),
            'pending_orders'     => $this->pendingOrders(),
            'top_clients'        => $this->topClients($startMonth),
            'credit_clients'     => $this->creditClients(),
            'bl_to_invoice'      => $this->blToInvoice(),
            'pos_today'          => $this->posToday($startToday),
            'overdue_invoices'   => $this->overdueInvoices(),
        ];
    }

    /**
     * How each card is rendered. Sent explicitly rather than inferred from the
     * card's position, so hiding one from the widget manager cannot push the
     * next card into a row that renders it differently.
     */
    private const CARD_GROUPS = [
        'ca_month'        => 'main',
        'purchases_month' => 'main',
        'payments_month'  => 'main',
        'outstanding'     => 'main',
        'today_sales'     => 'secondary',
        'margin_today'    => 'secondary',
        'margin_month'    => 'secondary',
        'invoices_month'  => 'secondary',
        'products'        => 'pill',
        'clients'         => 'pill',
        'suppliers'       => 'pill',
    ];

    // ── KPI cards with month-over-month trend ────────────────────────
    private function cards(Carbon $startMonth, Carbon $startPrev, Carbon $endPrev, Carbon $startToday): array
    {
        // Sales
        $caCurrent = $this->salesTotal($startMonth);
        $caPrev    = $this->salesTotal($startPrev, $endPrev);

        // Purchases
        $purchasesCurrent = $this->purchasesTotal($startMonth);
        $purchasesPrev    = $this->purchasesTotal($startPrev, $endPrev);

        // Payments received.
        //
        // `credit` is excluded: a POS "en compte" line is written as a Payment
        // row so the ticket balances, but no money changes hands — it is a
        // receivable. Counting it here inflated the takings by the exact
        // amount that also sits in amount_due, so the same dirham was reported
        // as both collected and owed. It is surfaced separately in `meta`.
        $paymentsCurrent = $this->collected($startMonth);
        $paymentsPrev    = $this->collected($startPrev, $endPrev);
        $creditCurrent   = $this->creditGranted($startMonth);

        // Documents de vente du mois (mêmes règles que le CA)
        $invoicesCurrent = $this->salesHeaders($startMonth)->count();
        $invoicesPrev    = $this->salesHeaders($startPrev, $endPrev)->count();

        // Outstanding.
        //
        // DeliveryNote must be in the list: a POS credit sale is stored as one
        // (PosService::createTicket), so the amount_due of every "en compte"
        // sale used to sit on a type this card excluded — the figure read 0
        // while real receivables were outstanding.
        //
        // A delivery note already turned into an invoice is skipped: the
        // invoice carries the same amount_due, and counting both would double
        // it. Same guard as marginBreakdown() and DocumentHeader::isBilled().
        $outstandingDue = $this->outstandingDue();

        // Today's sales (all types), net des avoirs
        $todaySales = $this->salesTotal($startToday);

        // Gross margin on the goods actually sold this month.
        $marginCurrent = $this->marginBreakdown($startMonth);
        $marginPrev    = $this->marginBreakdown($startPrev, $endPrev);

        // Same figure for today, compared against yesterday.
        $marginToday     = $this->marginBreakdown($startToday);
        $marginYesterday = $this->marginBreakdown(
            $startToday->copy()->subDay(),
            $startToday->copy()->subSecond(),
        );

        // Counters
        $productCount   = Product::where('p_status', true)->count();
        $clientCount    = ThirdPartner::whereIn('tp_Role', ['customer', 'both'])->where('tp_status', true)->count();
        $supplierCount  = ThirdPartner::whereIn('tp_Role', ['supplier', 'both'])->where('tp_status', true)->count();

        $cards = [
            // Main 4 cards (row 1)
            [
                'key'      => 'ca_month',
                'label'    => 'CA Ventes du mois',
                'value'    => round($caCurrent, 2),
                'prev'     => round($caPrev, 2),
                'trend'    => $this->trend($caCurrent, $caPrev),
                'currency' => true,
                'meta'     => $this->salesBreakdown($startMonth),
            ],
            [
                'key'      => 'purchases_month',
                'label'    => 'Achats du mois',
                'value'    => round($purchasesCurrent, 2),
                'prev'     => round($purchasesPrev, 2),
                'trend'    => $this->trend($purchasesCurrent, $purchasesPrev),
                'currency' => true,
                'meta'     => $this->purchasesBreakdown($startMonth),
            ],
            [
                'key'      => 'payments_month',
                'label'    => 'Encaissements du mois',
                'value'    => round($paymentsCurrent, 2),
                'prev'     => round($paymentsPrev, 2),
                'trend'    => $this->trend($paymentsCurrent, $paymentsPrev),
                'currency' => true,
                'meta'     => [
                    // Ventes en compte du mois : accordées, pas encaissées.
                    'credit_granted' => round($creditCurrent, 2),
                ],
            ],
            [
                'key'      => 'outstanding',
                'label'    => 'Créances en cours',
                'value'    => round($outstandingDue, 2),
                'prev'     => null,
                'trend'    => null,
                'currency' => true,
            ],
            // Row 2 (4 more cards)
            [
                'key'      => 'today_sales',
                'label'    => "Ventes aujourd'hui",
                'value'    => round($todaySales, 2),
                'currency' => true,
            ],
            [
                'key'      => 'margin_today',
                'label'    => "Bénéfice aujourd'hui",
                'value'    => round($marginToday['margin'], 2),
                'prev'     => round($marginYesterday['margin'], 2),
                'trend'    => $this->trend($marginToday['margin'], $marginYesterday['margin']),
                'currency' => true,
                'meta'     => [
                    'revenue_ht'     => round($marginToday['revenue'], 2),
                    'cogs'           => round($marginToday['cogs'], 2),
                    'rate'           => $marginToday['revenue'] > 0
                        ? round($marginToday['margin'] / $marginToday['revenue'] * 100, 1)
                        : null,
                    'uncosted_lines' => $marginToday['uncosted_lines'],
                ],
            ],
            [
                'key'      => 'margin_month',
                'label'    => 'Marge brute du mois',
                'value'    => round($marginCurrent['margin'], 2),
                'prev'     => round($marginPrev['margin'], 2),
                'trend'    => $this->trend($marginCurrent['margin'], $marginPrev['margin']),
                'currency' => true,
                'meta'     => [
                    'revenue_ht'     => round($marginCurrent['revenue'], 2),
                    'cogs'           => round($marginCurrent['cogs'], 2),
                    'rate'           => $marginCurrent['revenue'] > 0
                        ? round($marginCurrent['margin'] / $marginCurrent['revenue'] * 100, 1)
                        : null,
                    // Lines whose product carries neither cost nor purchase
                    // price: they inflate the margin, so the UI can warn.
                    'uncosted_lines' => $marginCurrent['uncosted_lines'],
                ],
            ],
            [
                'key'      => 'invoices_month',
                'label'    => 'Documents du mois',
                'value'    => $invoicesCurrent,
                'prev'     => $invoicesPrev,
                'trend'    => $this->trend($invoicesCurrent, $invoicesPrev),
                'currency' => false,
            ],
            [
                'key'   => 'products',
                'label' => 'Produits actifs',
                'value' => $productCount,
                'currency' => false,
            ],
            // Secondary pills
            [
                'key'   => 'clients',
                'label' => 'Clients',
                'value' => $clientCount,
            ],
            [
                'key'   => 'suppliers',
                'label' => 'Fournisseurs',
                'value' => $supplierCount,
            ],
        ];

        return array_map(
            fn (array $card) => $card + ['group' => self::CARD_GROUPS[$card['key']] ?? 'pill'],
            $cards,
        );
    }

    // ── Revenue chart (last 6 months — sales) ───────────────────────
    private function revenueChart(): array
    {
        return array_map(fn (Carbon $from) => [
            'month' => $from->format('Y-m'),
            'label' => $from->translatedFormat('M Y'),
            'total' => round($this->salesTotal($from, $from->copy()->endOfMonth()), 2),
        ], $this->lastSixMonths());
    }

    // ── Sales vs Purchases chart (last 6 months) ────────────────────
    private function salesPurchasesChart(): array
    {
        return array_map(function (Carbon $from) {
            $to = $from->copy()->endOfMonth();

            return [
                'label'     => $from->translatedFormat('M Y'),
                'sales'     => round($this->salesTotal($from, $to), 2),
                'purchases' => round($this->purchasesTotal($from, $to), 2),
            ];
        }, $this->lastSixMonths());
    }

    /** @return Carbon[] premier jour des 6 derniers mois, du plus ancien au courant */
    private function lastSixMonths(): array
    {
        return array_map(
            fn (int $i) => BusinessDate::today()->startOfMonth()->subMonths($i),
            range(5, 0),
        );
    }

    // ── Payment methods breakdown this month ─────────────────────────
    private function paymentMethodsBreakdown(Carbon $since): array
    {
        return Payment::where('paid_at', '>=', $since)
            ->whereHas('document', fn ($q) => $q->whereNotIn('status', ['cancelled']))
            ->select('method', DB::raw('SUM(amount) as total'), DB::raw('COUNT(*) as count'))
            ->groupBy('method')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($p) => [
                'method' => $p->method,
                'label'  => $this->paymentMethodLabel($p->method),
                'total'  => round($p->total, 2),
                'count'  => $p->count,
            ])
            ->toArray();
    }

    // ── Top 10 products by revenue this month ──────────────────────
    private function topProducts(Carbon $since): array
    {
        $signed = fn (string $expr) => "SUM(CASE WHEN h.document_type = 'CreditNoteSale' THEN -({$expr}) ELSE {$expr} END)";

        return DocumentLigne::query()
            ->join('document_headers as h', 'document_lignes.document_header_id', '=', 'h.id')
            ->where(fn ($q) => $q
                ->whereIn('h.id', $this->salesHeaders($since)->select('id'))
                ->orWhereIn('h.id', $this->creditNotes('CreditNoteSale', $since)->select('id')))
            ->select(
                'document_lignes.product_id',
                'document_lignes.designation',
                DB::raw($signed('document_lignes.quantity') . ' as total_qty'),
                DB::raw($signed('document_lignes.quantity * document_lignes.unit_price') . ' as total_revenue')
            )
            ->groupBy('document_lignes.product_id', 'document_lignes.designation')
            ->having('total_revenue', '>', 0)
            ->orderByDesc('total_revenue')
            ->limit(10)
            ->get()
            ->toArray();
    }

    // ── Low stock products ──────────────────────────────────────────
    private function lowStock(): array
    {
        return WarehouseHasStock::with(['product:id,p_title,p_sku', 'warehouse:id,wh_title'])
            ->where('stockLevel', '<=', 5)
            ->orderBy('stockLevel')
            ->limit(15)
            ->get()
            ->map(fn ($s) => [
                'product'    => $s->product?->p_title,
                'sku'        => $s->product?->p_sku,
                'warehouse'  => $s->warehouse?->wh_title,
                'stockLevel' => round($s->stockLevel, 2),
            ])
            ->toArray();
    }

    // ── Last 10 documents created ──────────────────────────────────
    private function recentDocuments(): array
    {
        return DocumentHeader::with(['thirdPartner:id,tp_title', 'footer:id,document_header_id,total_ttc'])
            ->latest()
            ->limit(10)
            ->get(['id', 'reference', 'document_type', 'status', 'thirdPartner_id', 'created_at'])
            ->toArray();
    }

    // ── Pending / unpaid invoices ──────────────────────────────────
    private function pendingOrders(): array
    {
        return DocumentHeader::with(['thirdPartner:id,tp_title', 'footer:id,document_header_id,total_ttc,amount_due'])
            ->whereIn('document_type', ['InvoiceSale', 'TicketSale'])
            ->whereIn('status', ['confirmed', 'partial', 'pending'])
            ->latest()
            ->limit(10)
            ->get(['id', 'reference', 'document_type', 'status', 'thirdPartner_id', 'created_at'])
            ->toArray();
    }

    // ── Top 5 clients by revenue this month ────────────────────────
    private function topClients(Carbon $since): array
    {
        return DocumentFooter::query()
            ->join('document_headers as h', 'document_footers.document_header_id', '=', 'h.id')
            ->join('third_partners', 'h.thirdPartner_id', '=', 'third_partners.id')
            ->where(fn ($q) => $q
                ->whereIn('h.id', $this->salesHeaders($since)->select('id'))
                ->orWhereIn('h.id', $this->creditNotes('CreditNoteSale', $since)->select('id')))
            ->where('third_partners.tp_code', '!=', 'CLIENT-COMPTOIR')
            ->select(
                'third_partners.id',
                'third_partners.tp_title',
                DB::raw("SUM(CASE WHEN h.document_type = 'CreditNoteSale' THEN -document_footers.total_ttc ELSE document_footers.total_ttc END) as total_revenue"),
                DB::raw("SUM(h.document_type <> 'CreditNoteSale') as invoice_count")
            )
            ->groupBy('third_partners.id', 'third_partners.tp_title')
            ->having('total_revenue', '>', 0)
            ->orderByDesc('total_revenue')
            ->limit(5)
            ->get()
            ->toArray();
    }

    // ── Clients "en compte" with outstanding credit ─────────────────
    private function creditClients(): array
    {
        return ThirdPartner::where('type_compte', 'en_compte')
            ->where('encours_actuel', '>', 0)
            ->select('id', 'tp_title', 'encours_actuel', 'seuil_credit')
            ->orderByDesc('encours_actuel')
            ->limit(10)
            ->get()
            ->map(fn ($c) => [
                'id'             => $c->id,
                'tp_title'       => $c->tp_title,
                'encours_actuel' => round(floatval($c->encours_actuel), 2),
                'seuil_credit'   => round(floatval($c->seuil_credit), 2),
                'usage_pct'      => $c->seuil_credit > 0
                    ? round(($c->encours_actuel / $c->seuil_credit) * 100, 1)
                    : null,
            ])
            ->toArray();
    }

    // ── BL (DeliveryNotes) pending invoice conversion ───────────────
    private function blToInvoice(): array
    {
        return DocumentHeader::with(['thirdPartner:id,tp_title', 'footer:id,document_header_id,total_ttc'])
            ->where('document_type', 'DeliveryNote')
            ->where('status', 'confirmed')
            ->latest()
            ->limit(10)
            ->get(['id', 'reference', 'status', 'thirdPartner_id', 'created_at'])
            ->toArray();
    }

    // ── POS today summary ───────────────────────────────────────────
    private function posToday(Carbon $startToday): array
    {
        $tickets = DocumentHeader::where('document_type', 'TicketSale')
            ->where('issued_at', '>=', $startToday)
            ->whereNotIn('status', ['cancelled']);

        $ticketCount = (clone $tickets)->count();

        $totalTtc = DocumentFooter::whereHas('header', fn ($q) =>
            $q->where('document_type', 'TicketSale')
              ->whereNotIn('status', ['cancelled'])
              ->where('issued_at', '>=', $startToday)
        )->sum('total_ttc');

        // Active sessions
        $activeSessions = PosSession::whereNull('closed_at')
            ->with('terminal:id,name', 'user:id,name')
            ->get()
            ->map(fn ($s) => [
                'id'        => $s->id,
                'terminal'  => $s->terminal?->name ?? '—',
                'user'      => $s->user?->name ?? '—',
                'opened_at' => $s->opened_at,
            ])
            ->toArray();

        return [
            'ticket_count'    => $ticketCount,
            'total_ttc'       => round($totalTtc, 2),
            'active_sessions' => $activeSessions,
        ];
    }

    // ── Overdue invoices (past due_at) ──────────────────────────────
    private function overdueInvoices(): array
    {
        return DocumentHeader::with(['thirdPartner:id,tp_title', 'footer:id,document_header_id,total_ttc,amount_due'])
            ->where('document_type', 'InvoiceSale')
            ->whereIn('status', ['confirmed', 'partial', 'pending'])
            ->whereNotNull('due_at')
            ->where('due_at', '<', Carbon::now())
            ->orderBy('due_at')
            ->limit(10)
            ->get(['id', 'reference', 'status', 'thirdPartner_id', 'due_at', 'created_at'])
            ->toArray();
    }

    // ── Helpers ─────────────────────────────────────────────────────
    /**
     * Money actually received over a window: every payment method except
     * `credit`, which records a sale on account, not a collection.
     */
    private function collected(Carbon $from, ?Carbon $to = null): float
    {
        return (float) $this->paymentsOnSales($from, $to)
            ->where('method', '!=', 'credit')
            ->sum('amount');
    }

    /**
     * The counterpart of collected(): credit granted over the same window.
     */
    private function creditGranted(Carbon $from, ?Carbon $to = null): float
    {
        return (float) $this->paymentsOnSales($from, $to)
            ->where('method', 'credit')
            ->sum('amount');
    }

    private function paymentsOnSales(Carbon $from, ?Carbon $to = null): Builder
    {
        return Payment::query()
            ->when(
                $to,
                fn ($q) => $q->whereBetween('paid_at', [$from, $to]),
                fn ($q) => $q->where('paid_at', '>=', $from),
            )
            ->whereHas('document', fn ($q) => $q->whereIn('document_type', self::SALE_TYPES));
    }

    /**
     * What counts as selling in the period: invoices and POS tickets, plus
     * customer delivery notes that are confirmed but not yet invoiced (a credit
     * sale at the POS is stored as one). A delivery note already turned into an
     * invoice is skipped: its amount comes back through that invoice.
     *
     * @param array<int, string> $types
     */
    private function salesHeaders(?Carbon $from = null, ?Carbon $to = null, array $types = self::SALE_TYPES): Builder
    {
        $direct = array_values(array_intersect(['InvoiceSale', 'TicketSale'], $types));

        return $this->inPeriod(DocumentHeader::query(), $from, $to)
            ->where(function ($q) use ($types, $direct) {
                $q->whereRaw('1 = 0');
                if ($direct) {
                    $q->orWhere(fn ($q2) => $q2
                        ->whereIn('document_type', $direct)
                        ->whereNotIn('status', ['cancelled']));
                }
                if (in_array('DeliveryNote', $types, true)) {
                    // 'delivered' n'est posé qu'à la facturation groupée.
                    $q->orWhere(fn ($q2) => $q2
                        ->where('document_type', 'DeliveryNote')
                        ->whereNotIn('status', [...self::NON_COUNTING_STATUSES, 'delivered'])
                        ->whereDoesntHave('children', fn ($c) => $c->where('document_type', 'InvoiceSale')));
                }
            });
    }

    /** Les avoirs vont en sens inverse : ils se déduisent. */
    private function creditNotes(string $type, ?Carbon $from = null, ?Carbon $to = null): Builder
    {
        return $this->inPeriod(DocumentHeader::query(), $from, $to)
            ->where('document_type', $type)
            ->whereNotIn('status', self::NON_COUNTING_STATUSES);
    }

    private function inPeriod(Builder $query, ?Carbon $from, ?Carbon $to): Builder
    {
        return $query
            ->when($from, fn ($q) => $q->where('issued_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('issued_at', '<=', $to));
    }

    private function footerSum(Builder $headers): float
    {
        return (float) DocumentFooter::query()
            ->whereIn('document_header_id', $headers->select('id'))
            ->sum('total_ttc');
    }

    /** Ventes nettes des avoirs. */
    private function salesTotal(Carbon $from, ?Carbon $to = null): float
    {
        return $this->footerSum($this->salesHeaders($from, $to))
            - $this->footerSum($this->creditNotes('CreditNoteSale', $from, $to));
    }

    /**
     * Split of the month's sales (same rules as salesHeaders): invoices and
     * tickets vs confirmed delivery notes not yet invoiced, before credit notes.
     *
     * @return array{invoices: float, receipts: float, credits?: float}
     */
    private function salesBreakdown(Carbon $from): array
    {
        return [
            'invoices' => round($this->footerSum($this->salesHeaders($from, null, ['InvoiceSale', 'TicketSale'])), 2),
            'receipts' => round($this->footerSum($this->salesHeaders($from, null, ['DeliveryNote'])), 2),
        ] + array_filter(['credits' => round($this->footerSum($this->creditNotes('CreditNoteSale', $from)), 2)]);
    }

    /**
     * Ce que les clients doivent encore. Les avoirs d'un client (moins ce qui
     * lui a été remboursé) réduisent sa dette, sans entamer celle des autres.
     */
    private function outstandingDue(): float
    {
        $byClient = fn (Builder $headers, string $expr) => DocumentFooter::query()
            ->join('document_headers as h', 'document_footers.document_header_id', '=', 'h.id')
            ->whereIn('h.id', $headers->select('id'))
            ->selectRaw("COALESCE(h.thirdPartner_id, 0) as client, SUM({$expr}) as total")
            ->groupBy('client')
            ->pluck('total', 'client');

        // total − payé, et non amount_due : celui-ci est déjà diminué des avoirs.
        $due = $byClient(
            $this->salesHeaders()->whereNotIn('status', ['paid', 'cancelled']),
            'document_footers.total_ttc - COALESCE(document_footers.amount_paid, 0)',
        );
        $credits = $byClient(
            $this->creditNotes('CreditNoteSale'),
            'document_footers.total_ttc - COALESCE(document_footers.amount_paid, 0)',
        );

        return (float) $due->map(fn ($total, $client) => max(0, $total - ($credits[$client] ?? 0)))->sum();
    }

    /**
     * Split of the month's purchases (same rules as scopePurchases): purchase
     * invoices vs confirmed receipt notes not yet invoiced. Sum = purchasesTotal.
     *
     * @return array{invoices: float, receipts: float}
     */
    private function purchasesBreakdown(Carbon $from): array
    {
        $sum = fn (string $type) => (float) DocumentFooter::query()
            ->whereHas('header', function ($q) use ($from, $type) {
                $this->scopePurchases($q);
                $q->where('document_type', $type)->where('issued_at', '>=', $from);
            })
            ->sum('total_ttc');

        return [
            'invoices' => round($sum('InvoicePurchase'), 2),
            'receipts' => round($sum('ReceiptNotePurchase'), 2),
        ] + array_filter(['credits' => round($this->footerSum($this->creditNotes('CreditNotePurchase', $from)), 2)]);
    }

    private function purchasesTotal(Carbon $from, ?Carbon $to = null): float
    {
        $gross = (float) DocumentFooter::query()
            ->whereHas('header', function ($q) use ($from, $to) {
                $this->scopePurchases($q);
                if ($to) {
                    $q->whereBetween('issued_at', [$from, $to]);
                } else {
                    $q->where('issued_at', '>=', $from);
                }
            })
            ->sum('total_ttc');

        return $gross - $this->footerSum($this->creditNotes('CreditNotePurchase', $from, $to));
    }

    /**
     * What counts as buying this month: purchase invoices, plus receipt notes
     * that are confirmed but not yet invoiced. A purchase *order* is only an
     * intent to buy, so it no longer counts — it used to, which inflated the
     * figure with goods that may never have arrived.
     *
     * A receipt note already turned into an invoice is skipped: its amount
     * comes back through that invoice (same guard as the sales side).
     */
    private function scopePurchases($q): void
    {
        $q->whereNotIn('status', self::NON_COUNTING_STATUSES)
          ->where(function ($q2) {
              $q2->where('document_type', 'InvoicePurchase')
                 ->orWhere(fn ($q3) => $q3
                     ->where('document_type', 'ReceiptNotePurchase')
                     ->whereDoesntHave('children', fn ($c) => $c->where('document_type', 'InvoicePurchase')));
          });
    }

    /**
     * Gross margin on what was actually sold: the HT total of every sale line
     * (discounts applied, VAT excluded) minus the cost of those very goods.
     *
     * This used to be `sales TTC - purchases TTC`, which measured something
     * else entirely — restocking done in a month has no relation to what that
     * month sold, and VAT belongs to neither side of a margin.
     *
     * Cost basis is p_cost (coût de revient), falling back to p_purchasePrice
     * when it is not filled in; lines with neither are counted separately so
     * the figure can be qualified rather than silently overstated.
     *
     * @return array{revenue: float, cogs: float, margin: float, uncosted_lines: int}
     */
    private function marginBreakdown(Carbon $from, ?Carbon $to = null): array
    {
        $cost = 'COALESCE(NULLIF(p.p_cost, 0), NULLIF(p.p_purchasePrice, 0), 0)';

        $signedCost = "CASE WHEN h.document_type <> 'CreditNoteSale' THEN document_lignes.quantity * {$cost}"
            . " WHEN h.goods_returned = 1 THEN -(document_lignes.quantity * {$cost}) ELSE 0 END";

        // Les lignes copiées par un retour n'ont pas de total : on le refait
        // depuis la quantité, le prix et la remise.
        $creditHt = 'document_lignes.quantity * document_lignes.unit_price * (1 - COALESCE(document_lignes.discount_percent, 0) / 100)';

        $row = DocumentLigne::query()
            ->join('document_headers as h', 'h.id', '=', 'document_lignes.document_header_id')
            ->leftJoin('products as p', 'p.id', '=', 'document_lignes.product_id')
            ->where('document_lignes.line_type', 'product')
            ->where('document_lignes.status', 'active')
            ->where(fn ($q) => $q
                ->whereIn('h.id', $this->salesHeaders($from, $to)->whereNotIn('status', self::NON_COUNTING_STATUSES)->select('id'))
                ->orWhereIn('h.id', $this->creditNotes('CreditNoteSale', $from, $to)->select('id')))
            ->selectRaw("
                COALESCE(SUM(CASE WHEN h.document_type = 'CreditNoteSale' THEN -({$creditHt}) ELSE document_lignes.total_ligne_ht END), 0) AS revenue,
                COALESCE(SUM({$signedCost}), 0)                          AS cogs,
                COALESCE(SUM(CASE WHEN {$cost} = 0 THEN 1 ELSE 0 END), 0) AS uncosted
            ")
            ->first();

        $revenue = (float) ($row->revenue ?? 0);
        $cogs    = (float) ($row->cogs ?? 0);

        return [
            'revenue'        => $revenue,
            'cogs'           => $cogs,
            'margin'         => $revenue - $cogs,
            'uncosted_lines' => (int) ($row->uncosted ?? 0),
        ];
    }

    private function trend(float $current, float $previous): ?float
    {
        if ($previous == 0) {
            return $current > 0 ? 100.0 : null;
        }
        return round(($current - $previous) / abs($previous) * 100, 1);
    }

    private function paymentMethodLabel(string $method): string
    {
        return match ($method) {
            'cash'          => 'Espèces',
            'card'          => 'Carte bancaire',
            'credit'        => 'En Compte',
            'cheque'        => 'Chèque',
            'bank_transfer' => 'Virement',
            'effet'         => 'Effet',
            default         => ucfirst($method),
        };
    }
}

<?php

namespace App\Services;

use App\Models\DocumentHeader;
use App\Models\DocumentLigne;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Lignes et totaux d'un avoir de retour : on ne rend que ce qui n'a pas déjà
 * été rendu, sur le document comme sur le bon ou la facture qui lui est liée.
 */
class ReturnService
{
    private const CREDIT_TYPES = ['CreditNoteSale', 'CreditNotePurchase'];

    /**
     * À appeler dans la transaction qui crée l'avoir.
     *
     * @param array<int, array{product_id: int, quantity: float|int|string}>|null $requested retour partiel
     */
    public function fill(DocumentHeader $source, DocumentHeader $creditNote, ?array $requested = null): void
    {
        // Deux retours lancés en même temps ne doivent pas lire le même restant.
        DocumentHeader::query()->whereKey($source->id)->lockForUpdate()->first();

        $returned = $this->alreadyReturned($source, $creditNote);
        $untouched = $returned === [] && ! $requested;
        $wanted = $requested ? collect($requested)->pluck('quantity', 'product_id') : null;

        $totals = ['total_ht' => 0.0, 'total_tax' => 0.0];
        $quantityBack = 0.0;

        foreach ($source->lignes as $ligne) {
            $key = $this->key($ligne);
            $sold = (float) $ligne->quantity;
            $consumed = min($sold, $returned[$key] ?? 0);
            $returned[$key] = ($returned[$key] ?? 0) - $consumed;
            $quantity = $sold - $consumed;

            if ($wanted !== null) {
                if (! $wanted->has($ligne->product_id)) {
                    continue;
                }
                $quantity = min((float) $wanted[$ligne->product_id], $quantity);
            }

            if ($sold > 0 && $quantity <= 0) {
                continue;
            }

            $copy = DocumentLigne::create([
                'document_header_id' => $creditNote->id,
                'product_id'         => $ligne->product_id,
                'sort_order'         => $ligne->sort_order,
                'line_type'          => $ligne->line_type,
                'designation'        => $ligne->designation,
                'reference'          => $ligne->reference,
                'quantity'           => $quantity,
                'unit'               => $ligne->unit,
                'unit_price'         => $ligne->unit_price,
                'discount_percent'   => $ligne->discount_percent,
                'tax_percent'        => $ligne->tax_percent,
            ]);

            $quantityBack += $quantity;
            $totals['total_ht'] += (float) $copy->total_ligne_ht;
            $totals['total_tax'] += (float) $copy->total_tax;
        }

        if ($quantityBack <= 0) {
            throw new HttpException(422, 'Cette marchandise a déjà été entièrement retournée.');
        }

        // Retour complet en une fois : on reprend les totaux du document, qui
        // peuvent porter une remise globale.
        $footer = $untouched && $source->footer
            ? $source->footer->only(['total_ht', 'total_discount', 'total_tax', 'total_ttc'])
            : [
                'total_ht'       => round($totals['total_ht'], 2),
                'total_discount' => 0,
                'total_tax'      => round($totals['total_tax'], 2),
                'total_ttc'      => round($totals['total_ht'] + $totals['total_tax'], 2),
            ];

        $creditNote->footer()->create($footer + ['amount_paid' => 0, 'amount_due' => 0]);
    }

    /** @return array<string, float> quantités déjà rendues, par article */
    private function alreadyReturned(DocumentHeader $source, DocumentHeader $creditNote): array
    {
        $family = [$source->id];

        if ($source->parent_id && in_array($source->document_type, ['InvoiceSale', 'InvoicePurchase'], true)) {
            $family[] = $source->parent_id;
        }

        $family = array_merge($family, DocumentHeader::query()
            ->where('parent_id', $source->id)
            ->whereIn('document_type', ['InvoiceSale', 'InvoicePurchase'])
            ->pluck('id')
            ->all());

        $returned = [];

        $lines = DocumentLigne::query()
            ->whereIn('document_header_id', DocumentHeader::query()
                ->whereIn('parent_id', $family)
                ->whereKeyNot($creditNote->id)
                ->whereIn('document_type', self::CREDIT_TYPES)
                ->where('goods_returned', true)
                ->whereNotIn('status', ['draft', 'cancelled'])
                ->select('id'))
            ->get();

        foreach ($lines as $line) {
            $key = $this->key($line);
            $returned[$key] = ($returned[$key] ?? 0) + (float) $line->quantity;
        }

        return $returned;
    }

    private function key(DocumentLigne $line): string
    {
        return $line->product_id ? "p{$line->product_id}" : "d{$line->designation}";
    }
}

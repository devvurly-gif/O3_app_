<?php

namespace Tests\Feature\Api;

use App\Models\DocumentFooter;
use App\Models\DocumentHeader;
use App\Models\ThirdPartner;
use App\Models\User;
use App\Services\DashboardService;
use Tests\Concerns\RefreshTenantDatabase;
use Tests\TestCase;

/** Tableau de bord : les BL comptent, les avoirs se déduisent. */
class DashboardReturnsTest extends TestCase
{
    use RefreshTenantDatabase;

    public function test_delivery_notes_count_and_credit_notes_are_deducted(): void
    {
        $user = User::factory()->create();
        $client = ThirdPartner::factory()->customer()->create();

        $document = function (string $type, float $total) use ($user, $client) {
            $header = DocumentHeader::factory()->create([
                'document_type'   => $type,
                'status'          => 'confirmed',
                'user_id'         => $user->id,
                'thirdPartner_id' => $client->id,
                'issued_at'       => now(),
            ]);
            DocumentFooter::factory()->create([
                'document_header_id' => $header->id,
                'total_ttc'          => $total,
                'amount_paid'        => 0,
                'amount_due'         => $total,
            ]);
        };

        $document('DeliveryNote', 1320);
        $document('CreditNoteSale', 1320);
        $document('DeliveryNote', 1100);

        $kpis = app(DashboardService::class)->getKpis();
        $cards = collect($kpis['cards'])->keyBy('key');

        $this->assertEquals(1100, $cards['ca_month']['value']);
        $this->assertEquals(1320, $cards['ca_month']['meta']['credits']);
        $this->assertEquals(1100, $cards['outstanding']['value']);
        $this->assertEquals(1100, $cards['today_sales']['value']);
        $this->assertEquals(2, $cards['invoices_month']['value']);
        $this->assertEquals(1100, $kpis['revenue_chart'][5]['total']);
        $this->assertEquals(1100, $kpis['sales_purchases_chart'][5]['sales']);
        $this->assertEquals(1100, $kpis['top_clients'][0]['total_revenue']);
    }
}

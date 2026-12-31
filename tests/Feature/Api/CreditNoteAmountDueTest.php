<?php

namespace Tests\Feature\Api;

use App\Models\DocumentFooter;
use App\Models\DocumentHeader;
use App\Models\ThirdPartner;
use App\Models\User;
use App\Services\DashboardService;
use Tests\Concerns\RefreshTenantDatabase;
use Tests\TestCase;

/** Un avoir diminue le reste à encaisser du document qu'il vise. */
class CreditNoteAmountDueTest extends TestCase
{
    use RefreshTenantDatabase;

    private User $user;

    private ThirdPartner $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->admin()->create();
        $this->client = ThirdPartner::factory()->customer()->create();
    }

    private function document(string $type, float $total, ?DocumentHeader $parent = null): DocumentHeader
    {
        $header = DocumentHeader::factory()->create([
            'document_type'   => $type,
            'status'          => 'confirmed',
            'user_id'         => $this->user->id,
            'thirdPartner_id' => $this->client->id,
            'parent_id'       => $parent?->id,
            'issued_at'       => now(),
        ]);
        DocumentFooter::factory()->create([
            'document_header_id' => $header->id,
            'total_ttc'          => $total,
            'amount_paid'        => 0,
            'amount_due'         => $type === 'CreditNoteSale' ? 0 : $total,
        ]);

        return $header;
    }

    private function due(DocumentHeader $header): float
    {
        return (float) $header->footer()->first()->amount_due;
    }

    public function test_a_returned_delivery_note_is_no_longer_collected(): void
    {
        $returned = $this->document('DeliveryNote', 1320);
        $credit = $this->document('CreditNoteSale', 1320, $returned);
        $kept = $this->document('DeliveryNote', 1100);

        $this->assertEquals(0, $this->due($returned));
        $this->assertEquals('confirmed', $returned->fresh()->status);

        \App\Models\Setting::set('ventes', 'paiement_sur_bl', 'true');

        $this->actingAs($this->user, 'sanctum')
            ->postJson("/api/third-partners/{$this->client->id}/bulk-payment", ['amount' => 2420, 'method' => 'cash'])
            ->assertOk()->assertJsonPath('total_applied', 1100);

        $this->assertEquals(0, $this->due($kept));

        $cards = collect(app(DashboardService::class)->getKpis()['cards'])->keyBy('key');
        $this->assertEquals(0, $cards['outstanding']['value']);

        // L'avoir annulé, la dette revient.
        $credit->update(['status' => 'cancelled']);
        $this->assertEquals(1320, $this->due($returned));
        $this->assertEquals(0, $this->due($kept));
    }

    public function test_a_payment_and_a_later_invoice_keep_the_deduction(): void
    {
        $note = $this->document('DeliveryNote', 1000);
        $this->document('CreditNoteSale', 400, $note);
        $this->assertEquals(600, $this->due($note));

        $note->footer()->first()->recalculateAmountDue();
        $this->assertEquals(600, $this->due($note));

        $invoice = $this->document('InvoiceSale', 1000, $note);
        $this->assertEquals(600, $this->due($invoice));
    }
}

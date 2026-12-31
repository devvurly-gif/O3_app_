<?php

namespace Tests\Feature\Api;

use App\Models\DocumentFooter;
use App\Models\DocumentHeader;
use App\Models\DocumentLigne;
use App\Models\Product;
use App\Models\ThirdPartner;
use App\Models\User;
use Tests\Concerns\RefreshTenantDatabase;
use Tests\TestCase;

/** Les trois gestes qu'un utilisateur ne doit pas pouvoir faire. */
class EndUserGuardsTest extends TestCase
{
    use RefreshTenantDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
    }

    private function document(string $type, string $status = 'confirmed'): DocumentHeader
    {
        $header = DocumentHeader::factory()->create([
            'document_type'   => $type,
            'status'          => $status,
            'user_id'         => $this->admin->id,
            'thirdPartner_id' => ThirdPartner::factory()->customer()->create()->id,
        ]);
        DocumentLigne::create([
            'document_header_id' => $header->id,
            'product_id'         => Product::factory()->create()->id,
            'designation'        => 'Perceuse',
            'quantity'           => 10,
            'unit_price'         => 100,
            'discount_percent'   => 0,
            'tax_percent'        => 20,
        ]);
        DocumentFooter::factory()->create([
            'document_header_id' => $header->id,
            'total_ht'           => 1000,
            'total_tax'          => 200,
            'total_ttc'          => 1200,
            'amount_paid'        => 0,
            'amount_due'         => 1200,
        ]);

        return $header;
    }

    public function test_a_payment_cannot_exceed_what_is_due(): void
    {
        $invoice = $this->document('InvoiceSale');

        $pay = fn (float $amount) => $this->actingAs($this->admin, 'sanctum')->postJson('/api/payments', [
            'document_header_id' => $invoice->id, 'amount' => $amount, 'method' => 'cash', 'paid_at' => now()->toDateString(),
        ]);

        $pay(99999)->assertStatus(422)->assertJsonValidationErrors('amount');
        $pay(1200)->assertCreated();
        $pay(1)->assertStatus(422);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_goods_cannot_be_returned_twice(): void
    {
        $note = $this->document('DeliveryNote');
        $productId = $note->lignes()->first()->product_id;
        $return = fn (array $payload = []) => $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/ventes/documents/{$note->id}/retour-client", $payload);

        $return(['lines' => [['product_id' => $productId, 'quantity' => 2]]])->assertSuccessful();
        // Le reste seulement : 8 et non 10.
        $return()->assertSuccessful();
        $return()->assertStatus(422);

        $credits = DocumentHeader::where('document_type', 'CreditNoteSale')->with(['lignes', 'footer'])->get();
        $this->assertCount(2, $credits);
        $this->assertEquals(10, $credits->flatMap->lignes->sum('quantity'));
        $this->assertEquals(1200, $credits->sum(fn ($c) => (float) $c->footer->total_ttc));
        $this->assertEquals(960, (float) $credits->last()->lignes->first()->total_ttc);
        $this->assertEquals(0, (float) $note->footer()->first()->amount_due);
    }

    public function test_the_cashier_dashboard_hides_purchases_and_margin(): void
    {
        $this->document('InvoicePurchase');

        $kpis = $this->actingAs(User::factory()->cashier()->create(), 'sanctum')
            ->getJson('/api/dashboard')->assertOk()->json();
        $keys = collect($kpis['cards'])->pluck('key');

        $this->assertContains('ca_month', $keys);
        foreach (['purchases_month', 'suppliers', 'margin_today', 'margin_month'] as $hidden) {
            $this->assertNotContains($hidden, $keys);
        }
        $this->assertSame([], $kpis['sales_purchases_chart']);
        $this->assertNotContains('InvoicePurchase', collect($kpis['recent_documents'])->pluck('document_type'));

        // Le cache est commun : l'administrateur voit toujours tout.
        $admin = $this->actingAs($this->admin, 'sanctum')->getJson('/api/dashboard')->json();
        $this->assertContains('purchases_month', collect($admin['cards'])->pluck('key'));
        $this->assertNotEmpty($admin['sales_purchases_chart']);
    }
}

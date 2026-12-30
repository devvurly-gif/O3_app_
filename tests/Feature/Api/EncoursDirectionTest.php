<?php

namespace Tests\Feature\Api;

use App\Models\DocumentFooter;
use App\Models\DocumentHeader;
use App\Models\ThirdPartner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Le solde suit le sens des documents : ce qui sort chez un client s'ajoute,
 * ce qui rentre (retour, avoir) se retranche.
 */
class EncoursDirectionTest extends TestCase
{
    use RefreshDatabase;

    private function document(ThirdPartner $partner, string $type, float $ttc): void
    {
        $doc = DocumentHeader::factory()->create([
            'document_type' => $type, 'status' => 'confirmed', 'thirdPartner_id' => $partner->id,
        ]);
        DocumentFooter::factory()->create(['document_header_id' => $doc->id, 'total_ttc' => $ttc]);
    }

    public function test_credit_notes_reduce_what_the_customer_owes(): void
    {
        $partner = ThirdPartner::factory()->create();
        $this->document($partner, 'InvoiceSale', 2000);
        $this->document($partner, 'CreditNoteSale', 300);
        $this->document($partner, 'CreditNoteSale', 200);

        $this->assertSame(1500.0, $partner->recalculateEncours());
    }

    public function test_supplier_side_is_the_mirror(): void
    {
        $partner = ThirdPartner::factory()->create();
        $this->document($partner, 'InvoicePurchase', 1000);
        $this->document($partner, 'CreditNotePurchase', 150);

        $this->assertSame(850.0, $partner->recalculateEncours());
    }
}

<?php

namespace Tests\Feature\Api;

use App\Models\AgentEvent;
use App\Models\ThirdPartner;
use App\Models\User;
use Database\Seeders\AgentFoundationSeeder;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Concerns\RefreshTenantDatabase;
use Tests\TestCase;

/** « Créer le fournisseur X » : proposé par l'orchestrateur, créé au clic. */
class OrchestratorThirdPartnerTest extends TestCase
{
    use RefreshTenantDatabase, InteractsWithTenancy;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AgentFoundationSeeder::class);
        $this->admin = User::factory()->admin()->create();
        $this->fakeTenant(['plan' => 'pro', 'status' => \App\Enums\TenantStatus::Active, 'agents_enabled' => true]);
    }

    private function say(string $text): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->admin, 'sanctum')->postJson('/api/agents/orchestrateur', ['message' => $text])->assertCreated();
    }

    public function test_a_supplier_is_proposed_then_created_on_confirmation_only(): void
    {
        $this->say('creer le fournisseur Espace Equipement');
        $this->assertSame(0, ThirdPartner::count());                                   // rien avant le clic
        $event = AgentEvent::where('type', 'tiers_creation')->firstOrFail();

        $this->say("applique le lot #{$event->id}");
        $partner = ThirdPartner::firstOrFail();
        $this->assertSame('Espace Equipement', $partner->tp_title);
        $this->assertSame('supplier', $partner->tp_Role);

        $this->say("applique le lot #{$event->id}");                                   // un second clic ne double pas
        $this->say('Créer le fournisseur espace equipement');                          // ni une seconde demande
        $this->assertSame(1, ThirdPartner::count());
    }

    public function test_a_customer_with_contact_details_and_an_ignored_proposal(): void
    {
        $this->say('nouveau client Atlas Bati, tél 0522 00 00 00, ICE 001234567000089, ville Casablanca');
        $event = AgentEvent::where('type', 'tiers_creation')->firstOrFail();
        $this->say("applique le lot #{$event->id}");
        $partner = ThirdPartner::firstOrFail();
        $this->assertSame(['Atlas Bati', 'customer', '0522 00 00 00', '001234567000089', 'Casablanca'],
            [$partner->tp_title, $partner->tp_Role, $partner->tp_phone, $partner->tp_Ice_Number, $partner->tp_city]);

        $this->say('ajoute le fournisseur Delta');
        $second = AgentEvent::where('type', 'tiers_creation')->latest('id')->firstOrFail();
        $this->say("ignore le lot #{$second->id}");
        $this->assertSame(1, ThirdPartner::count());
    }

    public function test_other_sentences_are_not_read_as_a_creation(): void
    {
        foreach (['créer une facture pour le client Atlas', 'comment créer un fournisseur ?', 'ajoute le fournisseur Delta au produit PRC1', 'nouveaux clients du mois'] as $text) {
            $this->say($text);
        }
        $this->assertSame(0, AgentEvent::where('type', 'tiers_creation')->count());
    }
}

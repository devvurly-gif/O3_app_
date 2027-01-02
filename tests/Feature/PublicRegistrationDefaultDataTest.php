<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\PosTerminal;
use App\Models\PriceList;
use App\Models\Tenant;
use App\Models\ThirdPartner;
use App\Models\Warehouse;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Concerns\RefreshTenantDatabase;
use Tests\TestCase;

/**
 * Un client inscrit par `/register` doit trouver le même espace prêt à l'emploi
 * qu'un client créé depuis la console centrale.
 */
class PublicRegistrationDefaultDataTest extends TestCase
{
    use InteractsWithTenancy;
    use RefreshTenantDatabase;

    public function test_un_client_inscrit_seul_recoit_les_donnees_par_defaut(): void
    {
        Mail::fake();
        // Pas de vraie base `tenant<id>` : la tenancy reste sur la base de test.
        Event::fake([TenantCreated::class]);
        $this->tenantsOnTheTestDatabase([]);

        $this->postJson('http://localhost/api/central/register', [
            'tenant_id'             => 'nouveau',
            'company_name'          => 'Société Nouvelle',
            'admin_name'            => 'Admin',
            'email'                 => 'admin@nouvelle.ma',
            'password'              => 'Motdepasse-2027!',
            'password_confirmation' => 'Motdepasse-2027!',
            'accept_terms'          => true,
        ])->assertSuccessful();

        $this->postJson('http://localhost/api/central/register/verify', [
            'token' => Tenant::findOrFail('nouveau')->verification_token,
        ])->assertOk();

        $this->assertTrue(Category::where('ctg_title', 'Non catégorisé')->exists(), 'catégorie');
        $this->assertTrue(Brand::where('br_title', 'Marque inconnue')->exists(), 'marque');
        $this->assertTrue(Warehouse::where('wh_title', 'Dépôt Principal')->exists(), 'dépôt');
        $this->assertTrue(ThirdPartner::where('tp_code', 'CLIENT-COMPTOIR')->exists(), 'client comptoir');
        $this->assertTrue(PriceList::where('name', 'Détail')->where('is_default', true)->exists(), 'liste de prix');
        // La formule d'essai ouvre la caisse : elle a besoin de son terminal.
        $this->assertTrue(PosTerminal::where('code', 'POS_1')->exists(), 'terminal');
    }
}

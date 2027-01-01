<?php

namespace Tests\Feature;

use App\Jobs\ProvisionTenantSsl;
use Tests\TestCase;

/**
 * Avec un certificat joker, un nouveau client en <sous-domaine>.<domaine> n'a rien à faire émettre à l'inscription ;
 * les noms à deux niveaux (boutique) et les domaines hors joker continuent de passer par certbot.
 */
class ProvisionTenantSslTest extends TestCase
{
    public function test_a_single_level_subdomain_is_covered_by_the_wildcard(): void
    {
        config(['tenancy.wildcard_ssl_domain' => 'o3app.ma']);

        $this->assertTrue(ProvisionTenantSsl::coveredByWildcard('recette.o3app.ma'));
        $this->assertTrue(ProvisionTenantSsl::coveredByWildcard('Marlin-Shop.O3app.ma'));
    }

    public function test_shop_names_other_domains_and_the_root_are_not_covered(): void
    {
        config(['tenancy.wildcard_ssl_domain' => 'o3app.ma']);

        $this->assertFalse(ProvisionTenantSsl::coveredByWildcard('shop.jadema.o3app.ma'));   // deux niveaux : hors joker
        $this->assertFalse(ProvisionTenantSsl::coveredByWildcard('o3app.ma'));
        $this->assertFalse(ProvisionTenantSsl::coveredByWildcard('client.com'));
        $this->assertFalse(ProvisionTenantSsl::coveredByWildcard('evil-o3app.ma'));
        $this->assertFalse(ProvisionTenantSsl::coveredByWildcard('x.o3app.ma.evil.com'));
        $this->assertFalse(ProvisionTenantSsl::coveredByWildcard(null));
    }

    public function test_without_a_configured_wildcard_nothing_is_skipped(): void
    {
        config(['tenancy.wildcard_ssl_domain' => '']);

        $this->assertFalse(ProvisionTenantSsl::coveredByWildcard('recette.o3app.ma'));
    }
}

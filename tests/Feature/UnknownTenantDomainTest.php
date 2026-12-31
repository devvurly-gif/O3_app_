<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Tests\Concerns\RefreshTenantDatabase;
use Tests\TestCase;

/**
 * Un sous-domaine qui ne correspond à aucun client répond 404 sans rien écrire
 * au journal. Avant cela, chaque passage d'un robot y laissait une pile
 * d'appels complète.
 */
class UnknownTenantDomainTest extends TestCase
{
    use RefreshTenantDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('app.debug', false);
    }

    public function test_a_page_on_an_unknown_subdomain_is_a_404_and_is_not_logged(): void
    {
        Log::spy();

        $this->get('http://inconnu.o3app.test/.env')
            ->assertNotFound()
            ->assertSee('Adresse inconnue.');

        Log::shouldNotHaveReceived('error');
    }

    public function test_an_api_call_on_an_unknown_subdomain_is_a_404(): void
    {
        Log::spy();

        $this->getJson('http://inconnu.o3app.test/api/products')
            ->assertNotFound()
            ->assertExactJson(['message' => 'Adresse inconnue.']);

        Log::shouldNotHaveReceived('error');
    }
}

<?php

namespace Tests\Feature;

use Tests\TestCase;

/** La page d'accueil affiche les tarifs facturés, sans authentification. */
class PublicPlansTest extends TestCase
{
    public function test_les_tarifs_publics_sont_ceux_de_la_configuration(): void
    {
        $response = $this->getJson('http://localhost/api/central/register/plans')->assertOk();

        foreach ($response->json('plans') as $plan) {
            $config = config("plans.plans.{$plan['key']}");

            $this->assertEquals($config['price_month_cents'] / 100, $plan['price_month']);
            $this->assertEquals($config['price_year_cents'] / 100, $plan['price_year']);
        }

        $this->assertNotEmpty($response->json('plans'));
    }

    public function test_l_identite_de_l_editeur_ne_publie_que_les_champs_renseignes(): void
    {
        config(['billing.issuer' => ['name' => 'Editeur SARL', 'ice' => null]]);

        $this->getJson('http://localhost/api/central/register/publisher')
            ->assertOk()
            ->assertExactJson(['name' => 'Editeur SARL']);
    }
}

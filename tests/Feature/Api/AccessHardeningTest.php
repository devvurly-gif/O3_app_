<?php

namespace Tests\Feature\Api;

use App\Models\Product;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Tests\Concerns\RefreshTenantDatabase;
use Tests\TestCase;

class AccessHardeningTest extends TestCase
{
    use RefreshTenantDatabase;

    public function test_variants_require_the_product_update_right(): void
    {
        $product = Product::factory()->create();
        $payload = ['variants' => [['label' => 'Rouge', 'price' => 1]]];

        $this->actingAs(User::factory()->cashier()->create(), 'sanctum')
            ->postJson("/api/products/{$product->id}/variants/sync", $payload)->assertForbidden();
        $this->actingAs(User::factory()->cashier()->create(), 'sanctum')
            ->deleteJson("/api/products/{$product->id}/variants/1")->assertForbidden();
        $this->actingAs(User::factory()->manager()->create(), 'sanctum')
            ->postJson("/api/products/{$product->id}/variants/sync", $payload)->assertSuccessful();
    }

    public function test_reading_requires_the_view_right(): void
    {
        $bare = Role::create(['name' => 'sans_droit', 'display_name' => 'Sans droit', 'is_system' => false]);
        $user = User::factory()->create(['role_id' => $bare->id]);

        foreach (['treasury/summary', 'treasury/journal', 'cash-accounts', 'cash-transactions', 'third-partners', 'warehouses', 'warehouse-stocks', 'stock-mouvements'] as $uri) {
            $this->actingAs($user, 'sanctum')->getJson("/api/{$uri}")->assertForbidden();
            $this->actingAs(User::factory()->admin()->create(), 'sanctum')->getJson("/api/{$uri}")->assertOk();
        }
    }

    public function test_messaging_credentials_stay_with_the_administrator(): void
    {
        Setting::updateOrCreate(['st_domain' => 'email', 'st_key' => 'mail_password'], ['st_value' => 'smtp-secret']);
        Setting::updateOrCreate(['st_domain' => 'whatsapp', 'st_key' => 'twilio_auth_token'], ['st_value' => 'twilio-secret']);

        foreach ([User::factory()->cashier()->create(), User::factory()->manager()->create()] as $user) {
            $body = $this->actingAs($user, 'sanctum')->getJson('/api/settings')->assertOk()->getContent();
            $this->assertStringNotContainsString('secret', $body);
        }

        $this->actingAs(User::factory()->admin()->create(), 'sanctum')->getJson('/api/settings')
            ->assertOk()->assertJsonPath('email.mail_password', 'smtp-secret');
    }

    public function test_a_disabled_account_loses_access_at_once(): void
    {
        $user = User::factory()->cashier()->create();
        $token = $user->createToken('api')->plainTextToken;
        $this->withToken($token)->getJson('/api/auth/me')->assertOk();

        $this->app['auth']->forgetGuards();
        $user->forceFill(['is_active' => false])->save();
        $this->withToken($token)->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_an_administrator_change_closes_the_session(): void
    {
        $admin = User::factory()->admin()->create();

        foreach ([['password' => 'nouveau-mot-de-passe'], ['is_active' => false], ['role_id' => Role::where('name', 'manager')->value('id') ?? User::factory()->manager()->create()->role_id]] as $change) {
            $user = User::factory()->cashier()->create();
            $user->createToken('api');

            $this->actingAs($admin, 'sanctum')->putJson("/api/users/{$user->id}", $change)->assertOk();
            $this->assertSame(0, $user->tokens()->count(), json_encode($change));
        }
    }

    public function test_billing_is_reserved_to_the_administrator(): void
    {
        $this->actingAs(User::factory()->manager()->create(), 'sanctum')
            ->getJson('/api/subscription/invoices')->assertForbidden();
    }
}

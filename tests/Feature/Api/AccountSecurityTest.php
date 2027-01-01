<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Concerns\RefreshTenantDatabase;
use Tests\TestCase;

class AccountSecurityTest extends TestCase
{
    use RefreshTenantDatabase;

    private const PASSWORD = 'mot-de-passe-long-1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->freezeTime();
    }

    private function admin(): User
    {
        return User::factory()->admin()->create(['password' => self::PASSWORD]);
    }

    private function code(User $user, int $offset = 0): string
    {
        $totp = app(TwoFactorService::class);

        return $totp->codeAt($user->fresh()->two_factor_secret, $totp->currentStep() + $offset);
    }

    /** @return array<int, string> codes de secours */
    private function enable(User $user): array
    {
        $this->actingAs($user, 'sanctum')
            ->postJson('/api/auth/two-factor', ['current_password' => self::PASSWORD])->assertOk();

        $codes = $this->actingAs($user->fresh(), 'sanctum')
            ->postJson('/api/auth/two-factor/confirm', ['code' => $this->code($user, -1)])
            ->assertOk()->json('recovery_codes');

        $this->app['auth']->forgetGuards();

        return $codes;
    }

    private function login(User $user, ?string $code = null): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/auth/login', array_filter(['email' => $user->email, 'password' => self::PASSWORD, 'code' => $code]));
    }

    public function test_the_code_matches_the_rfc_6238_reference_value(): void
    {
        $this->assertSame('287082', app(TwoFactorService::class)->codeAt('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 1));
    }

    public function test_once_enabled_the_password_alone_gives_no_token(): void
    {
        $user = $this->admin();
        $this->enable($user);

        $this->login($user)->assertOk()->assertExactJson(['two_factor_required' => true]);
        $this->login($user, '000000')->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->assertSame(0, $user->tokens()->count());

        $this->login($user, $this->code($user))->assertOk()->assertJsonStructure(['token']);
        // Le même code ne sert pas deux fois.
        $this->login($user, $this->code($user))->assertUnprocessable();
    }

    public function test_a_recovery_code_works_only_once(): void
    {
        $user = $this->admin();
        $codes = $this->enable($user);

        $this->login($user, $codes[0])->assertOk()->assertJsonStructure(['token']);
        $this->login($user, $codes[0])->assertUnprocessable();
    }

    public function test_guessing_codes_is_locked_per_account(): void
    {
        $user = $this->admin();
        $this->enable($user);
        RateLimiter::clear('two-factor:' . (tenant('id') ?? '') . ':' . $user->id);

        foreach (range(1, 5) as $i) {
            $this->login($user, '000000')->assertUnprocessable();
        }

        $this->login($user, $this->code($user))->assertUnprocessable();
    }

    public function test_the_secrets_never_leave_the_server(): void
    {
        $user = $this->admin();
        $this->enable($user);

        $json = $this->actingAs($this->admin(), 'sanctum')->getJson('/api/users')->assertOk()->getContent();
        $this->assertStringNotContainsString('two_factor_secret', $json);
        $this->assertStringNotContainsString('recovery', $json);
        $this->assertStringContainsString('"two_factor_enabled":true', $json);
    }

    public function test_an_administrator_can_remove_it_from_a_lost_phone(): void
    {
        $user = $this->admin();
        $this->enable($user);

        $this->actingAs($this->admin(), 'sanctum')->deleteJson("/api/users/{$user->id}/two-factor")->assertNoContent();
        $this->app['auth']->forgetGuards();

        $this->login($user)->assertOk()->assertJsonStructure(['token']);
    }

    public function test_new_passwords_need_twelve_characters(): void
    {
        $user = $this->admin();

        $this->actingAs($user, 'sanctum')->putJson('/api/auth/profile/password', [
            'current_password' => self::PASSWORD, 'password' => 'onze-lettre', 'password_confirmation' => 'onze-lettre',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->actingAs($user, 'sanctum')->putJson("/api/users/{$user->id}", ['password' => 'court123'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_the_last_active_administrator_cannot_be_removed(): void
    {
        User::query()->whereHas('role', fn ($q) => $q->where('name', 'admin'))->update(['is_active' => false]);
        $only = $this->admin();
        $cashierRole = User::factory()->cashier()->create()->role_id;

        foreach ([['is_active' => false], ['role_id' => $cashierRole]] as $change) {
            $this->actingAs($only, 'sanctum')->putJson("/api/users/{$only->id}", $change)->assertUnprocessable();
        }
        $this->assertTrue($only->fresh()->isAdmin());
        $this->assertTrue($only->fresh()->is_active);

        $this->admin();
        $this->actingAs($only, 'sanctum')->putJson("/api/users/{$only->id}", ['role_id' => $cashierRole])->assertOk();
    }

    public function test_resuming_after_a_pause_needs_the_right_password(): void
    {
        $user = $this->admin();

        $this->actingAs($user, 'sanctum')->postJson('/api/auth/verify-password', ['password' => 'faux'])->assertUnprocessable();
        $this->actingAs($user, 'sanctum')->postJson('/api/auth/verify-password', ['password' => self::PASSWORD])->assertOk();
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_the_till_lists_only_invoices_still_owed(): void
    {
        $make = function (string $type, string $status, float $due): int {
            $doc = \App\Models\DocumentHeader::factory()->create(['document_type' => $type, 'status' => $status]);
            \App\Models\DocumentFooter::factory()->create(['document_header_id' => $doc->id, 'total_ttc' => 100, 'amount_due' => $due]);

            return $doc->id;
        };
        $owed = $make('InvoiceSale', 'partial', 40);
        $make('InvoiceSale', 'paid', 0);
        $make('DeliveryNote', 'confirmed', 100);

        $ids = $this->actingAs(User::factory()->cashier()->create(), 'sanctum')
            ->getJson('/api/documents?to_collect=1&per_page=100')->assertOk()->json('data.*.id');

        $this->assertSame([$owed], $ids);
    }

    public function test_only_an_administrator_opens_invoice_collection_on_a_terminal(): void
    {
        // Le module caisse n'est pas un abonnement en test.
        $this->withoutMiddleware(\App\Http\Middleware\CheckTenantFeature::class);
        $terminal = \App\Models\PosTerminal::create([
            'name' => 'Caisse 1', 'code' => 'C1', 'warehouse_id' => \App\Models\Warehouse::factory()->create()->id,
        ]);
        $url = "/api/pos/terminals/{$terminal->id}";
        $this->assertFalse($terminal->fresh()->collect_invoices);

        $this->actingAs(User::factory()->manager()->create(), 'sanctum')->putJson($url, ['collect_invoices' => true])->assertOk();
        $this->assertFalse($terminal->fresh()->collect_invoices);

        $this->actingAs($this->admin(), 'sanctum')->putJson($url, ['collect_invoices' => true])->assertOk();
        $this->assertTrue($terminal->fresh()->collect_invoices);
    }

    public function test_a_cashier_cannot_create_an_invoice(): void
    {
        $till = User::factory()->cashier()->create();
        $note = \App\Models\DocumentHeader::factory()->create(['document_type' => 'DeliveryNote', 'status' => 'confirmed']);

        $this->actingAs($till, 'sanctum')->postJson('/api/documents', ['document_type' => 'InvoiceSale'])->assertForbidden();
        $this->actingAs($till, 'sanctum')->postJson('/api/ventes/documents/regrouper-bls', ['ids' => [$note->id]])->assertForbidden();
    }

    public function test_a_system_role_keeps_its_name(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin, 'sanctum')->putJson("/api/roles/{$admin->role_id}", ['name' => 'chef']);

        $this->assertSame('admin', $admin->role->fresh()->name);
    }
}

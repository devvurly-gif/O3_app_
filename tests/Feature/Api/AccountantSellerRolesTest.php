<?php

namespace Tests\Feature\Api;

use App\Models\Permission;
use App\Models\Role;
use App\Models\ThirdPartner;
use App\Models\User;
use Tests\Concerns\RefreshTenantDatabase;
use Tests\TestCase;

class AccountantSellerRolesTest extends TestCase
{
    use RefreshTenantDatabase;

    private function as(string $role): static
    {
        return $this->actingAs(User::factory()->{$role}()->create(), 'sanctum');
    }

    public function test_the_cashier_sees_neither_treasury_nor_suppliers(): void
    {
        $supplier = ThirdPartner::factory()->create(['tp_Role' => 'supplier', 'tp_title' => 'Grossiste']);
        ThirdPartner::factory()->customer()->create();

        $this->as('cashier')->getJson('/api/treasury/summary')->assertForbidden();
        $this->as('cashier')->postJson('/api/cash-transactions', [])->assertForbidden();

        foreach (['', '?role=supplier'] as $query) {
            $titles = collect($this->as('cashier')->getJson("/api/third-partners{$query}")->assertOk()->json('data'));
            $this->assertNotContains('Grossiste', $titles->pluck('tp_title'), $query);
        }
        $this->as('cashier')->getJson("/api/third-partners/{$supplier->id}")->assertForbidden();
        $this->as('cashier')->postJson("/api/third-partners/{$supplier->id}/bulk-payment", [])->assertForbidden();
        $this->as('cashier')->postJson('/api/third-partners', ['tp_title' => 'X', 'tp_Role' => 'supplier'])->assertForbidden();
        $this->as('cashier')->postJson('/api/third-partners', ['tp_title' => 'Y', 'tp_Role' => 'customer'])->assertCreated();

        $this->as('manager')->getJson("/api/third-partners/{$supplier->id}")->assertOk();
    }

    public function test_the_warehouse_keeper_sees_no_treasury_once_migrated(): void
    {
        $this->as('warehouse')->getJson('/api/treasury/summary')->assertForbidden();

        // Situation d'avant, puis migration.
        $keeper = User::factory()->warehouse()->create();
        $keeper->role->permissions()->syncWithoutDetaching(
            Permission::firstOrCreate(['name' => 'treasury.view'], ['module' => 'treasury', 'action' => 'view', 'display_name' => 'x'])->id,
        );

        (require database_path('migrations/tenant/2027_01_01_000002_remove_treasury_from_warehouse.php'))->up();

        $this->assertNotContains('treasury.view', $keeper->role->permissions()->pluck('name')->all());
    }

    public function test_the_accountant_reads_and_settles_without_managing(): void
    {
        $this->as('accountant')->getJson('/api/treasury/summary')->assertOk();
        $this->as('accountant')->getJson('/api/reports/sales')->assertOk();
        $this->as('accountant')->getJson('/api/third-partners?role=supplier')->assertOk();
        $this->as('accountant')->postJson('/api/documents', ['document_type' => 'InvoiceSale'])->assertForbidden();
        $this->as('accountant')->postJson('/api/products', [])->assertForbidden();
        $this->as('accountant')->getJson('/api/users')->assertForbidden();
    }

    public function test_the_seller_sells_but_neither_collects_nor_sees_purchases(): void
    {
        $this->as('seller')->postJson('/api/documents', ['document_type' => 'QuoteSale'])->assertUnprocessable();
        $this->as('seller')->postJson('/api/documents', ['document_type' => 'InvoicePurchase'])->assertForbidden();
        $this->as('seller')->getJson('/api/payments')->assertForbidden();
        $this->as('seller')->getJson('/api/treasury/summary')->assertForbidden();
        $this->as('seller')->getJson('/api/document-incrementors')->assertOk();

        $cards = collect($this->as('seller')->getJson('/api/dashboard')->assertOk()->json('cards'))->pluck('key');
        foreach (['payments_month', 'outstanding', 'purchases_month', 'suppliers', 'margin_month'] as $hidden) {
            $this->assertNotContains($hidden, $cards);
        }
    }

    public function test_the_migration_restricts_the_cashier_and_keeps_the_others(): void
    {
        $migration = require database_path('migrations/tenant/2026_12_31_000004_add_accountant_seller_restrict_cashier.php');
        $cashier = User::factory()->cashier()->create()->role;
        $manager = User::factory()->manager()->create()->role;
        $custom = Role::create(['name' => 'sur_mesure', 'display_name' => 'Sur mesure', 'is_system' => false]);
        // Un rôle « seller » déjà présent chez le client.
        $seller = Role::updateOrCreate(['name' => 'seller'], ['display_name' => 'Mon vendeur', 'is_system' => false]);
        $seller->permissions()->detach();

        // Situation d'avant : trésorerie à la caisse, pas de droit « fournisseurs ».
        $view = Permission::where('name', 'third_partners.view')->firstOrFail();
        $cashier->permissions()->syncWithoutDetaching(
            Permission::firstOrCreate(['name' => 'treasury.view'], ['module' => 'treasury', 'action' => 'view', 'display_name' => 'x'])->id,
        );
        $custom->permissions()->sync([$view->id]);
        $manager->permissions()->detach(Permission::where('name', 'third_partners.view_suppliers')->value('id'));

        $migration->up();

        $names = fn (Role $role) => $role->permissions()->pluck('name')->all();
        $this->assertNotContains('treasury.view', $names($cashier));
        $this->assertNotContains('third_partners.view_suppliers', $names($cashier));
        $this->assertContains('third_partners.view_suppliers', $names($manager));
        $this->assertContains('third_partners.view_suppliers', $names($custom));
        $this->assertSame([], $names($seller));
        $this->assertContains('treasury.view', $names(Role::where('name', 'accountant')->firstOrFail()));
    }
}

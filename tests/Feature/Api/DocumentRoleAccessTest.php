<?php

namespace Tests\Feature\Api;

use App\Models\DocumentHeader;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Droits par type de document : la caissière gère les tickets, encaisse factures et BL.
 */
class DocumentRoleAccessTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsRole(string $role): User
    {
        $user = User::factory()->{$role}()->create();
        Sanctum::actingAs($user, ['*']);

        return $user;
    }

    private function document(string $type): DocumentHeader
    {
        return DocumentHeader::factory()->create(['document_type' => $type, 'status' => 'draft']);
    }

    public function test_cashier_cannot_create_a_purchase_document(): void
    {
        $this->actingAsRole('cashier');

        foreach (['PurchaseOrder', 'ReceiptNotePurchase', 'InvoicePurchase', 'CreditNotePurchase'] as $type) {
            $this->postJson('/api/documents', ['document_type' => $type])->assertForbidden();
        }
    }

    public function test_cashier_writes_tickets_and_only_reads_what_it_collects(): void
    {
        $ticket = $this->document('TicketSale');
        $invoice = $this->document('InvoiceSale');
        $quote = $this->document('QuoteSale');
        $this->actingAsRole('cashier');

        foreach (['QuoteSale', 'CustomerOrder', 'DeliveryNote', 'InvoiceSale', 'CreditNoteSale'] as $type) {
            $this->postJson('/api/documents', ['document_type' => $type])->assertForbidden();
        }
        // 422 : le droit passe, seule la saisie incomplète est refusée.
        $this->postJson('/api/documents', ['document_type' => 'TicketSale'])->assertUnprocessable();

        $this->getJson("/api/documents/{$ticket->id}")->assertOk();
        $this->deleteJson("/api/documents/{$ticket->id}")->assertForbidden();
        // Facture : consultée pour encaisser, jamais modifiée.
        $this->getJson("/api/documents/{$invoice->id}")->assertOk();
        $this->patchJson("/api/documents/{$invoice->id}", ['notes' => 'x'])->assertForbidden();
        $this->getJson("/api/documents/{$quote->id}")->assertForbidden();

        $ids = collect($this->getJson('/api/documents')->assertOk()->json('data'))->pluck('id');
        $this->assertEqualsCanonicalizing([$ticket->id, $invoice->id], $ids->all());
    }

    public function test_a_right_granted_for_one_type_opens_only_that_type_and_action(): void
    {
        $note = $this->document('DeliveryNote');
        $user = $this->actingAsRole('cashier');
        $user->role->permissions()->attach(
            Permission::whereIn('name', ['doc_DeliveryNote.create'])->pluck('id')
        );
        Sanctum::actingAs($user->fresh(), ['*']);

        $this->postJson('/api/documents', ['document_type' => 'DeliveryNote'])->assertUnprocessable();
        $this->postJson('/api/documents', ['document_type' => 'InvoiceSale'])->assertForbidden();
        // Créer n'est pas confirmer, et un BL ne donne pas le droit de le facturer.
        $this->putJson("/api/ventes/documents/{$note->id}/confirmer-bl")->assertForbidden();
        $this->putJson("/api/ventes/documents/{$note->id}/confirmer")->assertForbidden();
    }

    public function test_cashier_cannot_read_edit_or_pay_a_purchase_invoice(): void
    {
        $purchase = $this->document('InvoicePurchase');
        $sale = $this->document('TicketSale');
        $this->actingAsRole('cashier');

        $this->getJson("/api/documents/{$purchase->id}")->assertForbidden();
        $this->patchJson("/api/documents/{$purchase->id}", ['notes' => 'x'])->assertForbidden();
        $this->deleteJson("/api/documents/{$purchase->id}")->assertForbidden();
        $this->putJson("/api/achats/documents/{$purchase->id}/confirmer-facture-achat")->assertForbidden();
        $this->postJson('/api/payments', ['document_header_id' => $purchase->id])->assertForbidden();
        $this->postJson('/api/achats/ocr/confirm', [])->assertForbidden();
        $this->postJson('/api/achats/import', [])->assertForbidden();

        $ids = collect($this->getJson('/api/documents')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($sale->id));
        $this->assertFalse($ids->contains($purchase->id));
    }

    public function test_cashier_does_not_see_purchases_on_a_partner_record(): void
    {
        $purchase = $this->document('InvoicePurchase');
        $this->actingAsRole('cashier');

        $this->getJson("/api/third-partners/{$purchase->thirdPartner_id}")
            ->assertOk()
            ->assertJsonCount(0, 'document_headers');
    }

    public function test_cashier_collects_but_cannot_delete_a_payment(): void
    {
        $role = User::factory()->cashier()->create()->role;
        $names = fn () => $role->fresh()->permissions()->pluck('name')->all();

        $this->assertContains('payments.create', $names());
        $this->assertNotContains('payments.delete', $names());

        // Un tenant déjà installé : la migration retire le droit.
        $role->permissions()->syncWithoutDetaching(Permission::where('name', 'payments.delete')->pluck('id'));
        (require database_path('migrations/tenant/2026_12_31_000001_revoke_cashier_payment_delete.php'))->up();

        $this->assertNotContains('payments.delete', $names());
        $this->assertContains('payments.create', $names());
    }

    public function test_cashier_cannot_write_stock_documents(): void
    {
        $this->actingAsRole('cashier');

        $this->postJson('/api/documents', ['document_type' => 'StockEntry'])->assertForbidden();
    }

    public function test_warehouse_writes_stock_documents_but_not_invoices(): void
    {
        $this->actingAsRole('warehouse');

        $this->postJson('/api/documents', ['document_type' => 'StockEntry'])->assertUnprocessable();
        $this->postJson('/api/documents', ['document_type' => 'InvoicePurchase'])->assertForbidden();
        $this->postJson('/api/documents', ['document_type' => 'InvoiceSale'])->assertForbidden();
    }

    public function test_manager_can_create_purchase_documents(): void
    {
        $this->actingAsRole('manager');

        $this->postJson('/api/documents', ['document_type' => 'InvoicePurchase'])->assertUnprocessable();
    }

    public function test_migration_replaces_global_document_rights(): void
    {
        $roles = [
            'cashier' => User::factory()->cashier()->create()->role,
            'manager' => User::factory()->manager()->create()->role,
            'agent'   => Role::create(['name' => 'ai_agent_achat', 'display_name' => 'Agent achats', 'is_system' => false]),
        ];
        $migration = require database_path('migrations/tenant/2026_12_30_000001_split_document_permissions_by_type.php');
        $migration->down();

        // Situation avant : des droits globaux « documents.* ».
        foreach (['view', 'create', 'delete'] as $action) {
            $permission = Permission::firstOrCreate(
                ['name' => "documents.{$action}"],
                ['module' => 'documents', 'action' => $action, 'display_name' => $action],
            );
            foreach ($roles as $role) {
                $role->permissions()->syncWithoutDetaching([$permission->id]);
            }
        }

        $migration->up();

        $names = fn (string $role) => $roles[$role]->permissions()->pluck('name')->all();
        $this->assertContains('doc_TicketSale.create', $names('cashier'));
        $this->assertNotContains('doc_TicketSale.delete', $names('cashier'));
        $this->assertContains('doc_InvoiceSale.view', $names('cashier'));
        $this->assertNotContains('doc_InvoiceSale.create', $names('cashier'));
        $this->assertContains('doc_InvoicePurchase.delete', $names('manager'));
        $this->assertNotContains('documents.view', $names('manager'));
        $this->assertContains('doc_InvoicePurchase.create', $names('agent'));
        $this->assertNotContains('doc_InvoiceSale.view', $names('agent'));
    }
}

<?php

use App\Models\DocumentHeader;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Remplace les droits globaux `documents.*` par un droit par type de document
 * et par action (`doc_InvoicePurchase.create`, etc.).
 *
 * Reprise des rôles existants :
 *  - caissier : tickets de caisse (voir, créer, modifier) ; factures et BL
 *    clients en lecture, pour les encaisser ;
 *  - autres rôles : leurs actions `documents.*` sur les ventes, et sur les achats
 *    s'ils voient déjà le prix d'achat (`products.view_cost`) ;
 *  - `ai_agent_achat` (compte de l'agent de saisie des achats) : achats
 *    seulement, même sans le prix d'achat ;
 *  - documents de stock : selon leurs droits `stock.*`.
 */
return new class extends Migration
{
    public function up(): void
    {
        $ids = [];
        foreach (DocumentHeader::permissionCatalogue() as $name => $row) {
            $ids[$name] = DB::table('permissions')->where('name', $name)->value('id')
                ?? DB::table('permissions')->insertGetId(['name' => $name] + $row + ['created_at' => now(), 'updated_at' => now()]);
        }

        foreach (DB::table('roles')->get(['id', 'name']) as $role) {
            $had = DB::table('role_permission')
                ->join('permissions', 'permissions.id', '=', 'role_permission.permission_id')
                ->where('role_permission.role_id', $role->id)
                ->pluck('permissions.name')
                ->all();

            foreach ($this->grantsFor($role->name, array_flip($had)) as $name) {
                DB::table('role_permission')->insertOrIgnore([
                    'role_id' => $role->id, 'permission_id' => $ids[$name],
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        $old = DB::table('permissions')->where('module', 'documents')->pluck('id');
        DB::table('role_permission')->whereIn('permission_id', $old)->delete();
        DB::table('permissions')->whereIn('id', $old)->delete();
    }

    /** @return string[] */
    private function grantsFor(string $role, array $had): array
    {
        if ($role === 'admin') {
            return array_keys(DocumentHeader::permissionCatalogue());
        }

        if ($role === 'cashier') {
            $grants = isset($had['documents.view'])
                ? ['doc_TicketSale.view', 'doc_InvoiceSale.view', 'doc_DeliveryNote.view']
                : [];

            return isset($had['documents.create'])
                ? [...$grants, 'doc_TicketSale.create', 'doc_TicketSale.update']
                : $grants;
        }

        $purchaseAgent = $role === 'ai_agent_achat';

        $grants = [];
        foreach (DocumentHeader::DOMAIN_TYPES as $domain => $types) {
            foreach ($types as $type) {
                foreach (array_keys(DocumentHeader::ACTION_LABELS) as $action) {
                    $allowed = match ($domain) {
                        'sales'     => ! $purchaseAgent && isset($had["documents.{$action}"]),
                        'purchases' => isset($had["documents.{$action}"]) && ($purchaseAgent || isset($had['products.view_cost'])),
                        'stock'     => isset($had[$action === 'view' ? 'stock.view' : match ($type) {
                            'StockTransfer'       => 'stock.transfer',
                            'StockAdjustmentNote' => 'stock.adjust',
                            default               => 'stock.manage',
                        }]),
                    };

                    if ($allowed) {
                        $grants[] = "doc_{$type}.{$action}";
                    }
                }
            }
        }

        return $grants;
    }

    public function down(): void
    {
        $ids = DB::table('permissions')->where('module', 'like', 'doc\_%')->pluck('id');
        DB::table('role_permission')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
};

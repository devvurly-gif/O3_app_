<?php

namespace Database\Seeders;

use App\Models\DocumentHeader;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    /**
     * Catalogue of every permission the app knows about, as module => actions.
     *
     * Exposed statically so `tenants:sync-permissions` can create missing rows
     * on existing tenants without re-running run(), whose role sync() calls
     * would wipe any custom grant an admin made in the Roles screen.
     *
     * @return array<string, string[]>
     */
    public static function modules(): array
    {
        // Un module par type de document (doc_InvoiceSale, doc_InvoicePurchase…).
        $documents = [];
        foreach (array_keys(DocumentHeader::TYPE_LABELS) as $type) {
            $documents["doc_{$type}"] = array_keys(DocumentHeader::ACTION_LABELS);
        }

        return $documents + [
            'users'          => ['view', 'create', 'update', 'delete'],
            'roles'          => ['view', 'create', 'update', 'delete'],
            // view_cost gates the cost-bearing fields (prix d'achat, coût) in
            // the API payload and the product list columns — not the page itself.
            'products'       => ['view', 'create', 'update', 'delete', 'view_cost'],
            'categories'     => ['view', 'create', 'update', 'delete'],
            'brands'         => ['view', 'create', 'update', 'delete'],
            // view_suppliers ouvre la partie fournisseurs du fichier des tiers ;
            // « view » seul ne montre que les clients.
            'third_partners' => ['view', 'create', 'update', 'delete', 'view_suppliers'],
            'payments'       => ['view', 'create', 'delete'],
            'stock'          => ['view', 'manage', 'transfer', 'adjust'],
            'warehouses'     => ['view', 'create', 'update', 'delete'],
            // treasury.manage couvre le paramétrage (comptes, postes, récurrences),
            // là où create/update ne couvrent que la saisie d'écritures.
            'treasury'       => ['view', 'create', 'update', 'delete', 'manage'],
            'settings'       => ['view', 'manage'],
            'pos'            => ['access', 'manage_terminals', 'open_session', 'close_session', 'void_ticket', 'override_price', 'supervise'],
            // Volontairement sans « view » : les rôles caissier et magasinier
            // reçoivent tous les droits *.view.
            'reports'        => ['access'],
            'exports'        => ['access'],
            'imports'        => ['access'],
            'pricing'        => ['manage'],
            'marketing'      => ['manage'],
            'reminders'      => ['manage'],
        ];
    }

    /** @return array<string, string> action => label */
    public static function actionLabels(): array
    {
        return [
            'view' => 'Voir', 'create' => 'Créer', 'update' => 'Modifier',
            'delete' => 'Supprimer', 'confirm' => 'Confirmer', 'cancel' => 'Annuler',
            'manage' => 'Gérer', 'transfer' => 'Transférer', 'adjust' => 'Ajuster',
            'access' => 'Accéder', 'manage_terminals' => 'Gérer terminaux',
            'open_session' => 'Ouvrir session', 'close_session' => 'Fermer session',
            'void_ticket' => 'Annuler ticket',
            'view_cost' => "Voir prix d'achat / coût",
            'supervise' => 'Superviser les caisses',
            'view_suppliers' => 'Voir les fournisseurs',
        ];
    }

    /** @return array<string, string> module => label */
    public static function moduleLabels(): array
    {
        $documents = [];
        foreach (DocumentHeader::TYPE_LABELS as $type => $label) {
            $documents["doc_{$type}"] = $label;
        }

        return $documents + [
            'users' => 'Utilisateurs', 'roles' => 'Rôles', 'products' => 'Produits',
            'categories' => 'Catégories', 'brands' => 'Marques', 'third_partners' => 'Tiers',
            'payments' => 'Paiements', 'stock' => 'Stock',
            'warehouses' => 'Entrepôts', 'settings' => 'Paramètres', 'pos' => 'Point de Vente',
            'treasury' => 'Trésorerie',
            'reports' => 'Rapports', 'exports' => 'Exports', 'imports' => 'Imports',
            'pricing' => 'Tarifs', 'marketing' => 'Promotions et bannières', 'reminders' => 'Relances de paiement',
        ];
    }

    /**
     * Human label for a permission name, e.g. "Produits — Voir prix d'achat / cout".
     */
    public static function displayNameFor(string $module, string $action): string
    {
        return (static::moduleLabels()[$module] ?? ucfirst($module))
            . ' — ' . (static::actionLabels()[$action] ?? ucfirst($action));
    }

    /**
     * Every permission name in the catalogue, e.g. "warehouses.create".
     *
     * @return string[]
     */
    public static function permissionNames(): array
    {
        $names = [];

        foreach (static::modules() as $module => $actions) {
            foreach ($actions as $action) {
                $names[] = "{$module}.{$action}";
            }
        }

        return $names;
    }

    /** @return array<string, array{display_name: string, description: string}> */
    public static function systemRoles(): array
    {
        return [
            'admin'     => ['display_name' => 'Administrateur', 'description' => 'Accès complet'],
            'manager'   => ['display_name' => 'Gestionnaire',   'description' => 'Gestion catalogue, documents, stock'],
            'cashier'   => ['display_name' => 'Caissier',       'description' => 'Gestion documents et paiements'],
            'warehouse' => ['display_name' => 'Magasinier',     'description' => 'Gestion stock et entrepôts'],
            'accountant' => ['display_name' => 'Comptable',     'description' => 'Consultation, règlements et trésorerie'],
            'seller'    => ['display_name' => 'Vendeur',        'description' => 'Devis, commandes et bons de livraison clients'],
        ];
    }

    /**
     * Default grants of a system role, as permission names.
     *
     * Routes are guarded by permission, so this mapping is what actually
     * decides who may act — UserFactory reads it too, otherwise a test role
     * would carry no grant at all and every permission guard would deny it.
     *
     * @return string[]
     */
    public static function permissionNamesFor(string $role): array
    {
        $all = static::permissionNames();

        $keep = match ($role) {
            'admin' => static fn (string $name): bool => true,

            // Manager: everything except users.*, roles.*, settings.manage
            'manager' => static fn (string $name): bool => !str_starts_with($name, 'users.')
                && !str_starts_with($name, 'roles.')
                && $name !== 'settings.manage',

            // Cashier: gère les tickets de caisse, consulte et encaisse factures et BL ; *.view + payments.create (pas de suppression) + third_partners.create
            'cashier' => static function (string $name): bool {
                if (str_starts_with($name, 'doc_')) {
                    // Factures et BL : en lecture seulement, pour pouvoir les encaisser.
                    return in_array($name, ['doc_TicketSale.view', 'doc_TicketSale.create', 'doc_TicketSale.update', 'doc_InvoiceSale.view', 'doc_DeliveryNote.view']);
                }
                // Ni trésorerie ni fournisseurs à la caisse.
                if ($name === 'treasury.view') return false;
                if (str_ends_with($name, '.view')) return true;
                if ($name === 'payments.create') return true;
                // Créer un client à la caisse, sans modifier les fiches existantes.
                if ($name === 'third_partners.create') return true;
                if (in_array($name, ['pos.access', 'pos.open_session', 'pos.close_session'])) return true;
                return false;
            },

            // Warehouse: *.view + stock.* + warehouses.*
            'warehouse' => static function (string $name): bool {
                // L'argent ne concerne pas le dépôt.
                if ($name === 'treasury.view') return false;
                if (str_ends_with($name, '.view')) return true;
                if (str_starts_with($name, 'stock.')) return true;
                if (str_starts_with($name, 'warehouses.')) return true;
                // Documents de stock ; ventes et achats restent en lecture (*.view).
                if (str_starts_with($name, 'doc_Stock')) return true;
                // Stock/purchase document forms prefill unit_price from
                // p_purchasePrice, so this role needs the cost fields.
                if ($name === 'products.view_cost') return true;
                if ($name === 'third_partners.view_suppliers') return true;
                return false;
            },

            // Comptable : consulte tout sauf l'administration, encaisse, paie et saisit la trésorerie.
            'accountant' => static function (string $name): bool {
                if (in_array($name, ['users.view', 'roles.view', 'settings.view'])) return false;
                if (str_ends_with($name, '.view')) return true;

                return in_array($name, [
                    'third_partners.view_suppliers', 'products.view_cost', 'payments.create',
                    'treasury.create', 'treasury.update', 'reports.access', 'exports.access',
                ]);
            },

            // Vendeur : la vente jusqu'à la livraison, sans encaisser ni voir les coûts.
            'seller' => static fn (string $name): bool => in_array($name, [
                'doc_QuoteSale.view', 'doc_QuoteSale.create', 'doc_QuoteSale.update',
                'doc_CustomerOrder.view', 'doc_CustomerOrder.create', 'doc_CustomerOrder.update',
                'doc_DeliveryNote.view', 'doc_DeliveryNote.create', 'doc_InvoiceSale.view',
                'third_partners.view', 'third_partners.create', 'third_partners.update',
                'products.view', 'categories.view', 'brands.view', 'stock.view', 'warehouses.view',
            ]),

            default => static fn (string $name): bool => false,
        };

        return array_values(array_filter($all, $keep));
    }

    public function run(): void
    {
        // ── Seed all permissions ─────────────────────────────────────
        foreach (static::modules() as $module => $actions) {
            foreach ($actions as $action) {
                Permission::firstOrCreate(
                    ['name' => "{$module}.{$action}"],
                    [
                        'module'       => $module,
                        'action'       => $action,
                        'display_name' => static::displayNameFor($module, $action),
                    ]
                );
            }
        }

        // ── Seed default role-permission mappings ────────────────────
        $permissionIds = Permission::all()->pluck('id', 'name');

        foreach (static::systemRoles() as $name => $attributes) {
            $role = Role::firstOrCreate(['name' => $name], $attributes + ['is_system' => true]);

            $role->permissions()->sync(
                $permissionIds->only(static::permissionNamesFor($name))->values()->all()
            );
        }
    }
}

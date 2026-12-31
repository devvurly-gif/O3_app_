<?php

use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Les routes gardées par nom de rôle passent à des droits. Le gestionnaire
 * reçoit les nouveaux droits correspondant à ce qu'il pouvait déjà faire ; le
 * caissier perd `third_partners.update`, coché mais jamais effectif.
 */
return new class extends Migration
{
    private const NEW = [
        'reports.access', 'exports.access', 'imports.access', 'pricing.manage',
        'marketing.manage', 'reminders.manage', 'pos.supervise',
    ];

    public function up(): void
    {
        // Base neuve : les rôles existent mais n'ont encore aucun droit, et c'est
        // le seeder qui les leur donnera tous.
        if (! Role::has('permissions')->exists()) {
            return;
        }

        $ids = [];
        foreach (self::NEW as $name) {
            [$module, $action] = explode('.', $name);
            $ids[] = Permission::firstOrCreate(['name' => $name], [
                'module'       => $module,
                'action'       => $action,
                'display_name' => RolePermissionSeeder::displayNameFor($module, $action),
            ])->id;
        }

        foreach (['admin', 'manager'] as $role) {
            Role::has('permissions')->where('name', $role)->first()?->permissions()->syncWithoutDetaching($ids);
        }

        $update = Permission::where('name', 'third_partners.update')->first();
        if ($update) {
            Role::where('name', 'cashier')->first()?->permissions()->detach($update->id);
        }
    }

    public function down(): void
    {
        Permission::whereIn('name', self::NEW)->get()->each(function (Permission $permission) {
            $permission->roles()->detach();
            $permission->delete();
        });
    }
};

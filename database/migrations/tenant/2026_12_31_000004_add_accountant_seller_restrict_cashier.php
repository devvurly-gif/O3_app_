<?php

use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Rôles Comptable et Vendeur ; le caissier perd la trésorerie et les
 * fournisseurs. Les autres rôles gardent ce qu'ils voyaient.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Base neuve : le seeder créera rôles et droits.
        if (! Role::has('permissions')->exists()) {
            return;
        }

        $suppliers = $this->permission('third_partners.view_suppliers');

        Role::where('name', '!=', 'cashier')
            ->whereHas('permissions', fn ($q) => $q->where('name', 'third_partners.view'))
            ->get()
            ->each(fn (Role $role) => $role->permissions()->syncWithoutDetaching([$suppliers->id]));

        Role::where('name', 'cashier')->first()?->permissions()->detach(
            Permission::whereIn('name', ['treasury.view', 'treasury.create', 'treasury.update'])->pluck('id')
        );

        foreach (['accountant', 'seller'] as $name) {
            $role = Role::firstOrCreate(
                ['name' => $name],
                RolePermissionSeeder::systemRoles()[$name] + ['is_system' => true],
            );

            // Un rôle du même nom créé par le client reste tel quel.
            if ($role->wasRecentlyCreated) {
                $role->permissions()->sync(array_map(
                    fn (string $permission) => $this->permission($permission)->id,
                    RolePermissionSeeder::permissionNamesFor($name),
                ));
            }
        }
    }

    public function down(): void
    {
        Role::whereIn('name', ['accountant', 'seller'])->where('is_system', true)->doesntHave('users')->get()
            ->each(function (Role $role) {
                $role->permissions()->detach();
                $role->delete();
            });
    }

    private function permission(string $name): Permission
    {
        [$module, $action] = explode('.', $name, 2);

        return Permission::firstOrCreate(['name' => $name], [
            'module'       => $module,
            'action'       => $action,
            'display_name' => RolePermissionSeeder::displayNameFor($module, $action),
        ]);
    }
};

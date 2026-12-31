<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

/**
 * La caissière encaisse mais ne supprime pas un règlement. Seul le rôle
 * système `cashier` est touché : un rôle personnalisé garde ce qu'on lui a donné.
 */
return new class extends Migration
{
    public function up(): void
    {
        $permission = Permission::where('name', 'payments.delete')->first();

        if ($permission) {
            Role::where('name', 'cashier')->first()?->permissions()->detach($permission->id);
        }
    }

    public function down(): void
    {
        $permission = Permission::where('name', 'payments.delete')->first();

        if ($permission) {
            Role::where('name', 'cashier')->first()?->permissions()->syncWithoutDetaching([$permission->id]);
        }
    }
};

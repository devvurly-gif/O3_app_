<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

/** Le magasinier ne consulte plus la trésorerie. */
return new class extends Migration
{
    public function up(): void
    {
        // Base neuve : le seeder créera rôles et droits.
        if (! Role::has('permissions')->exists()) {
            return;
        }

        Role::where('name', 'warehouse')->first()?->permissions()->detach(
            Permission::where('name', 'like', 'treasury.%')->pluck('id')
        );
    }

    public function down(): void
    {
        $view = Permission::where('name', 'treasury.view')->first();

        if ($view) {
            Role::where('name', 'warehouse')->first()?->permissions()->syncWithoutDetaching([$view->id]);
        }
    }
};

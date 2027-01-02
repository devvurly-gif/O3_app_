<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\PosTerminal;
use App\Models\PriceList;
use App\Models\StructureIncrementor;
use App\Models\ThirdPartner;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;

/**
 * Données sans lesquelles un espace neuf n'est pas utilisable.
 *
 * Partagé par la console centrale (création, réinitialisation) et par
 * l'inscription publique. À exécuter dans la tenancy, après
 * StructureIncrementorSeeder. Rejouable sans doublon.
 */
class TenantDefaultDataSeeder extends Seeder
{
    public function run(bool $posEnabled = false): void
    {
        Category::firstOrCreate(
            ['ctg_title' => 'Non catégorisé'],
            ['ctg_code' => $this->code('Category'), 'ctg_status' => true]
        );

        Brand::firstOrCreate(
            ['br_title' => 'Marque inconnue'],
            ['br_code' => $this->code('Brand'), 'br_status' => true]
        );

        $warehouse = Warehouse::firstOrCreate(
            ['wh_title' => 'Dépôt Principal'],
            ['wh_code' => $this->code('Warehouse'), 'wh_status' => true]
        );

        if ($posEnabled) {
            PosTerminal::firstOrCreate(
                ['code' => 'POS_1'],
                ['name' => 'POS_1', 'warehouse_id' => $warehouse->id, 'is_active' => true]
            );
        }

        // Client de passage, comptant uniquement.
        ThirdPartner::firstOrCreate(
            ['tp_code' => 'CLIENT-COMPTOIR'],
            ['tp_title' => 'Client Comptoir', 'tp_Role' => 'customer', 'tp_status' => true, 'type_compte' => 'normal']
        );

        PriceList::firstOrCreate(
            ['name' => 'Détail'],
            [
                'description' => 'Tarif par défaut – grand public',
                'channel'     => 'all',
                'is_default'  => true,
                'is_active'   => true,
                'priority'    => 0,
            ]
        );
    }

    private function code(string $model): ?string
    {
        $incrementor = StructureIncrementor::where('si_model', $model)->first();

        if (!$incrementor) {
            return null;
        }

        $code = $incrementor->generateCode();
        $incrementor->refresh();

        return $code;
    }
}

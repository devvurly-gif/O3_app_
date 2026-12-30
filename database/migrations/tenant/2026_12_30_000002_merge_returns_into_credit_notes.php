<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Un seul document de reprise : l'avoir. `goods_returned` dit si la marchandise
 * revient (le stock bouge) ou si seul le solde du tiers change. Les retours
 * existants deviennent des avoirs avec marchandise rendue ; leurs références
 * et leurs mouvements de stock sont conservés.
 */
return new class extends Migration
{
    private const MERGE = ['ReturnSale' => 'CreditNoteSale', 'ReturnPurchase' => 'CreditNotePurchase'];

    public function up(): void
    {
        Schema::table('document_headers', function (Blueprint $table) {
            $table->boolean('goods_returned')->default(false)->after('document_type');
        });

        foreach (self::MERGE as $return => $creditNote) {
            DB::table('document_headers')->where('document_type', $return)
                ->update(['document_type' => $creditNote, 'goods_returned' => true]);

            // Le numéroteur reste (d'anciens documents le référencent) mais ne sert plus.
            DB::table('document_incrementors')->where('di_model', $return)->update(['status' => false]);
        }
    }

    public function down(): void
    {
        foreach (self::MERGE as $return => $creditNote) {
            DB::table('document_headers')->where('document_type', $creditNote)->where('goods_returned', true)
                ->update(['document_type' => $return]);
            DB::table('document_incrementors')->where('di_model', $return)->update(['status' => true]);
        }

        Schema::table('document_headers', fn (Blueprint $table) => $table->dropColumn('goods_returned'));
    }
};

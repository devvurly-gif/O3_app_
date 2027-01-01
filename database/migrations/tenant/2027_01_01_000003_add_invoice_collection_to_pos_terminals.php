<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Bouton « Factures à encaisser » : au choix de l'administrateur, caisse par caisse. */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasColumn('pos_terminals', 'collect_invoices')) {
            return;
        }
        Schema::table('pos_terminals', function (Blueprint $table) {
            $table->boolean('collect_invoices')->default(false);
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('pos_terminals', 'collect_invoices')) {
            Schema::table('pos_terminals', function (Blueprint $table) {
                $table->dropColumn('collect_invoices');
            });
        }
    }
};

<?php

use App\Models\DocumentFooter;
use App\Models\DocumentHeader;
use Illuminate\Database\Migrations\Migration;

/**
 * Les avoirs déjà saisis n'avaient pas diminué le reste dû du document qu'ils
 * visent : on le recalcule. Aucun règlement ni statut n'est touché.
 */
return new class extends Migration
{
    public function up(): void
    {
        DocumentHeader::whereIn('document_type', ['CreditNoteSale', 'CreditNotePurchase'])
            ->whereNotNull('parent_id')
            ->get()
            ->each(fn (DocumentHeader $creditNote) => DocumentFooter::applyCreditNote($creditNote));
    }

    public function down(): void
    {
        // Rien à défaire : le reste dû se recalcule depuis les documents.
    }
};

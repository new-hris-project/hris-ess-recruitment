<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * trn_document_administration_item.data: what the candidate keeps with an uploaded document (KTP number, account number, ...),
 * read from the file in Portal 2 and checked by the candidate. Its fields per document are in App\Support\DocumentData.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_document_administration_item', function (Blueprint $table) {
            $table->json('data')->nullable()->after('nama_file')
                ->comment('Data of the document read in Portal 2 and checked by the candidate (App\\Support\\DocumentData)');
        });
    }

    public function down(): void
    {
        Schema::table('trn_document_administration_item', function (Blueprint $table) {
            $table->dropColumn('data');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pdf_processing_tasks', function (Blueprint $table) {
            // Operation-specific outcome shown to the user (e.g. sizes before/after compression).
            $table->json('result')->nullable()->after('output_document_ids');
            $table->string('locale', 5)->default('fr')->after('result');
        });
    }

    public function down(): void
    {
        Schema::table('pdf_processing_tasks', function (Blueprint $table) {
            $table->dropColumn(['result', 'locale']);
        });
    }
};

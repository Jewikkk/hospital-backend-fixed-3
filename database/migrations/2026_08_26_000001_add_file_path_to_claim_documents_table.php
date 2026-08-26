<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('claim_documents', function (Blueprint $table) {
            // Relative path of the uploaded file on the public disk
            // (null for seeded/legacy rows that have no physical file).
            $table->string('file_path')->nullable()->after('size');
        });
    }

    public function down(): void
    {
        Schema::table('claim_documents', function (Blueprint $table) {
            $table->dropColumn('file_path');
        });
    }
};

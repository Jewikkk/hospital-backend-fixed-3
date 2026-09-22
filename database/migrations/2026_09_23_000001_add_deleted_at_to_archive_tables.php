<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Archive workflow — replaces hard deletes with soft deletes for
 * patients (clinical records) and users/scheduled reports. Invoices
 * already have deleted_at (void workflow, 2026_09_05_000004).
 *
 * Patients and invoices are archive-only: no force-delete path exists
 * in application code (medical/financial retention). Users and
 * scheduled reports may be permanently deleted by a System
 * Administrator with step-up auth (password + reason).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->softDeletes();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->softDeletes();
        });

        Schema::table('scheduled_reports', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });

        Schema::table('scheduled_reports', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};

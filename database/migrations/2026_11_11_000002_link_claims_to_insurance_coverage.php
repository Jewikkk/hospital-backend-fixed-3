<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Structured coverage on a claim.
 *
 * A claim keeps the free-text `insurance_provider` it always had, so old rows
 * and API consumers are unchanged. It now also points at the provider and
 * package rows used to file it, and snapshots the patient's primary-care
 * programme at filing time. Snapshotting the programme is deliberate: moving a
 * patient to a different programme next year must not rewrite what a claim said
 * when it was adjudicated.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('claims', function (Blueprint $table) {
            $table->foreignId('insurance_provider_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('insurance_package_id')->nullable()->constrained()->nullOnDelete();
            $table->text('policy_no')->nullable();
            $table->string('primary_care_program', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('claims', function (Blueprint $table) {
            $table->dropConstrainedForeignId('insurance_provider_id');
            $table->dropConstrainedForeignId('insurance_package_id');
            $table->dropColumn(['policy_no', 'primary_care_program']);
        });
    }
};

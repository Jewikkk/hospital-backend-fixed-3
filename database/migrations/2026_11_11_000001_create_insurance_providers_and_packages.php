<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * HMO / insurer master data and coverage packages.
 *
 * Claims previously carried only a free-text `insurance_provider` string and a
 * patient had only a PhilHealth number. That is not enough to answer the panel's
 * questions: which HMO covers this patient, under which package, with what
 * percentage, deductible and annual limit, and which primary-care programme are
 * they enrolled in. The free-text column is retained for historical claims and
 * integrations; these tables are the structured source going forward.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('insurance_providers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name')->unique();
            // HMO | PhilHealth | Private | Government | Corporate
            $table->string('type', 40)->default('HMO');
            $table->string('contact_person')->nullable();
            $table->string('contact_number', 40)->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->boolean('active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['active', 'type'], 'insurance_provider_active_type_idx');
        });

        Schema::create('insurance_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('insurance_provider_id')->constrained()->cascadeOnDelete();
            $table->string('code', 40)->unique();
            $table->string('name');
            // Inpatient | Outpatient | Both
            $table->string('coverage_type', 30)->default('Both');
            $table->decimal('coverage_percentage', 5, 2)->default(100);
            $table->decimal('annual_limit', 15, 2)->nullable();
            $table->decimal('room_limit', 15, 2)->nullable();
            $table->decimal('deductible', 15, 2)->default(0);
            $table->decimal('copay_percentage', 5, 2)->default(0);
            $table->boolean('primary_care_required')->default(false);
            $table->boolean('active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['insurance_provider_id', 'active'], 'insurance_package_provider_active_idx');
        });

        Schema::table('patients', function (Blueprint $table) {
            // Free-text programme tag (Hypertension, Diabetes, Maternal Care...)
            // rather than a new lookup table: the hospital's programme list is
            // short, changes rarely, and a tag must survive even if an
            // administrator later retires that programme from the dropdown.
            $table->string('primary_care_program', 100)->nullable();

            // Structured payer linkage. Nullable because walk-in/self-pay
            // patients have no insurer and every historical row predates these
            // tables.
            $table->foreignId('insurance_provider_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('insurance_package_id')->nullable()->constrained()->nullOnDelete();
            // Text, not varchar: policy numbers are encrypted at rest, and
            // ciphertext is much longer than the plaintext number.
            $table->text('policy_no')->nullable();

            $table->index('primary_care_program', 'patient_primary_care_program_idx');
        });
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->dropIndex('patient_primary_care_program_idx');
            $table->dropConstrainedForeignId('insurance_provider_id');
            $table->dropConstrainedForeignId('insurance_package_id');
            $table->dropColumn(['primary_care_program', 'policy_no']);
        });

        Schema::dropIfExists('insurance_packages');
        Schema::dropIfExists('insurance_providers');
    }
};

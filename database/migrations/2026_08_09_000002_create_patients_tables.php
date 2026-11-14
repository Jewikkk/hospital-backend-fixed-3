<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            $table->string('patient_no')->unique();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('middle_name')->nullable();
            $table->date('birth_date');
            $table->enum('gender', ['Male', 'Female', 'Other']);
            $table->string('contact_number')->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->string('blood_type')->nullable();
            $table->string('emergency_contact')->nullable();
            $table->enum('status', ['Inpatient', 'Outpatient', 'Discharged'])->default('Outpatient');
            $table->timestamp('last_visit_at')->nullable();
            $table->timestamps();
        });

        Schema::create('patients_conditions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->string('condition');
            $table->date('diagnosis_date');
            $table->string('status')->default('Active');
            $table->string('severity')->default('Moderate');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('patients_allergies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->string('allergen');
            $table->string('reaction');
            $table->string('severity')->default('Mild');
            $table->date('date_identified')->nullable();
            $table->timestamps();
        });

        Schema::create('patients_surgeries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->string('procedure');
            $table->date('surgery_date');
            $table->string('surgeon');
            $table->string('facility')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('patients_family_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->string('condition');
            $table->string('relation');
            $table->string('family_member');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('patients_immunizations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->string('vaccine');
            $table->date('date_administered');
            $table->date('next_due')->nullable();
            $table->string('status')->default('Completed');
            $table->timestamps();
        });

        Schema::create('patients_medications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->string('medication');
            $table->string('dosage');
            $table->string('frequency');
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->string('prescribed_by')->nullable();
            $table->string('status')->default('Active');
            $table->timestamps();
        });

        Schema::create('vital_signs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->timestamp('recorded_at');
            $table->string('blood_pressure');
            $table->integer('heart_rate');
            $table->string('temperature');
            $table->integer('respiratory_rate');
            $table->integer('o2_sat');
            $table->string('recorded_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vital_signs');
        Schema::dropIfExists('patients_medications');
        Schema::dropIfExists('patients_immunizations');
        Schema::dropIfExists('patients_family_history');
        Schema::dropIfExists('patients_surgeries');
        Schema::dropIfExists('patients_allergies');
        Schema::dropIfExists('patients_conditions');
        Schema::dropIfExists('patients');
    }
};

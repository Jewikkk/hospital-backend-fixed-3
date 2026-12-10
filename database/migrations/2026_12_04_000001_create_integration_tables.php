<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Shared partner-integration storage.
 *
 * integration_events    — (partner, event_key) idempotency; the first response
 *                         is replayed on duplicates so a retry is a no-op.
 * integration_patient_refs — opaque partner patient_ref -> HIMS patient.
 * integration_encounters / _discharge_summaries — EMRS metadata only. No PII,
 *                         no names, no clinical narratives are stored here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_events', function (Blueprint $table) {
            $table->id();
            $table->string('partner', 50);
            $table->string('event_key', 255);
            $table->string('request_id')->nullable();
            $table->unsignedSmallInteger('response_status');
            $table->json('response_body')->nullable();
            $table->timestamps();
            $table->unique(['partner', 'event_key']);
            $table->index('request_id');
        });

        Schema::create('integration_patient_refs', function (Blueprint $table) {
            $table->id();
            $table->string('partner', 50);
            $table->string('patient_ref', 255);
            $table->foreignId('patient_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['partner', 'patient_ref']);
            $table->index('patient_id');
        });

        Schema::create('integration_encounters', function (Blueprint $table) {
            $table->id();
            $table->string('partner', 50);
            $table->string('patient_ref', 255);
            $table->string('encounter_ref', 255);
            $table->string('encounter_type', 100)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->string('diagnosis_code', 50)->nullable();
            $table->string('status', 30)->default('RECEIVED');
            $table->foreignId('patient_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['partner', 'encounter_ref']);
            $table->index('patient_id');
        });

        Schema::create('integration_discharge_summaries', function (Blueprint $table) {
            $table->id();
            $table->string('partner', 50);
            $table->foreignId('encounter_id')->nullable()->constrained('integration_encounters')->nullOnDelete();
            $table->string('discharge_ref', 255);
            $table->timestamp('discharged_at')->nullable();
            $table->timestamps();
            $table->unique(['partner', 'discharge_ref']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_discharge_summaries');
        Schema::dropIfExists('integration_encounters');
        Schema::dropIfExists('integration_patient_refs');
        Schema::dropIfExists('integration_events');
    }
};

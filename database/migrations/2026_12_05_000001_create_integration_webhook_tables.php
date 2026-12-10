<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Outbound (HIMS -> PatientCare) clinical-document webhook leg.
 *
 * integration_clinical_documents — opaque, metadata-only document records
 *      keyed to an external encounter. No clinical narrative, no remote file,
 *      no patient identity is stored here or sent on the wire.
 *
 * integration_webhook_outbox — signed webhook deliveries waiting to be sent.
 *      The first response/body is preserved; retries re-send the SAME raw
 *      body and re-sign with a fresh timestamp. Dedupe is (partner, event_id).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_clinical_documents', function (Blueprint $table) {
            $table->id();
            $table->string('partner', 50)->default('emrs');
            // The encounter this document hangs off. encounter_ref is copied
            // from integration_encounters.encounter_ref (the partner's opaque
            // reference, which is what PatientCare resolves on its side).
            $table->foreignId('encounter_id')->nullable()->constrained('integration_encounters')->nullOnDelete();
            $table->string('encounter_ref', 64);
            $table->string('document_ref', 191);
            $table->string('status', 20)->default('AVAILABLE');
            $table->string('source', 50)->nullable();
            $table->timestamps();
            $table->unique(['partner', 'document_ref']);
            $table->index(['partner', 'encounter_ref']);
            $table->index('encounter_id');
        });

        Schema::create('integration_webhook_outbox', function (Blueprint $table) {
            $table->id();
            $table->string('partner', 50);
            $table->string('event_id', 191);
            $table->string('endpoint', 255);
            // Exact raw JSON body bytes that are signed. Stored verbatim so a
            // retry sends an identical body; only the timestamp/signature change.
            $table->longText('payload');
            $table->string('status', 20)->default('PENDING');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->text('last_error')->nullable();
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->json('response_body')->nullable();
            $table->timestamps();
            $table->unique(['partner', 'event_id']);
            $table->index(['status', 'next_attempt_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_webhook_outbox');
        Schema::dropIfExists('integration_clinical_documents');
    }
};

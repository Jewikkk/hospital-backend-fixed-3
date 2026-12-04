<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Outbound GL posting outbox (BDMS -> FIN-CORE).
 *
 * A billing mutation writes its journal entry here in the SAME transaction
 * that changed the money. The queue job only reads committed rows, so an
 * integration outage can never roll back a payment or an invoice.
 *
 * event_key is deterministic (INV-/RCPT- + event), which makes a duplicate
 * hook call or a retried request a no-op rather than a second posting.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gl_journal_outbox', function (Blueprint $table) {
            $table->id();
            $table->string('partner', 50)->default('finance_core');
            $table->string('event_key', 255)->unique();
            $table->string('event_type', 60);
            $table->string('document_type', 10);
            $table->string('document_no', 60);
            $table->string('patient_ref', 60)->nullable();
            $table->string('admission_ref', 60)->nullable();
            $table->string('receipt_no', 60)->nullable();
            $table->string('claim_no', 60)->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->json('payload');
            $table->string('status', 20)->default('PENDING');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->text('last_error')->nullable();
            $table->json('response_body')->nullable();
            $table->string('gl_entry_id', 100)->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'next_attempt_at']);
            $table->index('document_no');
            $table->index('event_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gl_journal_outbox');
    }
};

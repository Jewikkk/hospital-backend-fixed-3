<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Insurance settlement.
 *
 * Until now an approved claim had no financial consequence anywhere: it did
 * not touch an invoice, a payment, a balance, or the GL, so a patient whose
 * insurance fully covered an admission was still blocked from discharge until
 * they paid cash. claims.payment_status was written exactly once (to
 * 'Pending') and date_paid was never written at all.
 *
 * An approved claim now raises a credit, which is what the patient no longer
 * owes. The credit starts Pending (awaiting the insurer's remittance) and
 * becomes a real Payment once the money actually arrives, so the receivable
 * is never silently given away and both steps stay auditable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('insurance_credits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('claim_id')->constrained()->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('admission_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 15, 2)->default(0);
            $table->string('status')->default('Pending');
            // Set when the insurer's money is received; ties the credit to the
            // Payment it produced so the two can never drift apart.
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->date('settled_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['patient_id', 'status']);
            $table->index('claim_id');
        });

        // One live claim per admission per type. NULL when the claim is
        // rejected or voided, so a legitimate re-file is still allowed:
        // MySQL and SQLite both permit repeated NULLs in a unique index.
        Schema::table('claims', function (Blueprint $table) {
            $table->string('dedupe_key')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('claims', function (Blueprint $table) {
            $table->dropUnique(['dedupe_key']);
            $table->dropColumn('dedupe_key');
        });

        Schema::dropIfExists('insurance_credits');
    }
};

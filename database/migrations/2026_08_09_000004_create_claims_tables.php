<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('claims', function (Blueprint $table) {
            $table->id();
            $table->string('claim_no')->unique();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->string('insurance_provider')->default('PhilHealth');
            $table->foreignId('admission_id')->nullable()->constrained()->nullOnDelete();
            $table->date('date_filed');
            $table->string('claim_type')->default('Inpatient');
            $table->decimal('amount_claimed', 15, 2)->default(0);
            $table->decimal('amount_approved', 15, 2)->default(0);
            $table->decimal('amount_rejected', 15, 2)->default(0);
            $table->string('status')->default('Pending');
            $table->string('next_action')->nullable();
            $table->date('date_approved')->nullable();
            $table->string('payment_status')->nullable();
            $table->date('date_paid')->nullable();
            $table->string('rejection_reason')->nullable();
            $table->string('reviewer')->nullable();
            $table->string('appeal_status')->nullable();
            $table->integer('days_pending')->default(0);
            $table->timestamps();
        });

        Schema::create('claim_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('claim_id')->constrained()->cascadeOnDelete();
            $table->string('document_name');
            $table->string('document_type')->default('Claim Form');
            $table->string('linked_to')->default('Claim');
            $table->string('uploaded_by')->nullable();
            $table->date('date_uploaded');
            $table->string('status')->default('Verified');
            $table->string('size')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('claim_documents');
        Schema::dropIfExists('claims');
    }
};

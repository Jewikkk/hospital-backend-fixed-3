<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admissions', function (Blueprint $table) {
            $table->id();
            $table->string('admission_no')->unique();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->datetime('admission_date');
            $table->datetime('discharge_date')->nullable();
            $table->string('admission_type')->default('Emergency');
            $table->string('diagnosis')->nullable();
            $table->string('department')->nullable();
            $table->string('room')->nullable();
            $table->string('bed')->nullable();
            $table->string('attending_physician')->nullable();
            $table->string('status')->default('Admitted');
            $table->timestamps();
        });

        Schema::create('financials', function (Blueprint $table) {
            $table->id();
            $table->string('item_type')->default('Revenue');
            $table->string('category')->nullable();
            $table->decimal('amount', 14, 2)->default(0);
            $table->date('recorded_at');
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_no')->unique();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('admission_id')->nullable()->constrained()->nullOnDelete();
            $table->string('department')->nullable();
            $table->date('invoice_date');
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->string('status')->default('Unpaid');
            $table->timestamps();
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('description');
            $table->decimal('amount', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_no')->unique();
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->date('payment_date');
            $table->string('method')->default('Cash');
            $table->string('payer')->nullable();
            $table->decimal('amount_paid', 15, 2)->default(0);
            $table->string('status')->default('Completed');
            $table->timestamps();
        });

        Schema::create('discharge_clearances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('admission_id')->nullable()->constrained()->nullOnDelete();
            $table->string('room')->nullable();
            $table->string('bed')->nullable();
            $table->string('attending_physician')->nullable();
            $table->date('discharge_date')->nullable();
            $table->integer('progress')->default(0);
            $table->string('status')->default('Waiting Billing');
            $table->timestamp('last_updated')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discharge_clearances');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('financials');
        Schema::dropIfExists('admissions');
    }
};

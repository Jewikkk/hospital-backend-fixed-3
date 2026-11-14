<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('laboratory_requests', function (Blueprint $table) {
            $table->id();
            $table->string('request_no')->unique();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->string('test_type');
            $table->string('department')->nullable();
            $table->string('requested_by')->nullable();
            $table->string('priority')->default('Routine');
            $table->string('status')->default('Pending');
            $table->datetime('date_requested');
            $table->timestamps();
        });

        Schema::create('laboratory_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->constrained('laboratory_requests')->cascadeOnDelete();
            $table->string('parameter');
            $table->string('result');
            $table->string('reference_range');
            $table->string('interpretation')->default('Normal');
            $table->timestamps();
        });

        Schema::create('prescriptions', function (Blueprint $table) {
            $table->id();
            $table->string('rx_no')->unique();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->string('prescribed_by')->nullable();
            $table->date('date_prescribed');
            $table->string('priority')->default('Routine');
            $table->string('status')->default('Dispensed');
            $table->timestamps();
        });

        Schema::create('prescription_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prescription_id')->constrained()->cascadeOnDelete();
            $table->string('medication');
            $table->string('dosage');
            $table->string('route')->nullable();
            $table->string('frequency')->nullable();
            $table->string('duration')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prescription_items');
        Schema::dropIfExists('prescriptions');
        Schema::dropIfExists('laboratory_results');
        Schema::dropIfExists('laboratory_requests');
    }
};

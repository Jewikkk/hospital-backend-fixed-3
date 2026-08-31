<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_social_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->string('marital_status')->nullable();
            $table->string('occupation')->nullable();
            $table->string('living_situation')->nullable();
            $table->string('education')->nullable();
            $table->timestamps();
            $table->unique('patient_id');
        });

        Schema::create('patient_lifestyles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->string('smoking_status')->nullable();
            $table->string('alcohol_use')->nullable();
            $table->string('exercise')->nullable();
            $table->string('diet')->nullable();
            $table->timestamps();
            $table->unique('patient_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_lifestyles');
        Schema::dropIfExists('patient_social_histories');
    }
};

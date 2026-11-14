<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->timestamp('logged_at');
            $table->string('user')->nullable();
            $table->string('action');
            $table->string('module')->nullable();
            $table->text('details')->nullable();
            $table->string('ip_address')->nullable();
            $table->string('device')->nullable();
            $table->string('severity')->default('Info');
            $table->string('status')->default('Success');
            $table->timestamps();
        });

        Schema::create('backup_schedules', function (Blueprint $table) {
            $table->id();
            $table->string('backup_type');
            $table->string('frequency');
            $table->string('time')->nullable();
            $table->integer('retention_days');
            $table->string('status')->default('Active');
            $table->timestamps();
        });

        Schema::create('backup_history', function (Blueprint $table) {
            $table->id();
            $table->string('backup_name');
            $table->string('backup_type');
            $table->timestamp('run_at');
            $table->string('size')->nullable();
            $table->string('status')->default('Success');
            $table->string('created_by')->default('System');
            $table->timestamps();
        });

        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->string('report_name');
            $table->string('category')->nullable();
            $table->string('generated_by')->nullable();
            $table->timestamp('generated_at');
            $table->string('date_range')->nullable();
            $table->string('format')->default('PDF');
            $table->string('size')->nullable();
            $table->string('status')->default('Generated');
            $table->timestamps();
        });

        Schema::create('scheduled_reports', function (Blueprint $table) {
            $table->id();
            $table->string('report_name');
            $table->string('frequency');
            $table->date('next_run')->nullable();
            $table->string('status')->default('Active');
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('setting_key')->unique();
            $table->text('setting_value')->nullable();
            $table->string('group')->default('general');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('scheduled_reports');
        Schema::dropIfExists('reports');
        Schema::dropIfExists('backup_history');
        Schema::dropIfExists('backup_schedules');
        Schema::dropIfExists('activity_logs');
    }
};

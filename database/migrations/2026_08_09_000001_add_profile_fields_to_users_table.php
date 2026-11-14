<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('code')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('emp_id')->nullable()->unique();
            $table->string('role')->default('Physician');
            $table->string('department')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->string('mfa')->default('Disabled');
            $table->string('status')->default('Active');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['emp_id', 'role', 'department', 'last_login_at', 'mfa', 'status']);
        });
        Schema::dropIfExists('departments');
    }
};

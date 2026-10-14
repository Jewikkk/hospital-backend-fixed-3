<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Patient Portal accounts.
 *
 * A separate table, guard and session from staff `users` on purpose: a
 * patient must never be one role assignment away from staff privileges.
 * Accounts start Pending with no linked record and see nothing until the
 * hospital verifies identity and links exactly one patient_id, then flips
 * Active. MFA columns are nullable and unused at launch (password-first);
 * they exist so mandatory MFA can be enabled without a migration.
 * The `relationship` column reserves guardian/representative support,
 * which is deferred — nothing reads it yet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->foreignId('patient_id')->nullable()->constrained()->nullOnDelete();
            // Pending: registered, sees nothing. Active: verified + linked.
            // Locked: administrative hold (mirrors staff account statuses).
            $table->string('status')->default('Pending');
            $table->string('relationship')->nullable();
            // MFA-ready at launch, unenforced: method + secrets stay null
            // until the hospital approves mandatory portal MFA.
            $table->string('mfa_method')->nullable();
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_accounts');
    }
};

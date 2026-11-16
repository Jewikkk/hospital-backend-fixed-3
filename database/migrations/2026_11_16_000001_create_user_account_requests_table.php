<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Account-creation requests pushed by partner systems (SPRS / IBMS) over
 * the token API. Nothing here creates a user — a request only becomes an
 * account when a System Administrator reviews it on Users & Roles and
 * submits the Add User form, at which point it is marked Converted and
 * linked to the created user. Purely additive table; no existing data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_account_requests', function (Blueprint $table) {
            $table->id();
            // Fixed partner allow-list (UserAccountRequest::SOURCES).
            $table->string('source', 50);
            // The partner's own reference for the request — the idempotency
            // key for safe retries. Unique per source; NULL skips dedup.
            $table->string('external_ref')->nullable();
            $table->string('name');
            $table->string('email');
            $table->string('emp_id');
            $table->string('department');
            // What the partner thinks the role should be — the admin decides
            // in the Add User form, so this is advisory only.
            $table->string('suggested_role')->nullable();
            // Verbatim request body, kept for review and troubleshooting.
            $table->json('payload')->nullable();
            $table->string('status')->default('Pending')->index();
            // Filled when the admin approves: who approved, when, and which
            // user the request became. Null-on-delete so the request row
            // survives account archival with the audit trail intact.
            $table->foreignId('converted_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('dismiss_reason')->nullable();
            $table->timestamps();

            $table->unique(['source', 'external_ref']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_account_requests');
    }
};

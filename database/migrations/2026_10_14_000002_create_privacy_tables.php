<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Privacy & Data Protection backbone (RA 10173-oriented).
 *
 * - privacy_notices: versioned notices; consents point at a version.
 * - consents: what was granted, through which channel, when withdrawn.
 * - data_subject_requests: access/correction/copy requests with an
 *   internal target measured in days (setting-backed, NOT a statutory
 *   deadline) plus handler, status workflow and resolution.
 * - privacy_incidents: staff-only register with discovery time, scope,
 *   assessment, assigned officer, NPC deadline tracking and notification
 *   state. Reporting decisions stay human; nothing auto-submits.
 * - patient_notifications: the only incident-derived rows patients may
 *   ever see — approved, addressed to one patient, no investigation notes.
 * - retention_policies: documented per-record-type rules; enforcement
 *   stays with the existing jobs (archive-only patients/invoices,
 *   audit:purge, backup:prune).
 *
 * Nothing here claims legal compliance. Periods, procedures and notices
 * require validation by the hospital Data Protection Officer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('privacy_notices', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('version');
            $table->longText('body');
            $table->date('effective_at')->nullable();
            $table->boolean('is_published')->default(false);
            $table->string('published_by')->nullable();
            $table->timestamps();
        });

        Schema::create('consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->foreignId('privacy_notice_id')->nullable()->constrained()->nullOnDelete();
            $table->string('notice_version')->nullable();
            $table->string('channel')->nullable();
            $table->string('recorded_by')->nullable();
            $table->timestamp('granted_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->string('withdrawal_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['patient_id', 'type']);
        });

        Schema::create('data_subject_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            // Who filed it: the patient portal account or a staff member on
            // behalf of a walk-in/verbal request.
            $table->unsignedBigInteger('filed_by_account_id')->nullable();
            $table->string('filed_by_name')->nullable();
            $table->string('type');
            $table->text('details')->nullable();
            $table->string('status')->default('Submitted');
            $table->unsignedBigInteger('assigned_officer_id')->nullable();
            $table->string('assigned_officer_name')->nullable();
            $table->date('received_on');
            // Internal working target, computed from the SAS-configured
            // dsr_target_days at filing time. Distinct from any statutory
            // deadline and never presented as one.
            $table->date('target_on')->nullable();
            $table->text('resolution')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['patient_id', 'status']);
            $table->index('status');
        });

        Schema::create('privacy_incidents', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('details')->nullable();
            $table->dateTime('discovered_at');
            $table->text('affected_data')->nullable();
            $table->string('severity')->default('Low');
            $table->text('assessment')->nullable();
            $table->string('status')->default('Open');
            $table->unsignedBigInteger('assigned_officer_id')->nullable();
            $table->string('assigned_officer_name')->nullable();
            // NPC breach-notification clock runs from discovery. Tracked,
            // never auto-filed: notification stays a privacy-officer decision.
            $table->dateTime('notification_due_at')->nullable();
            $table->string('notification_status')->default('Not required');
            $table->text('actions_taken')->nullable();
            $table->string('reported_by')->nullable();
            $table->timestamps();

            $table->index('status');
        });

        Schema::create('patient_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('privacy_incident_id')->constrained()->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('body');
            // Draft: being written. Approved: the patient may see it.
            // Withdrawn: pulled back, hidden again.
            $table->string('status')->default('Draft');
            $table->string('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['patient_id', 'status']);
        });

        Schema::create('retention_policies', function (Blueprint $table) {
            $table->id();
            $table->string('record_type');
            $table->string('retention_period');
            $table->text('archival_rule')->nullable();
            $table->text('disposal_procedure')->nullable();
            $table->string('legal_basis_note', 500)->nullable();
            $table->string('dpo_sign_off')->nullable();
            $table->timestamp('dpo_signed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('retention_policies');
        Schema::dropIfExists('patient_notifications');
        Schema::dropIfExists('privacy_incidents');
        Schema::dropIfExists('data_subject_requests');
        Schema::dropIfExists('consents');
        Schema::dropIfExists('privacy_notices');
    }
};

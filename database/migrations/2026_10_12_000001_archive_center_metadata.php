<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Archive Center data layer.
 *
 * Every archivable record carries who archived it and why, plus the same
 * for the latest restore — display fields, not the audit trail. The full
 * history (including repeated archive/restore cycles, which would
 * overwrite these columns) lives in the append-only archive_events
 * table, and every transition is also written to activity_logs via
 * AuditLogger by the controllers.
 *
 * Claims gain soft deletes here: duplicate or administratively-closed
 * claims archive like every other record type instead of being the one
 * module with no archive mechanism.
 */
return new class extends Migration
{
    /** @var array<int,string> */
    private array $tables = [
        'patients',
        'invoices',
        'claims',
        'scheduled_reports',
        'users',
    ];

    public function up(): void
    {
        Schema::table('claims', function (Blueprint $table) {
            $table->softDeletes();
        });

        foreach ($this->tables as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->string('archived_by')->nullable();
                $table->string('archive_reason', 500)->nullable();
                $table->timestamp('restored_at')->nullable();
                $table->string('restored_by')->nullable();
                $table->string('restore_reason', 500)->nullable();
            });
        }

        Schema::create('archive_events', function (Blueprint $table) {
            $table->id();
            // Short record type (patient, invoice, draft, claim, schedule, user).
            $table->string('record_type', 32);
            $table->unsignedBigInteger('record_id');
            // Human reference (PAT-0001, INV-0001, CLM-2026-0001, email...).
            $table->string('record_ref')->nullable();
            $table->string('module', 32);
            $table->string('action', 32);
            $table->string('reason', 500)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name')->nullable();
            $table->timestamps();

            $table->index(['record_type', 'record_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('archive_events');

        foreach ($this->tables as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn(['archived_by', 'archive_reason', 'restored_at', 'restored_by', 'restore_reason']);
            });
        }

        Schema::table('claims', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};

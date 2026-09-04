<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Issue #50 Secure Design — discharge checklist items.
 *
 * finalizeDischarge blocks unless every tracked item for a clearance is
 * Cleared (in addition to the outstanding-balance block). Tracked types:
 * Billing, Insurance, Pharmacy, Lab. One row per (clearance, type).
 *
 * Backfill: existing clearances get all four items as Pending — historical
 * clearance state is unknown, so nothing is auto-Cleared. New clearances
 * get their items via the DischargeClearance model created hook.
 */
return new class extends Migration
{
    public const TYPES = ['Billing', 'Insurance', 'Pharmacy', 'Lab'];

    public function up(): void
    {
        Schema::create('discharge_checklist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clearance_id')->constrained('discharge_clearances')->cascadeOnDelete();
            $table->string('type');
            $table->string('status')->default('Pending');
            $table->string('cleared_by')->nullable();
            $table->timestamp('cleared_at')->nullable();
            $table->timestamps();
            $table->unique(['clearance_id', 'type']);
        });

        $now = now()->toDateTimeString();
        foreach (DB::table('discharge_clearances')->pluck('id') as $clearanceId) {
            foreach (self::TYPES as $type) {
                DB::table('discharge_checklist_items')->insert([
                    'clearance_id' => $clearanceId,
                    'type' => $type,
                    'status' => 'Pending',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('discharge_checklist_items');
    }
};

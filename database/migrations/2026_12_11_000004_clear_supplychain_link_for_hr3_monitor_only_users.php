<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Data cleanup for the HR3 origin-scoping fix.
 *
 * Before PushUserToSupplyChain validated account origin, converting or
 * changing a pulled HR3 System Administrator account also synced it to
 * Supply Chain (LOG1) — `System Administrator` maps in both role maps —
 * which recorded a supplychain_user_id on the HR3 monitor-only record.
 * That link is wrong: the account belongs to HR3 only. Clear it for
 * monitor-only users; the jobs now skip cross-origin accounts by
 * hr3_monitor_only / converted-request source, so no future link can
 * be recreated for them. (Any stray account created on the LOG1 side
 * during the brief window is outside HIMS data and must be handled by
 * the LOG1 team if unwanted.)
 *
 * Irreversible by design: the erroneous link cannot be reconstructed.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')
            ->where('hr3_monitor_only', true)
            ->whereNotNull('supplychain_user_id')
            ->update(['supplychain_user_id' => null, 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Intentionally no-op: clearing the erroneous cross-origin link
        // cannot be undone (the previous value is not recoverable).
    }
};

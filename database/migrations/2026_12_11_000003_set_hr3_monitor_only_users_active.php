<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * HR3 monitor-only records mirror the desired HR3 lock state in their
 * local `status` (Active = HR3 active, Locked = HR3 locked) so a HIMS
 * System Administrator controls the HR3 login via Lock/Unlock and
 * Archive/Restore in Users & Roles. The 000002 backfill set them Locked
 * under the earlier monitor-only design; existing records go back to
 * Active here (HR3 confirmed the account active; no sync is dispatched
 * by a migration, so HR3 is untouched). Passwords stay randomized by
 * 000002, and monitor-only users are held out by middleware regardless
 * of status, so no HIMS login becomes possible.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')
            ->where('hr3_monitor_only', true)
            ->update(['status' => 'Active', 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('users')
            ->where('hr3_monitor_only', true)
            ->update(['status' => 'Locked', 'updated_at' => now()]);
    }
};

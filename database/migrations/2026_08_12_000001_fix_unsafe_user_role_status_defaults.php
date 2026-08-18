<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The original migration defaulted `users.role` to 'Physician' and
 * `users.status` to 'Active'. Combined with public self-registration
 * (RegisteredUserController) that never set either column, any new
 * signup silently became an active physician with full patient-data
 * access. This migration:
 *   1. Changes the column defaults to 'Unassigned' / 'Pending' so any
 *      future code path that inserts a user without explicitly setting
 *      these columns fails safe instead of fails open.
 *   2. Downgrades any already-seeded self-registered accounts that were
 *      never reviewed, so existing data doesn't stay exploitable.
 *      Seeded/demo staff created by DatabaseSeeder are identified by
 *      having an emp_id and are left untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            // SQLite can't ALTER COLUMN DEFAULT directly; the safe default
            // is enforced in application code (User model / registration
            // controller) for this driver. Still normalize existing rows.
        } else {
            DB::statement("ALTER TABLE users ALTER COLUMN role SET DEFAULT 'Unassigned'");
            DB::statement("ALTER TABLE users ALTER COLUMN status SET DEFAULT 'Pending'");
        }

        DB::table('users')
            ->whereNull('emp_id')
            ->where('role', 'Physician')
            ->where('status', 'Active')
            ->update(['role' => 'Unassigned', 'status' => 'Pending']);
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver !== 'sqlite') {
            DB::statement("ALTER TABLE users ALTER COLUMN role SET DEFAULT 'Physician'");
            DB::statement("ALTER TABLE users ALTER COLUMN status SET DEFAULT 'Active'");
        }
    }
};

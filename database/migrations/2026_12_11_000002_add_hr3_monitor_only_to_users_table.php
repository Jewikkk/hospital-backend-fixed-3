<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * HR3 monitor-only accounts.
 *
 * A HIMS user converted from a pulled HR3 account is a synced *record*,
 * not a HIMS login: the person authenticates on HR3 only, and HIMS merely
 * lists/monitors the account in Users & Roles. Monitor-only users are
 * Locked with an unknowable random password, and the HR3 outbound sync
 * never PATCHes them (see PushUserToHr3), so their HIMS lock state can
 * never disable their HR3 login.
 *
 * The backfill applies the same treatment to accounts already converted
 * from HR3 requests before this flag existed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('hr3_monitor_only')->default(false)->after('hr3_user_id');
        });

        $convertedUserIds = DB::table('user_account_requests')
            ->where('source', 'hr3')
            ->where('status', 'Converted')
            ->whereNotNull('converted_user_id')
            ->pluck('converted_user_id');

        foreach ($convertedUserIds as $userId) {
            DB::table('users')->where('id', $userId)->update([
                'hr3_monitor_only' => true,
                'status' => 'Locked',
                'password' => Hash::make(Str::random(64)),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('hr3_monitor_only');
        });
    }
};

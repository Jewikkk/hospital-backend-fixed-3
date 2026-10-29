<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Panel correction: bring existing installations in line with the agreed
 * security windows without overwriting a value an administrator deliberately
 * chose.
 *
 * Only the old defaults are migrated:
 *   idle_session_timeout  2  -> 3 minutes
 *   session_timeout      30  -> 3 minutes (legacy General-tab mirror)
 *   mfa_email_code_ttl   10  -> 5 minutes
 * Stricter/custom values are untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        $migrations = [
            ['idle_session_timeout', '2', '3'],
            ['session_timeout', '30', '3'],
            ['mfa_email_code_ttl', '10', '5'],
        ];

        foreach ($migrations as [$key, $old, $new]) {
            DB::table('settings')
                ->where('setting_key', $key)
                ->where('setting_value', $old)
                ->update(['setting_value' => $new, 'updated_at' => now()]);
        }

        if (! DB::table('settings')->where('setting_key', 'email_verification_expire')->exists()) {
            DB::table('settings')->insert([
                'setting_key' => 'email_verification_expire',
                'setting_value' => '2',
                'group' => 'security',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        $migrations = [
            ['idle_session_timeout', '3', '2'],
            ['session_timeout', '3', '30'],
            ['mfa_email_code_ttl', '5', '10'],
        ];

        foreach ($migrations as [$key, $new, $old]) {
            DB::table('settings')
                ->where('setting_key', $key)
                ->where('setting_value', $new)
                ->update(['setting_value' => $old, 'updated_at' => now()]);
        }

        DB::table('settings')
            ->where('setting_key', 'email_verification_expire')
            ->where('setting_value', '2')
            ->delete();
    }
};

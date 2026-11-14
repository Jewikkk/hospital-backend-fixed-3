<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Retire the admin TOTP-only toggle: admins may now use Gmail OTP too.
        try {
            DB::table('settings')
                ->where('setting_key', 'mfa_admin_totp_only')
                ->delete();
        } catch (Throwable) {
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        try {
            DB::table('settings')->updateOrInsert(
                ['setting_key' => 'mfa_admin_totp_only'],
                ['setting_value' => '1', 'group' => 'security', 'created_at' => now(), 'updated_at' => now()]
            );
        } catch (Throwable) {
        }
    }
};

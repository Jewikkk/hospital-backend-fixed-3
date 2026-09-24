<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Retire the admin TOTP-only toggle: admins may now use Gmail OTP too.
        try {
            \Illuminate\Support\Facades\DB::table('settings')
                ->where('setting_key', 'mfa_admin_totp_only')
                ->delete();
        } catch (\Throwable) {
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        try {
            \Illuminate\Support\Facades\DB::table('settings')->updateOrInsert(
                ['setting_key' => 'mfa_admin_totp_only'],
                ['setting_value' => '1', 'group' => 'security', 'created_at' => now(), 'updated_at' => now()]
            );
        } catch (\Throwable) {
        }
    }
};

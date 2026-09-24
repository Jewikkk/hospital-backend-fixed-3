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
        Schema::table('users', function (Blueprint $table) {
            // Per-user appearance overrides (null = follow System Settings).
            $table->string('theme_pref', 16)->nullable()->after('mfa_method');
            $table->string('accent_pref', 16)->nullable()->after('theme_pref');
            $table->string('font_pref', 16)->nullable()->after('accent_pref');
            $table->string('density_pref', 16)->nullable()->after('font_pref');
            $table->string('sidebar_pref', 16)->nullable()->after('density_pref');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['theme_pref', 'accent_pref', 'font_pref', 'density_pref', 'sidebar_pref']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * LOG1 (Supply Chain) account id for a HIMS staff user.
 *
 * A user pulled from LOG1 already exists there — storing its id lets HIMS
 * PATCH that same record on later updates, locks and archival instead of
 * creating a duplicate. A user created in HIMS gets the id back from the
 * POST /users response and stores it here the same way.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('supplychain_user_id')->nullable()->unique()->after('emp_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['supplychain_user_id']);
            $table->dropColumn('supplychain_user_id');
        });
    }
};

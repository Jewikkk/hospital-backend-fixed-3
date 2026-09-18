<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Privacy: "Remember me" was removed from the login page. Invalidate
     * every existing persistent login by clearing remember_token so stale
     * remember_* cookies can never re-authenticate (e.g. on shared
     * hospital workstations).
     */
    public function up(): void
    {
        DB::table('users')->whereNotNull('remember_token')->update(['remember_token' => null]);
    }

    public function down(): void
    {
        // Nothing to restore — tokens are random and cannot be recovered.
    }
};

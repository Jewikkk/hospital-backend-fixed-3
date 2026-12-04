<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Add "Supply Chain" to the departments master so it appears in the Add User
 * modal (and anywhere departments are listed). The Users & Roles screen builds
 * its Department dropdown from `departments` + existing users; without a row
 * there is no `Supply Chain` option to pick. Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        DB::table('departments')->updateOrInsert(
            ['name' => 'Supply Chain'],
            ['name' => 'Supply Chain', 'code' => 'SC', 'created_at' => $now, 'updated_at' => $now]
        );
    }

    public function down(): void
    {
        DB::table('departments')->where('name', 'Supply Chain')->delete();
    }
};

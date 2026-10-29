<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Panel correction: the system must name its five user types explicitly
 * (Super Admin, Admin, Staff, Doctor, Patient) while the existing ten
 * permission roles continue to provide fine-grained RBAC.
 *
 * `user_type` is therefore a grouping layer over `role`, not a replacement.
 * The backfill below keeps every existing account correctly classified and
 * new accounts are classified by User::userTypeForRole() on save.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('user_type')->default('staff')->after('role');
        });

        $map = [
            'System Administrator' => 'super_admin',
            'Hospital Administrator' => 'admin',
            'Physician' => 'doctor',
            'Patient' => 'patient',
        ];

        foreach ($map as $role => $type) {
            DB::table('users')->where('role', $role)->update(['user_type' => $type]);
        }

        // Remaining clinical, finance, analytics and unassigned accounts are
        // staff accounts. Explicitly set so the default never hides a role.
        DB::table('users')
            ->whereNotIn('role', array_keys($map))
            ->update(['user_type' => 'staff']);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('user_type');
        });
    }
};

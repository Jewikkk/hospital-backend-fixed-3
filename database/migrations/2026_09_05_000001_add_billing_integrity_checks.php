<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Issue #50 Phase 1 + close-out — database-level financial integrity backstops.
 *
 * - invoices: paid_amount can never exceed total_amount (catches any code
 *   path that bypasses the storePayment overpayment guard).
 * - discharge_clearances: progress is always a 0–100 percentage.
 *
 * SQLite cannot ADD CHECK constraints via ALTER TABLE, so on sqlite the
 * application layer (pessimistic locks + guards in BillingController) is
 * the enforcement point and this migration is a no-op. MySQL 8.0.16+,
 * MariaDB 10.2.1+ and PostgreSQL enforce CHECK on ALTER TABLE.
 * Non-negative totals are enforced in FormRequests (min:0) + controller
 * recompute; finalized Ready+100 rows are immutable via controller locks
 * (no DB trigger — overwrite + audit log is the approved #50 tradeoff).
 *
 * NOTE: on an existing production database, verify no violating rows exist
 * before running (e.g. SELECT * FROM invoices WHERE paid_amount >
 * total_amount) — MySQL rejects the ALTER if violations are present.
 */
return new class extends Migration
{
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            return;
        }

        DB::statement('ALTER TABLE invoices ADD CONSTRAINT chk_invoices_paid_lte_total CHECK (paid_amount <= total_amount)');
        DB::statement('ALTER TABLE discharge_clearances ADD CONSTRAINT chk_discharge_progress_range CHECK (progress BETWEEN 0 AND 100)');
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            return;
        }

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE invoices DROP CONSTRAINT chk_invoices_paid_lte_total');
            DB::statement('ALTER TABLE discharge_clearances DROP CONSTRAINT chk_discharge_progress_range');

            return;
        }

        DB::statement('ALTER TABLE invoices DROP CHECK chk_invoices_paid_lte_total');
        DB::statement('ALTER TABLE discharge_clearances DROP CHECK chk_discharge_progress_range');
    }
};

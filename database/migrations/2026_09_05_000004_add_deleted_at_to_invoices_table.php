<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Issue #50 Secure Design — void workflow support.
 *
 * Voiding an invoice soft-deletes it (excluded from all ledger sums and
 * listings automatically) instead of destroying financial history. The
 * reversal is recorded as a Refunded payment + before/after audit diff by
 * BillingController::voidInvoice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};

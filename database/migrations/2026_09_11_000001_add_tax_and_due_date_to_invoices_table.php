<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Persist the billing-settings breakdown applied at invoice creation
     * (VAT rate + amount, payment due date) so detail views and reports
     * reflect the settings in force instead of recomputing from globals.
     */
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->decimal('tax_rate', 5, 2)->nullable()->after('total_amount');
            $table->decimal('tax_amount', 15, 2)->nullable()->after('tax_rate');
            $table->date('due_date')->nullable()->after('invoice_date');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['tax_rate', 'tax_amount', 'due_date']);
        });
    }
};

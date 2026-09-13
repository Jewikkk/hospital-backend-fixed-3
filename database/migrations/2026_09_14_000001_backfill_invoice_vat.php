<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Backfill VAT on invoices created before the tax columns existed
 * (2026_09_11_000001) or seeded without tax data.
 *
 * The stored total_amount is treated as VAT-INCLUSIVE, so:
 *   tax_amount = round(total * rate / (100 + rate), 2)
 * Totals, paid amounts, balances and statuses are left untouched —
 * this only fills the previously-NULL tax_rate / tax_amount columns
 * so the invoice detail VAT line shows a value.
 */
return new class extends Migration
{
    public function up(): void
    {
        $rate = 12.0;
        try {
            $stored = DB::table('settings')->where('setting_key', 'default_tax_rate')->value('setting_value');
            if ($stored !== null && is_numeric($stored)) {
                $rate = min(max((float) $stored, 0.0), 100.0);
            }
        } catch (\Throwable $e) {
            // Settings table unavailable — fall back to 12%.
        }

        $invoices = DB::table('invoices')->whereNull('tax_amount')->get(['id', 'total_amount']);

        foreach ($invoices as $invoice) {
            $total = (float) $invoice->total_amount;
            $tax = $rate > 0 ? round($total * $rate / (100 + $rate), 2) : 0.0;

            DB::table('invoices')->where('id', $invoice->id)->update([
                'tax_rate' => $rate,
                'tax_amount' => $tax,
            ]);
        }
    }

    public function down(): void
    {
        // Data-only backfill: nothing structural to reverse.
    }
};

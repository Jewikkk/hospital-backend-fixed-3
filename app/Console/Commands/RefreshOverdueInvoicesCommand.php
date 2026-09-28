<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use Illuminate\Console\Command;

/**
 * Move invoices in and out of the Overdue status.
 *
 * Invoices pick up Overdue on the way in (storePayment, completePayment,
 * updateInvoice) and fall out of it when a payment lands, so this command
 * only has to cover rows that nobody touched since their due date passed.
 */
class RefreshOverdueInvoicesCommand extends Command
{
    protected $signature = 'billing:refresh-overdue {--dry-run : Count only, change nothing}';

    protected $description = 'Mark past-due unpaid invoices as Overdue and clear the flag from those that no longer qualify';

    public function handle(): int
    {
        $dueBefore = now()->startOfDay();

        // Chunks rather than one sweep: a hospital accumulates invoices
        // quickly and holding every model in memory is not necessary.
        $flagged = 0;
        $cleared = 0;

        Invoice::query()
            ->whereIn('status', ['Unpaid', 'Partially Paid', 'Overdue'])
            ->where(function ($q) use ($dueBefore) {
                $q->whereNotNull('due_date')->where('due_date', '<', $dueBefore)
                    ->orWhere('status', 'Overdue');
            })
            ->with('patient:id,patient_no,first_name,middle_name,last_name')
            ->chunkById(200, function ($invoices) use (&$flagged, &$cleared) {
                foreach ($invoices as $invoice) {
                    $wasOverdue = $invoice->status === 'Overdue';

                    if (! $invoice->refreshOverdueStatus()) {
                        continue;
                    }

                    $invoice->save();

                    if ($invoice->status === 'Overdue') {
                        $flagged++;
                    } elseif ($wasOverdue) {
                        $cleared++;
                    }
                }
            });

        if ($this->option('dry-run')) {
            $this->info("Would flag {$flagged} as Overdue and clear {$cleared}.");

            return self::SUCCESS;
        }

        $this->info("Flagged {$flagged} invoice(s) as Overdue, cleared {$cleared}.");

        return self::SUCCESS;
    }
}

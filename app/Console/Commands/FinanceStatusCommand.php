<?php

namespace App\Console\Commands;

use App\Models\GlJournalOutbox;
use Illuminate\Console\Command;

/**
 * One-glance health check for the FIN-CORE outbox.
 *
 * Exits non-zero when anything needs a human: FAILED/REJECTED rows waiting,
 * or PENDING rows older than the threshold (the usual symptom of a stopped
 * queue worker or scheduler). Safe to run from cron/monitoring and to alert on.
 */
class FinanceStatusCommand extends Command
{
    protected $signature = 'finance:status {--max-pending-minutes=60 : Oldest tolerable age, in minutes, of a PENDING entry}';

    protected $description = 'Report FIN-CORE GL outbox health (non-zero exit when attention is needed)';

    public function handle(): int
    {
        $counts = GlJournalOutbox::selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $rows = [];
        foreach ([GlJournalOutbox::STATUS_PENDING, GlJournalOutbox::STATUS_POSTED, GlJournalOutbox::STATUS_REJECTED, GlJournalOutbox::STATUS_FAILED] as $status) {
            $rows[] = [$status, (int) ($counts[$status] ?? 0)];
        }
        $this->table(['Status', 'Entries'], $rows);

        $healthy = true;
        $failed = (int) ($counts[GlJournalOutbox::STATUS_FAILED] ?? 0);
        $rejected = (int) ($counts[GlJournalOutbox::STATUS_REJECTED] ?? 0);
        if ($failed > 0 || $rejected > 0) {
            $this->warn("{$failed} FAILED and {$rejected} REJECTED entries need attention (Security & Administration → FIN-CORE Outbox, or php artisan finance:repush).");
            $healthy = false;
        }

        $oldestPending = GlJournalOutbox::pending()->oldest('created_at')->value('created_at');
        $threshold = max(1, (int) $this->option('max-pending-minutes'));
        if ($oldestPending !== null) {
            $ageMinutes = (int) now()->diffInMinutes($oldestPending, false);
            $this->line("Oldest PENDING entry is {$ageMinutes} minute(s) old (threshold {$threshold}).");
            if ($ageMinutes > $threshold) {
                $this->warn('PENDING entries are stale — check that queue:work and schedule:run are running.');
                $healthy = false;
            }
        }

        if (! config('finance.enabled')) {
            $this->info('FIN-CORE integration is currently disabled (FINANCE_CORE_ENABLED).');
        }

        $this->info($healthy ? 'FIN-CORE outbox is healthy.' : 'FIN-CORE outbox needs attention.');

        return $healthy ? self::SUCCESS : self::FAILURE;
    }
}

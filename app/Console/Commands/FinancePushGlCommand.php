<?php

namespace App\Console\Commands;

use App\Jobs\PostGlEntryJob;
use App\Models\GlJournalOutbox;
use Illuminate\Console\Command;

class FinancePushGlCommand extends Command
{
    protected $signature = 'finance:push-gl {--limit=100 : Maximum outbox rows to dispatch per run}';

    protected $description = 'Dispatch due FIN-CORE GL outbox rows to the queue';

    public function handle(): int
    {
        if (! config('finance.enabled')) {
            $this->info('FIN-CORE integration is disabled (FINANCE_CORE_ENABLED). Nothing dispatched.');

            return self::SUCCESS;
        }

        $limit = max(1, min(1000, (int) $this->option('limit')));
        $rows = GlJournalOutbox::pending()->due()->orderBy('id')->limit($limit)->get();

        foreach ($rows as $row) {
            PostGlEntryJob::dispatch($row->id);
        }

        $this->info('Dispatched '.$rows->count().' FIN-CORE GL entry(ies).');

        return self::SUCCESS;
    }
}

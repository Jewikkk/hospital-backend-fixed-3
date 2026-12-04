<?php

namespace App\Console\Commands;

use App\Jobs\PostGlEntryJob;
use App\Models\GlJournalOutbox;
use Illuminate\Console\Command;

class FinanceRepushCommand extends Command
{
    protected $signature = 'finance:repush {event? : Exact event key, or an INV-/RCPT- document number} {--all : Re-queue every FAILED or REJECTED row}';

    protected $description = 'Re-queue FIN-CORE GL outbox rows after a correction';

    public function handle(): int
    {
        $event = $this->argument('event');

        if (! $event && ! $this->option('all')) {
            $this->error('Provide an event key/document number or use --all.');

            return self::FAILURE;
        }

        $query = GlJournalOutbox::query();
        if ($this->option('all')) {
            $query->whereIn('status', [
                GlJournalOutbox::STATUS_FAILED,
                GlJournalOutbox::STATUS_REJECTED,
            ]);
        } else {
            $query->where(function ($q) use ($event) {
                $q->where('event_key', $event)->orWhere('document_no', $event);
            });
        }

        $rows = $query->get();
        if ($rows->isEmpty()) {
            $this->warn('No matching outbox rows found.');

            return self::SUCCESS;
        }

        foreach ($rows as $row) {
            $row->queueForRetry();
            PostGlEntryJob::dispatch($row->id);
        }

        $this->info('Re-queued '.$rows->count().' FIN-CORE GL entry(ies).');

        return self::SUCCESS;
    }
}

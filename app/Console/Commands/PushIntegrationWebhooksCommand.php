<?php

namespace App\Console\Commands;

use App\Jobs\DeliverIntegrationWebhook;
use App\Models\IntegrationWebhookOutbox;
use Illuminate\Console\Command;

/**
 * Dispatch due signed webhook outbox rows. Schedule every minute alongside
 * `finance:push-gl`. Safe to run repeatedly: SENT/DEAD rows are skipped and
 * FAILED rows only run again once `next_attempt_at` is due.
 */
class PushIntegrationWebhooksCommand extends Command
{
    protected $signature = 'integrations:push-webhooks {--limit=100 : Maximum outbox rows to dispatch per run}';

    protected $description = 'Dispatch due signed partner webhook outbox rows';

    public function handle(): int
    {
        $limit = max(1, (int) $this->option('limit'));

        $rows = IntegrationWebhookOutbox::query()
            ->where(function ($q) {
                $q->where('status', IntegrationWebhookOutbox::STATUS_PENDING)
                    ->orWhere('status', IntegrationWebhookOutbox::STATUS_FAILED);
            })
            ->due()
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $rows->each(fn (IntegrationWebhookOutbox $row) => DeliverIntegrationWebhook::dispatch($row->id));

        $this->info("Dispatched {$rows->count()} webhook outbox row(s).");

        return self::SUCCESS;
    }
}

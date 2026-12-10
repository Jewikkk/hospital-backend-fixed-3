<?php

namespace App\Jobs;

use App\Models\IntegrationWebhookOutbox;
use App\Services\IntegrationWebhookService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Deliver one signed outbound webhook. The outbox row is the source of truth;
 * `send()` updates it (SENT / FAILED + retry / DEAD). Retry scheduling for
 * due rows is also handled by `integrations:push-webhooks`.
 */
class DeliverIntegrationWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public readonly int $outboxId) {}

    public function handle(IntegrationWebhookService $webhooks): void
    {
        $outbox = IntegrationWebhookOutbox::find($this->outboxId);
        if (! $outbox) {
            return;
        }

        $webhooks->send($outbox);
    }
}

<?php

namespace App\Services;

use App\Models\IntegrationEvent;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Idempotency store for partner callbacks.
 *
 * The first response for (partner, key) is remembered and replayed on a retry,
 * so the business change happens exactly once even when the partner resends
 * the same Idempotency-Key after a timeout.
 */
class IntegrationEventService
{
    public function find(string $partner, string $key): ?IntegrationEvent
    {
        if ($key === '') {
            return null;
        }

        return IntegrationEvent::where('partner', $partner)->where('event_key', $key)->first();
    }

    /**
     * @param  array<string,mixed>  $body
     */
    public function remember(
        string $partner,
        string $key,
        ?string $requestId,
        int $status,
        array $body,
    ): IntegrationEvent {
        try {
            return IntegrationEvent::firstOrCreate(
                ['partner' => $partner, 'event_key' => $key],
                [
                    'request_id' => $requestId,
                    'response_status' => $status,
                    'response_body' => $body,
                ]
            );
        } catch (UniqueConstraintViolationException) {
            // A concurrent retry won the race; its saved response is authoritative.
            return IntegrationEvent::where('partner', $partner)->where('event_key', $key)->firstOrFail();
        }
    }
}

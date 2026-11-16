<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Builds and sends the "account created in HIMS" payload to Core HR.
 *
 * This service never throws for 4xx answers — those are terminal (Core HR
 * rejected what we sent; retrying the same payload is pointless and spams
 * their endpoint). Only 5xx / connectivity / timeout raises
 * CoreHrPushException so the queued job retries it.
 *
 * The payload is deliberately password-free: Core HR registers the
 * employee account from identity/org data only and issues its own
 * credentials.
 */
class CoreHrAccountPushService
{
    public function enabled(): bool
    {
        return filter_var(config('corehr.enabled', true), FILTER_VALIDATE_BOOL);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, status: ?int, body: mixed} 5xx/transport throws instead
     */
    public function push(array $payload): array
    {
        if (! $this->enabled()) {
            return ['ok' => false, 'status' => null, 'body' => 'disabled'];
        }

        $baseUrl = rtrim((string) config('corehr.base_url', ''), '/');
        $path = '/'.ltrim((string) config('corehr.push_path', '/api/accounts'), '/');

        if ($baseUrl === '') {
            // Misconfiguration is not the partner's fault and not
            // retryable — surface as a terminal result, not an exception.
            return ['ok' => false, 'status' => null, 'body' => 'COREHR_BASE_URL is not configured'];
        }

        try {
            $response = Http::timeout((int) config('corehr.timeout', 10))
                ->withToken((string) config('corehr.api_key', ''))
                ->acceptJson()
                ->asJson()
                ->post($baseUrl.$path, $payload);
        } catch (ConnectionException $e) {
            throw new CoreHrPushException('Core HR unreachable: '.$e->getMessage(), previous: $e);
        }

        if ($response->serverError()) {
            throw new CoreHrPushException("Core HR answered HTTP {$response->status()}");
        }

        // clientError = 4xx = terminal rejection; anything else under 300 = accepted.
        return [
            'ok' => ! $response->clientError(),
            'status' => $response->status(),
            'body' => $this->decodeBody($response->body()),
        ];
    }

    private function decodeBody(string $body): mixed
    {
        $decoded = json_decode($body, true);

        return $decoded ?? $body;
    }
}

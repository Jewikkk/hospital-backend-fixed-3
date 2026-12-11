<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * The ONLY place that knows the Fleet Management (LOG2) wire format.
 *
 * Every call is from HIMS to their API with the dedicated X-API-Key. No
 * password is ever sent. 4xx answers are terminal (their contract rejected
 * the request), 5xx / transport / timeouts are retryable — callers use that
 * distinction to decide whether a queued job should try again.
 *
 * Field names follow the agreed assumption and live here so a correction to
 * their contract is a one-file change:
 *   GET  /users        -> { data: [...], links: { next }, meta: {...} }
 *   POST /users        -> { id: "...", ... }
 *   PATCH /users/{id}  -> { id: "...", ... }
 */
class FleetApiService
{
    public function enabled(): bool
    {
        return filter_var(config('fleet.enabled', true), FILTER_VALIDATE_BOOL);
    }

    public function configured(): bool
    {
        return $this->baseUrl() !== '' && (string) config('fleet.api_key', '') !== '';
    }

    /**
     * Pull the full staff roster, following pagination links when present.
     *
     * @return array<int, array<string,mixed>>
     */
    public function fetchUsers(): array
    {
        $url = $this->baseUrl().'/users';
        $users = [];
        $seen = [];

        // A runaway `next` link must not hang an admin button or a cron job.
        for ($page = 0; $page < 50; $page++) {
            if (isset($seen[$url])) {
                throw new FleetApiException('Fleet Management pagination loop detected.', terminal: true);
            }
            $seen[$url] = true;

            $body = $this->request('get', $url);
            $rows = $body['data'] ?? $body;

            if (! is_array($rows)) {
                throw new FleetApiException('Unexpected /users response (no data array).', terminal: true);
            }

            foreach ($rows as $row) {
                if (is_array($row)) {
                    $users[] = $row;
                }
            }

            $next = $this->nextUrl($body);
            if ($next === null) {
                break;
            }
            $url = $next;
        }

        return $users;
    }

    /**
     * Pull pending (or all) account-creation requests LOG2 has queued for
     * administration. Same base URL + key.
     *
     * @return array<int, array<string,mixed>>
     */
    public function fetchAccountRequests(string $status = 'pending'): array
    {
        // Reuse the /users pagination logic by hand for the queue path.
        $url = $this->baseUrl().'/account-requests';
        $query = $status === 'all' ? ['status' => 'all'] : ['status' => $status];
        $rows = [];
        $seen = [];

        for ($page = 0; $page < 50; $page++) {
            if (isset($seen[$url])) {
                throw new FleetApiException('Fleet Management pagination loop detected.', terminal: true);
            }
            $seen[$url] = true;

            $body = $this->request('get', $url, $query);
            $data = $body['data'] ?? $body;
            if (! is_array($data)) {
                throw new FleetApiException('Unexpected /account-requests response (no data array).', terminal: true);
            }
            foreach ($data as $row) {
                if (is_array($row)) {
                    $rows[] = $row;
                }
            }

            $next = $this->nextUrl($body);
            if ($next === null) {
                break;
            }
            $url = $next;
            $query = [];
        }

        return $rows;
    }

    /** Reject a queued account request in LOG2. */
    public function rejectAccountRequest(string $requestNumber, string $reason, string $reviewedByName): array
    {
        $number = rawurlencode($requestNumber);

        return $this->request('patch', $this->baseUrl().'/account-requests/'.$number.'/reject', [
            'rejection_reason' => $reason,
            'reviewed_by_name' => $reviewedByName,
        ]);
    }

    /** @param  array<string,mixed>  $payload */
    public function createUser(array $payload): array
    {
        return $this->request('post', $this->baseUrl().'/users', $payload);
    }

    /** @param  array<string,mixed>  $payload */
    public function updateUser(string $externalId, array $payload): array
    {
        $id = rawurlencode($externalId);

        return $this->request('patch', $this->baseUrl().'/users/'.$id, $payload);
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('fleet.base_url', ''), '/');
    }

    /**
     * @return array<string,mixed>
     */
    private function request(string $method, string $url, array $payload = []): array
    {
        if (! $this->configured()) {
            throw new FleetApiException(
                'Fleet Management sync is not configured (FLEET_BASE_URL / FLEET_API_KEY are empty).',
                terminal: true
            );
        }

        try {
            $pending = Http::withHeaders([
                'X-API-Key' => (string) config('fleet.api_key', ''),
            ])->acceptJson()->asJson()->timeout((int) config('fleet.timeout', 10));

            /** @var Response $response */
            $response = $pending->{$method}($url, $payload);
        } catch (ConnectionException $e) {
            throw new FleetApiException('Fleet Management unreachable: '.$e->getMessage(), previous: $e);
        }

        if ($response->serverError()) {
            throw new FleetApiException("Fleet Management answered HTTP {$response->status()}", status: $response->status());
        }

        if ($response->clientError()) {
            throw new FleetApiException(
                "Fleet Management rejected the request — HTTP {$response->status()}",
                terminal: true,
                status: $response->status()
            );
        }

        if ($response->failed()) {
            throw new FleetApiException("Fleet Management answered HTTP {$response->status()}", status: $response->status());
        }

        $decoded = json_decode($response->body(), true);

        return is_array($decoded) ? $decoded : [];
    }

    /** @param  array<string,mixed>  $body */
    private function nextUrl(array $body): ?string
    {
        $links = $body['links'] ?? null;
        $next = is_array($links) ? ($links['next'] ?? null) : ($body['next'] ?? null);
        if (! is_string($next) || $next === '') {
            return null;
        }

        // An absolute URL is used verbatim (it may carry a cursor/token).
        // A relative path is resolved against the configured base URL.
        if (str_starts_with($next, 'http://') || str_starts_with($next, 'https://')) {
            return $next;
        }

        return $this->baseUrl().'/'.ltrim($next, '/');
    }
}

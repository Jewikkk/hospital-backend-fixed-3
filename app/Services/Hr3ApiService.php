<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * The ONLY place that knows the HR3 (Performance & Development) wire format.
 *
 * Every call is from HIMS to their API with the dedicated X-API-Key. No
 * password is ever sent. 4xx answers are terminal (their contract rejected
 * the request), 5xx / transport / timeouts are retryable — callers use that
 * distinction to decide whether a queued job should try again.
 *
 * Field names follow the contract HR3 confirmed (2026-12):
 *   GET   /users?role=administrator -> { data: [...] } (no pagination today)
 *   POST  /users                    -> { external_id, id, data: { external_id } }
 *   PATCH /users/{external_id}      -> { external_id, ... }
 * Their POST is idempotent on sas_user_id (200 existing / 201 new).
 */
class Hr3ApiService
{
    public function enabled(): bool
    {
        return filter_var(config('hr3.enabled', true), FILTER_VALIDATE_BOOL);
    }

    public function configured(): bool
    {
        return $this->baseUrl() !== '' && (string) config('hr3.api_key', '') !== '';
    }

    /**
     * Pull HR3 administrator accounts (phase 1 scope). HR3 currently
     * returns every matching record in one `{data:[...]}` response with
     * no pagination links; follow a `next` link defensively if they add
     * pagination when staff sync starts.
     *
     * @return array<int, array<string,mixed>>
     */
    public function fetchUsers(): array
    {
        $url = $this->baseUrl().'/users';
        $query = ['role' => 'administrator'];
        $users = [];
        $seen = [];

        // A runaway `next` link must not hang an admin button or a cron job.
        for ($page = 0; $page < 50; $page++) {
            if (isset($seen[$url])) {
                throw new Hr3ApiException('HR3 pagination loop detected.', terminal: true);
            }
            $seen[$url] = true;

            $body = $this->request('get', $url, $query);
            $rows = $body['data'] ?? $body;

            if (! is_array($rows)) {
                throw new Hr3ApiException('Unexpected /users response (no data array).', terminal: true);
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
            $query = [];
        }

        return $users;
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
        return rtrim((string) config('hr3.base_url', ''), '/');
    }

    /**
     * @return array<string,mixed>
     */
    private function request(string $method, string $url, array $payload = []): array
    {
        if (! $this->configured()) {
            throw new Hr3ApiException(
                'HR3 sync is not configured (HR3_BASE_URL / HR3_API_KEY are empty).',
                terminal: true
            );
        }

        try {
            $pending = Http::withHeaders([
                'X-API-Key' => (string) config('hr3.api_key', ''),
            ])->acceptJson()->asJson()->timeout((int) config('hr3.timeout', 10));

            /** @var Response $response */
            $response = $pending->{$method}($url, $payload);
        } catch (ConnectionException $e) {
            throw new Hr3ApiException('HR3 unreachable: '.$e->getMessage(), previous: $e);
        }

        if ($response->serverError()) {
            throw new Hr3ApiException("HR3 answered HTTP {$response->status()}", status: $response->status());
        }

        if ($response->clientError()) {
            throw new Hr3ApiException(
                "HR3 rejected the request — HTTP {$response->status()}",
                terminal: true,
                status: $response->status()
            );
        }

        if ($response->failed()) {
            throw new Hr3ApiException("HR3 answered HTTP {$response->status()}", status: $response->status());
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

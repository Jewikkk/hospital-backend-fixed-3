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

            $body = $this->request('get', $url, []);
            $rows = $body['data'] ?? $body;

            if (! is_array($rows)) {
                throw new FleetApiException('Unexpected /users response (no data array).', terminal: true);
            }

            foreach ($rows as $row) {
                if (is_array($row)) {
                    $users[] = $row;
                }
            }

            $next = $this->nextUrl($body, $url);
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
        // The filter lives in the URL itself so pagination resolution can
        // preserve the complete current query across pages.
        $query = $status === 'all' ? ['status' => 'all'] : ['status' => $status];
        $url = $this->baseUrl().'/account-requests?'.http_build_query($query);
        $rows = [];
        $seen = [];

        for ($page = 0; $page < 50; $page++) {
            if (isset($seen[$url])) {
                throw new FleetApiException('Fleet Management pagination loop detected.', terminal: true);
            }
            $seen[$url] = true;

            $body = $this->request('get', $url, []);
            $data = $body['data'] ?? $body;
            if (! is_array($data)) {
                throw new FleetApiException('Unexpected /account-requests response (no data array).', terminal: true);
            }
            foreach ($data as $row) {
                if (is_array($row)) {
                    $rows[] = $row;
                }
            }

            $next = $this->nextUrl($body, $url);
            if ($next === null) {
                break;
            }
            $url = $next;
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

        // Defense in depth: the X-API-Key is only ever attached to requests
        // for the configured Fleet origin — never to an off-origin URL that
        // a pagination link (or a future caller) might supply.
        $this->assertTrustedOrigin($url);

        try {
            $pending = Http::withHeaders([
                'X-API-Key' => (string) config('fleet.api_key', ''),
            ])
                // Never auto-follow redirects: a 3xx must not forward the
                // API key (or the payload) to another origin.
                ->withOptions(['allow_redirects' => false])
                ->acceptJson()->asJson()->timeout((int) config('fleet.timeout', 10));

            /** @var Response $response */
            $response = $pending->{$method}($url, $payload);
        } catch (ConnectionException $e) {
            throw new FleetApiException('Fleet Management unreachable: '.$e->getMessage(), previous: $e);
        }

        if ($response->status() >= 300 && $response->status() < 400) {
            throw new FleetApiException(
                "Fleet Management answered HTTP {$response->status()} (redirect refused)",
                terminal: true,
                status: $response->status()
            );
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

    /**
     * Resolve a pagination `links.next` value against the URL that produced
     * it, preserving the complete current query (e.g. `status=pending`
     * survives onto page 2 even when the server's next link only carries
     * `page=2`).
     *
     * The resolved URL must stay on the configured Fleet origin (scheme,
     * host and port of `fleet.base_url`) — an off-origin next link is
     * refused terminally instead of being followed with our X-API-Key
     * attached.
     *
     * @param  array<string,mixed>  $body
     */
    private function nextUrl(array $body, string $currentUrl): ?string
    {
        $links = $body['links'] ?? null;
        $next = is_array($links) ? ($links['next'] ?? null) : ($body['next'] ?? null);
        if (! is_string($next) || trim($next) === '') {
            return null;
        }
        $next = trim($next);

        $current = parse_url($currentUrl);
        if ($current === false || ! isset($current['scheme'], $current['host'], $current['path'])) {
            throw new FleetApiException('Fleet Management pagination URL is malformed.', terminal: true);
        }

        if (str_starts_with($next, '//')) {
            // Protocol-relative: pin it to the configured scheme, then let
            // the trusted-origin check below judge the host.
            $next = $current['scheme'].':'.$next;
        }

        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $next) === 1) {
            $resolved = parse_url($next);
            if ($resolved === false || ! isset($resolved['path'])) {
                throw new FleetApiException('Fleet Management pagination link is malformed.', terminal: true);
            }
            $path = $resolved['path'];
            $query = $resolved['query'] ?? '';
        } elseif (str_starts_with($next, '?')) {
            $path = $current['path'];
            $query = substr($next, 1);
        } elseif (str_starts_with($next, '/')) {
            $parts = parse_url($next);
            $path = $parts['path'] ?? '/';
            $query = $parts['query'] ?? '';
        } else {
            $parts = parse_url($next);
            $dir = substr($current['path'], 0, strrpos($current['path'], '/') + 1);
            $path = $dir.($parts['path'] ?? '');
            $query = $parts['query'] ?? '';
        }

        // Preserve the complete pagination query: parameters already on the
        // current URL (status filter, per_page, ...) carry over unless the
        // next link explicitly replaces them.
        $merged = [];
        parse_str((string) ($current['query'] ?? ''), $merged);
        $nextQuery = [];
        parse_str($query, $nextQuery);
        $merged = array_merge($merged, $nextQuery);

        $candidate = $current['scheme'].'://'.$current['host']
            .(isset($current['port']) ? ':'.$current['port'] : '')
            .$path.($merged !== [] ? '?'.http_build_query($merged) : '');

        // For absolute next links the candidate above was rebuilt from the
        // *current* origin — verify the server-supplied destination itself
        // matches the trusted origin before following it. Relative values
        // resolve onto the current origin by construction.
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $next) === 1) {
            $this->assertTrustedOrigin($next);
            $candidate = $next;
            // Still carry over current parameters the link omitted.
            $candidateQuery = [];
            parse_str((string) (parse_url($candidate)['query'] ?? ''), $candidateQuery);
            $merged = array_merge($merged, $candidateQuery);
            $c = parse_url($candidate);
            $candidate = ($c['scheme'] ?? $current['scheme']).'://'.($c['host'] ?? $current['host'])
                .(isset($c['port']) ? ':'.$c['port'] : '')
                .($c['path'] ?? $path)
                .($merged !== [] ? '?'.http_build_query($merged) : '');
        }

        $this->assertTrustedOrigin($candidate);

        return $candidate;
    }

    /**
     * The trusted Fleet origin derived from the configured base URL.
     *
     * @return array{scheme: string, host: string, port: int}
     */
    private function trustedOrigin(): array
    {
        $parts = parse_url($this->baseUrl());
        $scheme = strtolower((string) ($parts['scheme'] ?? 'https'));

        return [
            'scheme' => $scheme,
            'host' => strtolower((string) ($parts['host'] ?? '')),
            'port' => (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80)),
        ];
    }

    /**
     * Refuse any URL that is not exactly on the configured Fleet origin
     * (scheme + host + effective port, no userinfo). This is what stops a
     * hostile or buggy pagination link / redirect target from receiving
     * our X-API-Key.
     */
    private function assertTrustedOrigin(string $url): void
    {
        $parts = parse_url($url);
        $trusted = $this->trustedOrigin();

        $trustedHost = $trusted['host'];
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));

        if ($trustedHost === '' || isset($parts['user']) || isset($parts['pass'])
            || $scheme !== $trusted['scheme'] || $host !== $trusted['host'] || $port !== $trusted['port']) {
            throw new FleetApiException(
                'Fleet Management URL points outside the configured Fleet origin — refused.',
                terminal: true
            );
        }
    }
}

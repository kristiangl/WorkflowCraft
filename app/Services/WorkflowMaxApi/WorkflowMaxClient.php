<?php

namespace App\Services\WorkflowMaxApi;

use App\Models\WorkflowMaxConnection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * Talks to the WorkflowMax API v2 for one organisation's connection: OAuth sign-in, token refresh and paged reads,
 * kept under WorkflowMax's limit of 60 requests a minute. See docs/development/workflowmax-api.md.
 */
class WorkflowMaxClient
{
    public const AUTHORIZE_URL = 'https://oauth.workflowmax.com/oauth/authorize';

    public const TOKEN_URL = 'https://oauth.workflowmax.com/oauth/token';

    public const API_URL = 'https://api.workflowmax.com/v2/';

    public const SCOPES = 'openid email profile workflowmax offline_access';

    /** Stay a little under 60 a minute so other tools on the same app aren't starved. */
    private const PER_MINUTE = 55;

    public function __construct(private WorkflowMaxConnection $connection) {}

    public static function redirectUri(): string
    {
        return route('setup.workflowmax.callback');
    }

    public function authorizeUrl(string $state): string
    {
        return self::AUTHORIZE_URL.'?'.http_build_query([
            'response_type' => 'code', 'client_id' => $this->connection->client_id, 'redirect_uri' => self::redirectUri(),
            'scope' => self::SCOPES, 'state' => $state, 'prompt' => 'consent',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** Swap the code WorkflowMax sent back for tokens, and record which WorkflowMax organisation they open. */
    public function exchange(string $code, ?int $userId): void
    {
        $this->storeTokens($this->token([
            'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::redirectUri(),
        ]));
        $this->connection->connected_by = $userId;
        $this->connection->connected_at = now();
        $me = $this->get('me');
        $this->connection->account_name = mb_substr((string) ($me['Organization']['Name'] ?? $me['organization']['name'] ?? ''), 0, 255) ?: null;
        $this->connection->save();
    }

    /** @return array<string, mixed> */
    public function get(string $path, array $query = []): array
    {
        $response = $this->send($path, $query);
        $json = $response->json();
        if (! is_array($json)) {
            throw new WorkflowMaxApiException('WorkflowMax sent a response that could not be read.');
        }

        return $json;
    }

    /**
     * Every row of a list endpoint, page by page.
     *
     * @return \Generator<int, array<string, mixed>>
     */
    public function each(string $path, array $query = [], string $sizeParameter = 'pageSize', int $size = 1000): \Generator
    {
        $page = 1;
        $seen = 0;
        do {
            $json = $this->get($path, $query + ['page' => $page, $sizeParameter => $size]);
            $rows = $json['data'] ?? [];
            if (! is_array($rows)) {
                throw new WorkflowMaxApiException("WorkflowMax sent an unexpected list for {$path}.");
            }
            foreach ($rows as $row) {
                yield $row;
            }
            $seen += count($rows);
            $total = (int) ($json['total'] ?? $json['meta']['pagination']['total'] ?? 0);
            $pages = (int) ($json['meta']['pagination']['total_pages'] ?? 0);
            $page++;
            $more = $rows !== [] && ($pages ? $page <= $pages : ($total ? $seen < $total : count($rows) >= $size));
        } while ($more);
    }

    private function send(string $path, array $query, bool $retried = false, int $attempt = 0): Response
    {
        $this->freshToken();
        $this->throttle();
        try {
            $response = Http::acceptJson()->timeout(60)->withToken($this->connection->access_token)
                ->withHeaders(['account-id' => $this->connection->account_id])
                ->get(self::API_URL.ltrim($path, '/'), $query);
        } catch (ConnectionException) {
            throw new WorkflowMaxApiException('WorkflowMax could not be reached. Check this server can open https://api.workflowmax.com.');
        }

        if ($response->status() === 429 && $attempt < 5) {
            Sleep::for(min(120, max(1, (int) $response->header('Retry-After') ?: 30)))->seconds();

            return $this->send($path, $query, $retried, $attempt + 1);
        }
        if ($response->status() === 401 && ! $retried) {
            $this->refresh();

            return $this->send($path, $query, true, $attempt);
        }
        if ($response->failed()) {
            throw new WorkflowMaxApiException(match (true) {
                $response->status() === 401 => 'WorkflowMax no longer accepts this connection. Connect again.',
                $response->status() === 403 => 'WorkflowMax refused access. The connecting person needs the “Authorize 3rd Party Full Access” privilege.',
                default => "WorkflowMax answered with error {$response->status()} for {$path}.",
            }, $response->status());
        }

        return $response;
    }

    private function freshToken(): void
    {
        if (! $this->connection->refresh_token || ! $this->connection->account_id) {
            throw new WorkflowMaxApiException('Connect to WorkflowMax first.');
        }
        if (! $this->connection->access_token || ! $this->connection->expires_at || $this->connection->expires_at->subMinutes(2)->isPast()) {
            $this->refresh();
        }
    }

    private function refresh(): void
    {
        $this->storeTokens($this->token([
            'grant_type' => 'refresh_token', 'refresh_token' => $this->connection->refresh_token, 'scope' => self::SCOPES,
        ]));
        $this->connection->save();
    }

    /** @return array<string, mixed> */
    private function token(array $fields): array
    {
        try {
            $response = Http::asForm()->acceptJson()->timeout(30)->post(self::TOKEN_URL, $fields + [
                'client_id' => $this->connection->client_id, 'client_secret' => $this->connection->client_secret,
            ]);
        } catch (ConnectionException) {
            throw new WorkflowMaxApiException('WorkflowMax sign-in could not be reached. Check this server can open https://oauth.workflowmax.com.');
        }
        $json = $response->json();
        if ($response->failed() || ! is_array($json) || empty($json['access_token'])) {
            $reason = is_array($json) ? (string) ($json['error_description'] ?? $json['error'] ?? '') : '';
            throw new WorkflowMaxApiException('WorkflowMax did not accept the sign-in'.($reason !== '' ? ': '.mb_substr($reason, 0, 200) : '.').' Check the Client ID and Secret, then connect again.');
        }

        return $json;
    }

    private function storeTokens(array $json): void
    {
        $this->connection->access_token = (string) $json['access_token'];
        if (! empty($json['refresh_token'])) {
            $this->connection->refresh_token = (string) $json['refresh_token'];
            $this->connection->refresh_expires_at = now()->addDays(60);
        }
        $this->connection->expires_at = now()->addSeconds(max(60, (int) ($json['expires_in'] ?? 1800)));
        $account = self::organisationId((string) $json['access_token']);
        if ($account === null && $this->connection->account_id === null) {
            throw new WorkflowMaxApiException('WorkflowMax signed in but didn’t say which organisation to open. Connect again and choose your organisation. (Token fields: '.implode(', ', self::claimNames((string) $json['access_token'])).')');
        }
        $this->connection->account_id = $account ?? $this->connection->account_id;
    }

    /** The organisation ID in the access token, which WorkflowMax expects back in the account-id header. */
    public static function organisationId(string $jwt): ?string
    {
        $parts = explode('.', $jwt);
        $payload = count($parts) === 3 ? json_decode((string) base64_decode(strtr($parts[1], '-_', '+/'), true), true) : null;
        if (! is_array($payload)) {
            return null;
        }
        foreach ($payload as $claim => $value) {
            if (! preg_match('/^(org|organi[sz]ation)[_-]?(id|ids|uuid)?$/i', (string) $claim) && ! preg_match('/^(account|tenant)[_-]?(id|uuid)$/i', (string) $claim)) {
                continue;
            }
            $value = is_array($value) ? reset($value) : $value;
            if (is_string($value) || is_int($value)) {
                $value = (string) $value;
                if (preg_match('/^[A-Za-z0-9-]{1,100}$/', $value)) {
                    return $value;
                }
            }
        }

        return null;
    }

    /** @return list<string> the claim names in a token, without their values, for error messages */
    private static function claimNames(string $jwt): array
    {
        $parts = explode('.', $jwt);
        $payload = count($parts) === 3 ? json_decode((string) base64_decode(strtr($parts[1], '-_', '+/'), true), true) : null;

        return is_array($payload) ? array_map('strval', array_keys($payload)) : ['not a JWT'];
    }

    /**
     * Seconds until the next request fits under the rate limit. Request times are kept in the cache, because an import
     * downloads over many short web requests and the limit counts all of them.
     */
    public function waitSeconds(): int
    {
        $now = microtime(true);
        $sent = array_values(array_filter(Cache::get($this->throttleKey(), []), fn ($at) => $at > $now - 60));

        return count($sent) >= self::PER_MINUTE ? max(1, (int) ceil($sent[count($sent) - self::PER_MINUTE] + 60 - $now)) : 0;
    }

    private function throttle(): void
    {
        if ($wait = $this->waitSeconds()) {
            Sleep::for($wait)->seconds();
        }
        $now = microtime(true);
        $sent = array_values(array_filter(Cache::get($this->throttleKey(), []), fn ($at) => $at > $now - 60));
        $sent[] = $now;
        Cache::put($this->throttleKey(), $sent, 120);
    }

    private function throttleKey(): string
    {
        return 'workflowmax-api-sent:'.$this->connection->organisation_id;
    }
}

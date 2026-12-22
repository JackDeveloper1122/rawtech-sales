<?php

namespace App\Services\Zendesk;

use App\Models\Integration;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/** Zendesk Chat API: OAuth (authorization code) and reading chats. */
class ZendeskClient
{
    public function authorizeUrl(Integration $integration): string
    {
        $state = Str::random(40);
        $integration->update(['oauth_state' => $state]);

        return $integration->baseUrl().'/oauth2/chat/authorizations/new?'.http_build_query([
            'response_type' => 'code',
            'client_id' => $integration->client_id,
            'redirect_uri' => $integration->redirect_uri,
            'scope' => 'read',
            'subdomain' => $integration->subdomain,
            'state' => $state,
        ]);
    }

    /** Swap the code Zendesk sent back for an access token. */
    public function exchangeCode(Integration $integration, string $code): void
    {
        $res = Http::asForm()->timeout(30)->post($integration->baseUrl().'/oauth2/chat/token', [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'client_id' => $integration->client_id,
            'client_secret' => $integration->client_secret,
            'redirect_uri' => $integration->redirect_uri,
            'scope' => 'read',
        ]);

        if (! $res->successful() || ! $res->json('access_token')) {
            throw new RuntimeException('Zendesk refused the connection: '.($res->json('error_description') ?? $res->json('error') ?? 'HTTP '.$res->status()));
        }

        $integration->update([
            'access_token' => $res->json('access_token'),
            'refresh_token' => $res->json('refresh_token'),
            'oauth_state' => null,
            'status' => 'connected',
            'last_error' => null,
        ]);
    }

    /**
     * One page of chats inside a date window: ['ids' => [...], 'next' => ?string, 'count' => int].
     * Zendesk caps each search at 10,000 results, so the importer walks back through time in windows.
     */
    public function searchWindow(Integration $integration, string $from, string $to, ?string $nextUrl = null): array
    {
        $url = $nextUrl ?: $integration->baseUrl().'/api/v2/chat/chats/search?'.http_build_query(['q' => "timestamp:[{$from} TO {$to}]"]);
        $this->guardUrl($integration, $url);

        $res = $this->http($integration)->get($url);
        $this->check($res, $integration);

        return [
            'ids' => collect($res->json('results', []))->pluck('id')->filter()->values()->all(),
            'next' => $res->json('next_url') ?: null,
            'count' => (int) $res->json('count', 0),
        ];
    }

    /** Full chats (with transcript) for up to 50 ids. */
    public function chats(Integration $integration, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $res = $this->http($integration)->get($integration->baseUrl().'/api/v2/chat/chats', ['ids' => implode(',', $ids)]);
        $this->check($res, $integration);

        // Zendesk returns {"docs": {"<id>": {...}}} for ids=…
        $docs = $res->json('docs') ?? $res->json('chats') ?? [];

        return array_values(array_filter($docs, 'is_array'));
    }

    private function http(Integration $integration): PendingRequest
    {
        return Http::withToken($integration->access_token)->acceptJson()->timeout(40)
            // Retry only network blips and Zendesk 5xx/429, never auth errors.
            ->retry(2, 1500, fn ($e) => $e instanceof ConnectionException
                || ($e instanceof RequestException && ($e->response->serverError() || $e->response->status() === 429)), throw: false);
    }

    private function check($res, Integration $integration): void
    {
        if ($res->status() === 401) {
            $integration->update(['status' => 'error', 'last_error' => 'Zendesk token expired or was revoked. Connect again.']);
            throw new RuntimeException('Zendesk token expired or was revoked. Connect again.');
        }
        if (! $res->successful()) {
            throw new RuntimeException('Zendesk API error: HTTP '.$res->status());
        }
    }

    /** Only ever follow pagination links back to the same Zendesk account. */
    private function guardUrl(Integration $integration, string $url): void
    {
        if (! str_starts_with($url, $integration->baseUrl().'/api/v2/chat/')) {
            throw new RuntimeException('Unexpected Zendesk pagination URL.');
        }
    }
}

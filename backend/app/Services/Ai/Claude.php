<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Minimal Claude Messages API client that returns parsed JSON. */
class Claude
{
    public function ready(): bool
    {
        return filled(config('services.anthropic.key'));
    }

    /** Ask for a JSON answer. Throws if the API fails or the reply isn't valid JSON. */
    public function json(string $model, string $system, string $user, int $maxTokens = 2000): array
    {
        if (! $this->ready()) {
            throw new RuntimeException('Add the Anthropic API key (repo secret ANTHROPIC_API_KEY) to turn on chat reading.');
        }

        $res = Http::withHeaders([
            'x-api-key' => config('services.anthropic.key'),
            'anthropic-version' => '2023-06-01',
        ])->acceptJson()->timeout(90)
            ->retry(2, 2000, fn ($e) => $e instanceof \Illuminate\Http\Client\ConnectionException
                || ($e instanceof \Illuminate\Http\Client\RequestException && in_array($e->response->status(), [429, 500, 502, 503, 529], true)), throw: false)
            ->post('https://api.anthropic.com/v1/messages', [
                'model' => $model,
                'max_tokens' => $maxTokens,
                'system' => $system,
                'messages' => [['role' => 'user', 'content' => $user]],
            ]);

        if (! $res->successful()) {
            $msg = $res->json('error.message') ?? 'HTTP '.$res->status();
            throw new RuntimeException('Claude API error: '.$msg);
        }

        $text = collect($res->json('content', []))->where('type', 'text')->pluck('text')->implode('');

        return self::parseJson($text);
    }

    /** Pull the JSON object out of a reply (tolerates ```json fences or a sentence around it). */
    public static function parseJson(string $text): array
    {
        $text = trim($text);
        $text = preg_replace('/^```(?:json)?\s*|\s*```$/', '', $text);
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        $data = ($start !== false && $end !== false) ? json_decode(substr($text, $start, $end - $start + 1), true) : null;
        if (! is_array($data)) {
            throw new RuntimeException('Claude did not return valid JSON.');
        }

        return $data;
    }
}

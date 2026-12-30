<?php

namespace App\Services\Ai;

use App\Models\AiUsage;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * One way to call whichever model provider is set up (Claude, or a free Gemini key for testing).
 * Logs tokens and cost for the budget guard.
 */
class ChatModel
{
    /** anthropic, gemini or null when no key is set / AI is switched off. */
    public function provider(): ?string
    {
        $setting = config('services.ai.provider', 'auto');
        $hasClaude = filled(config('services.anthropic.key'));
        $hasGemini = filled(config('services.gemini.key'));

        return match ($setting) {
            'off' => null,
            'anthropic' => $hasClaude ? 'anthropic' : null,
            'gemini' => $hasGemini ? 'gemini' : null,
            default => $hasClaude ? 'anthropic' : ($hasGemini ? 'gemini' : null),
        };
    }

    /** Model name for a tier ('chat' everyday, 'smart' for pricing and closing). */
    public function model(string $tier): ?string
    {
        $provider = $this->provider();

        return $provider ? config("services.{$provider}.{$tier}_model") : null;
    }

    /**
     * @param  string  $system  stable instructions (cached by Claude between turns)
     * @param  array<int, array{role:string, content:string}>  $messages  user/assistant turns
     * @return array{text:string, model:string, provider:string}
     */
    public function complete(string $tier, string $system, array $messages, int $maxTokens = 700, ?int $conversationId = null): array
    {
        $provider = $this->provider() ?? throw new RuntimeException('No AI provider is set up.');
        $model = $this->model($tier);

        [$text, $in, $cached, $out] = $provider === 'anthropic'
            ? $this->anthropic($model, $system, $messages, $maxTokens)
            : $this->gemini($model, $system, $messages, $maxTokens);

        AiUsage::create([
            'conversation_id' => $conversationId,
            'provider' => $provider,
            'model' => $model,
            'input_tokens' => $in,
            'cached_tokens' => $cached,
            'output_tokens' => $out,
            'cost_micros' => self::costMicros($provider, $model, $in, $cached, $out),
            'created_at' => now(),
        ]);

        return ['text' => $text, 'model' => $model, 'provider' => $provider];
    }

    public static function costMicros(string $provider, string $model, int $in, int $cached, int $out): int
    {
        if ($provider === 'gemini') {
            return 0; // free test key
        }
        $prices = config('services.ai.prices');
        [$pIn, $pCached, $pOut] = $prices[$model] ?? ($provider === 'gemini' ? $prices['gemini'] : $prices['claude-sonnet-5-5']);

        // price per million tokens * tokens = micro-dollars
        return (int) round($in * $pIn + $cached * $pCached + $out * $pOut);
    }

    private function retryable(): \Closure
    {
        return fn ($e) => $e instanceof ConnectionException
            || ($e instanceof RequestException && in_array($e->response->status(), [429, 500, 502, 503, 529], true));
    }

    /** @return array{0:string,1:int,2:int,3:int} */
    private function anthropic(string $model, string $system, array $messages, int $maxTokens): array
    {
        $res = Http::withHeaders([
            'x-api-key' => config('services.anthropic.key'),
            'anthropic-version' => '2023-06-01',
        ])->acceptJson()->timeout(45)->retry(2, 1500, $this->retryable(), throw: false)
            ->post('https://api.anthropic.com/v1/messages', [
                'model' => $model,
                'max_tokens' => $maxTokens,
                // The system prompt (brand, plans, playbook) is the same every turn, so cache it.
                'system' => [['type' => 'text', 'text' => $system, 'cache_control' => ['type' => 'ephemeral']]],
                'messages' => $messages,
            ]);

        if (! $res->successful()) {
            throw new RuntimeException('Claude API error: '.($res->json('error.message') ?? 'HTTP '.$res->status()));
        }

        $text = collect($res->json('content', []))->where('type', 'text')->pluck('text')->implode('');
        $u = $res->json('usage', []);

        return [
            $text,
            (int) ($u['input_tokens'] ?? 0) + (int) ($u['cache_creation_input_tokens'] ?? 0),
            (int) ($u['cache_read_input_tokens'] ?? 0),
            (int) ($u['output_tokens'] ?? 0),
        ];
    }

    /** @return array{0:string,1:int,2:int,3:int} */
    private function gemini(string $model, string $system, array $messages, int $maxTokens): array
    {
        $contents = array_map(fn ($m) => [
            'role' => $m['role'] === 'assistant' ? 'model' : 'user',
            'parts' => [['text' => $m['content']]],
        ], $messages);

        $send = fn (?array $thinking) => Http::withHeaders(['x-goog-api-key' => config('services.gemini.key')])
            ->acceptJson()->connectTimeout(8)->timeout(25)->retry(1, 1000, fn ($e) => $e instanceof RequestException && in_array($e->response->status(), [429, 500, 503], true), throw: false)
            ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                'systemInstruction' => ['parts' => [['text' => $system]]],
                'contents' => $contents,
                'generationConfig' => array_filter([
                    // Room for any hidden "thinking" plus the reply itself.
                    'maxOutputTokens' => max(4096, $maxTokens * 4),
                    'responseMimeType' => 'application/json',
                    'temperature' => 0.7,
                    // Chat replies don't need thinking: it's slower and eats the reply budget.
                    'thinkingConfig' => $thinking,
                ]),
            ]);

        // Older models switch thinking off with a budget of 0, newer ones use the lowest level; try in that order.
        $res = null;
        foreach ([['thinkingBudget' => 0], ['thinkingLevel' => 'minimal'], ['thinkingLevel' => 'low'], null] as $thinking) {
            $res = $send($thinking);
            if ($res->status() !== 400) { // 400 = this model doesn't accept that thinking setting; try the next
                break;
            }
        }

        if (! $res->successful()) {
            throw new RuntimeException('Gemini API error: '.($res->json('error.message') ?? 'HTTP '.$res->status()));
        }

        // Skip hidden thought parts; keep only the answer.
        $text = collect($res->json('candidates.0.content.parts', []))->reject(fn ($p) => ! empty($p['thought']))->pluck('text')->implode('');
        $u = $res->json('usageMetadata', []);
        $thoughts = (int) ($u['thoughtsTokenCount'] ?? 0);
        $cached = (int) ($u['cachedContentTokenCount'] ?? 0);

        if (trim($text) === '') {
            throw new RuntimeException('Gemini returned an empty reply ('.($res->json('candidates.0.finishReason') ?? 'unknown').').');
        }

        return [$text, max(0, (int) ($u['promptTokenCount'] ?? 0) - $cached), $cached, (int) ($u['candidatesTokenCount'] ?? 0) + $thoughts];
    }
}

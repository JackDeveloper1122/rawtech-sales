<?php

namespace App\Services\Ai;

use App\Models\AiUsage;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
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
    /** The shape of a sales reply. With Claude it's enforced (forced tool call), so the reply is always readable JSON. */
    public const REPLY_SCHEMA = [
        'type' => 'object',
        'properties' => [
            'think' => ['type' => 'string', 'description' => 'Private notes, never shown. Under 60 words.'],
            'messages' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'One or two chat bubbles to send.'],
            'lead' => ['type' => 'object', 'properties' => ['need' => ['type' => 'string'], 'stage' => ['type' => 'string'], 'budget' => ['type' => 'string']]],
            'contact' => ['type' => 'object', 'properties' => ['name' => ['type' => ['string', 'null']], 'email' => ['type' => ['string', 'null']], 'phone' => ['type' => ['string', 'null']]]],
            'score' => ['type' => 'integer'],
            'handoff' => ['type' => ['object', 'null'], 'properties' => ['reason' => ['type' => 'string'], 'note' => ['type' => 'string'], 'amount' => ['type' => ['number', 'null']], 'plan' => ['type' => ['string', 'null']]]],
        ],
        'required' => ['messages'],
    ];

    public function complete(string $tier, string $system, array $messages, int $maxTokens = 700, ?int $conversationId = null, ?array $schema = null): array
    {
        $provider = $this->provider() ?? throw new RuntimeException('No AI provider is set up.');
        $model = $this->model($tier);

        [$text, $in, $cached, $out] = $provider === 'anthropic'
            ? $this->anthropic($model, $system, $messages, $maxTokens, $schema)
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
    private function anthropic(string $model, string $system, array $messages, int $maxTokens, ?array $schema = null): array
    {
        $body = [
            'model' => $model,
            'max_tokens' => $maxTokens,
            // The system prompt (brand, plans, playbook) is the same every turn, so cache it.
            'system' => [['type' => 'text', 'text' => $system, 'cache_control' => ['type' => 'ephemeral']]],
            'messages' => $messages,
        ];
        $noForce = Cache::get("no-forced-tool-{$model}");
        if ($schema) { // the answer goes through the "reply" tool, so it always has this exact shape
            $body['tools'] = [['name' => 'reply', 'description' => 'Send your reply to the customer. Always use this tool to answer.', 'input_schema' => $schema]];
            // Some models refuse a forced tool; for those, ask for it ("auto") and still read plain text if they skip it.
            $body['tool_choice'] = $noForce ? ['type' => 'auto'] : ['type' => 'tool', 'name' => 'reply'];
        }
        $res = Http::withHeaders([
            'x-api-key' => config('services.anthropic.key'),
            'anthropic-version' => '2023-06-01',
        ])->acceptJson()->timeout(45)->retry(2, 1500, $this->retryable(), throw: false)
            ->post('https://api.anthropic.com/v1/messages', $body);

        if (! $res->successful() && $schema && ! $noForce && str_contains((string) $res->json('error.message'), 'tool_choice')) {
            Cache::put("no-forced-tool-{$model}", 1, now()->addDay());

            return $this->anthropic($model, $system, $messages, $maxTokens, $schema);
        }
        if (! $res->successful()) {
            throw new RuntimeException('Claude API error: '.($res->json('error.message') ?? 'HTTP '.$res->status()));
        }

        $tool = collect($res->json('content', []))->firstWhere('type', 'tool_use');
        $plain = trim(collect($res->json('content', []))->where('type', 'text')->pluck('text')->implode("\n"));
        if ($tool) {
            $input = (array) ($tool['input'] ?? []);
            // Wrote the reply as text and sent the tool with no messages: the text is the reply.
            if ($plain !== '' && ! \App\Services\Ai\SalesAgent::messagesFrom($input['messages'] ?? [])) {
                $input['messages'] = preg_split('/\n{2,}/', $plain) ?: [$plain];
            }
            $text = json_encode($input, JSON_UNESCAPED_UNICODE);
        } else {
            $text = $plain;
        }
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

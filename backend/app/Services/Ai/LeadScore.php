<?php

namespace App\Services\Ai;

use App\Models\Conversation;

/**
 * Hot-lead score from 0 to 100: buying signals in what the visitor actually said and shared,
 * blended with the agent's own read of the chat. 80+ is hot and alerts reps.
 */
class LeadScore
{
    public const HOT = 80;

    /** @var array<string, array{0:string, 1:int}> signal => [regex on visitor text, points] */
    private const SIGNALS = [
        'asked_price' => ['/\b(price|pricing|cost|how much|quote|packages?|plans?|fee|charges?)\b/i', 15],
        'budget' => ['/\b(budget|afford|\$\s?\d+|\d+\s?(dollars|usd|pounds|gbp|aud))\b/i', 10],
        'timeline' => ['/\b(asap|this week|next week|by (monday|tuesday|wednesday|thursday|friday|the end)|deadline|how soon|how long|timeline|start (now|today))\b/i', 10],
        'ready' => ['/\b(ready|let\'?s (do|go|start)|sign me up|where do i (sign|pay)|how do i (pay|start|proceed)|send (me )?(the )?(link|invoice)|go ahead|i\'?ll take|i want (the|to start))\b/i', 30],
        'manuscript_ready' => ['/\b(manuscript is (ready|done|finished)|book is (ready|done|finished|written)|already written|finished (my|the) book)\b/i', 10],
    ];

    /** @return array{score:int, signals:string[]} */
    public static function rules(Conversation $c): array
    {
        $text = $c->messages()->where('author', 'visitor')->pluck('body')->implode("\n");
        $v = $c->visitor;
        $score = 0;
        $signals = [];

        foreach (self::SIGNALS as $name => [$re, $pts]) {
            if (preg_match($re, $text)) {
                $score += $pts;
                $signals[] = $name;
            }
        }
        if ($v->email || $v->phone) {
            $score += 15;
            $signals[] = 'contact';
        }
        if ($v->visits > 1) {
            $score += 5;
            $signals[] = 'returning';
        }
        $turns = $c->messages()->where('author', 'visitor')->count();
        $score += min(10, $turns * 2);

        return ['score' => min(100, $score), 'signals' => $signals];
    }

    /** Blend the rule score with the agent's estimate; never let one wild guess dominate. */
    public static function blend(int $rules, ?int $agent): int
    {
        if ($agent === null) {
            return $rules;
        }
        $agent = max(0, min(100, $agent));

        return (int) round(max($rules, ($rules + $agent) / 2));
    }
}

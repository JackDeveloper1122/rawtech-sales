<?php

namespace App\Services\Ai;

use App\Models\AiUsage;
use App\Models\AppSetting;
use Illuminate\Support\Carbon;

/**
 * Keeps AI spend under the monthly cap.
 * ok: normal routing · saver (80%+): cheap model only · stop (100%): AI stops, reps take over.
 */
class Budget
{
    public function limitUsd(): float
    {
        return (float) AppSetting::get('ai_monthly_budget_usd', config('services.ai.monthly_budget_usd', 45));
    }

    public function spentUsd(): float
    {
        // Only what's actually paid: the free Gemini test key costs nothing.
        return AiUsage::where('created_at', '>=', Carbon::now()->startOfMonth())->where('provider', '!=', 'gemini')->sum('cost_micros') / 1_000_000;
    }

    public function level(): string
    {
        $limit = $this->limitUsd();
        if ($limit <= 0) {
            return 'stop';
        }
        $ratio = $this->spentUsd() / $limit;

        return match (true) {
            $ratio >= 1 => 'stop',
            $ratio >= 0.8 => 'saver',
            default => 'ok',
        };
    }

    /** @return array{limit:float, spent:float, level:string, chats:int, replies:int} */
    public function summary(): array
    {
        $month = AiUsage::where('created_at', '>=', Carbon::now()->startOfMonth())->where('provider', '!=', 'gemini');

        return [
            'limit' => round($this->limitUsd(), 2),
            'spent' => round($this->spentUsd(), 4),
            'level' => $this->level(),
            'chats' => (clone $month)->whereNotNull('conversation_id')->distinct('conversation_id')->count('conversation_id'),
            'replies' => (clone $month)->count(),
        ];
    }
}

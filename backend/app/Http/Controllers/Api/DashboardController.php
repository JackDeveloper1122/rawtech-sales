<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Presenters\Present;
use App\Models\AgentPersona;
use App\Models\Brand;
use App\Models\Conversation;
use App\Models\Region;
use App\Models\User;
use App\Services\AgentResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    public function home(): JsonResponse
    {
        // Midnight in Karachi, converted to UTC (the database stores UTC times).
        $since = Carbon::now(AgentResolver::SHIFT_TZ)->startOfDay()->utc();
        $today = Conversation::where('created_at', '>=', $since);

        $total = (clone $today)->count();
        $takenOver = (clone $today)->whereHas('messages', fn ($q) => $q->where('author', 'human'))->count();
        $won = self::wonSince($since); // won today, even if the chat started earlier

        $attention = Conversation::where('status', 'open')
            ->with('visitor', 'brand', 'persona', 'rep')
            ->where(fn ($q) => $q->whereNotNull('pending_approval')
                ->orWhereNotNull('needs_rep')
                ->orWhereHas('visitor', fn ($v) => $v->where('lead_score', '>=', 80)))
            ->latest('updated_at')->limit(20)->get()
            ->map(fn (Conversation $c) => [
                'conversation_id' => $c->id,
                'visitor_id' => $c->visitor->public_id,
                'visitor' => $c->visitor->displayName(),
                'why' => match (true) {
                    (bool) $c->pending_approval => 'Price approval: '.$c->pending_approval['formatted'].' '.($c->pending_approval['lines'][0]['label'] ?? 'custom package'),
                    (bool) $c->needs_rep => $c->needs_rep_note ?: 'Needs a rep',
                    default => 'Hot lead ('.$c->visitor->lead_score.'), ready to buy',
                },
                'kind' => $c->pending_approval ? 'approval' : ($c->needs_rep ?: 'hot'),
                'brand' => $c->brand->name,
                'served_by' => $c->servedBy(),
                'waiting_since' => $c->updated_at->toIso8601String(),
            ]);

        return response()->json([
            'stats' => [
                'chats' => $total,
                'handled_by_ai' => $total - $takenOver,
                'taken_over' => $takenOver,
                'won' => (clone $won)->count(),
                'revenue' => $this->revenueByCurrency($won->with('brand.region')->get()),
            ],
            'attention' => $attention,
            'team' => $this->team($since),
        ]);
    }

    public function monitor(Request $request): JsonResponse
    {
        $range = $request->query('range', 'today');
        $since = match ($range) {
            'now' => Carbon::now()->subMinutes(30),
            '7d' => Carbon::now()->subDays(7),
            '30d' => Carbon::now()->subDays(30),
            default => Carbon::now(AgentResolver::SHIFT_TZ)->startOfDay()->utc(),
        };

        $brands = Brand::with('region', 'category')->get()->map(function (Brand $b) use ($since) {
            $q = $b->conversations()->where('created_at', '>=', $since);
            $won = self::wonSince($since)->where('brand_id', $b->id)->get();

            return [
                'brand' => $b->name,
                'region' => $b->region->code,
                'category' => $b->category->slug,
                'agent' => $b->persona()?->label(),
                'chats' => (clone $q)->count(),
                'won' => $won->count(),
                'revenue' => $b->region->money((int) $won->sum('won_amount')),
            ];
        });

        $chats = Conversation::where('created_at', '>=', $since);
        $stats = [
            'chats' => (clone $chats)->count(),
            'open' => (clone $chats)->where('status', 'open')->count(),
            'taken_over' => (clone $chats)->whereHas('messages', fn ($q) => $q->where('author', 'human'))->count(),
            'won' => self::wonSince($since)->count(),
            'unanswered' => (clone $chats)->whereDoesntHave('messages', fn ($q) => $q->whereIn('author', ['agent', 'human']))->count(),
        ];
        $stats['handled_by_ai'] = $stats['chats'] - $stats['taken_over'];
        $stats['revenue'] = $this->revenueByCurrency(self::wonSince($since)->with('brand.region')->get());

        return response()->json(['range' => $range, 'stats' => $stats, 'team' => $this->team($since), 'brands' => $brands]);
    }

    private function team(Carbon $since): array
    {
        $reps = User::where('status', 'active')->with('category', 'region')->get()->map(function (User $u) use ($since) {
            $won = self::wonSince($since)->where('user_id', $u->id)
                ->whereHas('messages', fn ($m) => $m->where('author', 'human'))->with('brand.region')->get();
            $active = Conversation::where('user_id', $u->id)->where('status', 'open')->where('owner', 'human')->count();
            $onShift = $u->shift_start && $u->shift_end
                && AgentResolver::onShift($u->shift_start, $u->shift_end, Carbon::now());

            return [
                'id' => 'rep-'.$u->id,
                'name' => $u->displayName(),
                'kind' => 'rep',
                'presence' => $onShift ? $u->presence : 'offline',
                'shift' => $u->shift_start ? substr($u->shift_start, 0, 5).'–'.substr($u->shift_end, 0, 5) : null,
                'status' => ! $onShift ? 'Off shift' : ucfirst($u->presence),
                'active_chats' => $active,
                'won' => $won->count(),
                'revenue' => $this->revenueByCurrency($won),
                'covers' => trim(($u->region?->code ?? '').' '.($u->category?->name ?? '')),
            ];
        });

        $agents = AgentPersona::with('category', 'region')->get()->map(function (AgentPersona $p) use ($since) {
            // The AI gets the win only when no rep wrote in the chat.
            $won = self::wonSince($since)->where('agent_persona_id', $p->id)
                ->whereDoesntHave('messages', fn ($m) => $m->where('author', 'human'))->with('brand.region')->get();
            $active = Conversation::where('agent_persona_id', $p->id)->where('status', 'open')->where('owner', 'agent')->count();

            return [
                'id' => 'ai-'.$p->id,
                'name' => $p->label(),
                'kind' => 'agent',
                'presence' => 'online',
                'status' => 'Online',
                'active_chats' => $active,
                'won' => $won->count(),
                'revenue' => $this->revenueByCurrency($won),
                'covers' => $p->region->code.' '.$p->category->name,
            ];
        });

        return $reps->concat($agents)->values()->all();
    }

    /** Chats marked won since this time (by when they were won, not when they started). */
    private static function wonSince(Carbon $since)
    {
        return Conversation::where('status', 'won')->where('closed_at', '>=', $since);
    }

    /** Won amounts per currency, e.g. ["£1,640", "$449"]. Mixed currencies are never added together. */
    private function revenueByCurrency($conversations): array
    {
        return collect($conversations)
            ->groupBy(fn ($c) => $c->brand->region_id)
            ->map(fn ($group) => $group->first()->brand->region->money((int) $group->sum('won_amount')))
            ->values()->all();
    }
}

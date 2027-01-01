<?php

namespace App\Http\Presenters;

use App\Models\Brand;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Models\Visitor;
use App\Services\AgentResolver;

/** Turns models into the JSON shapes the dashboard uses. */
class Present
{
    public static function brand(Brand $b, bool $full = false): array
    {
        $b->loadMissing('category', 'region');
        $persona = $b->persona();

        $data = [
            'id' => $b->id,
            'key' => $b->public_key,
            'name' => $b->name,
            'url' => $b->url,
            'category' => $b->category->slug,
            'region' => $b->region->code,
            'agent' => $persona?->label(),
            'status' => $b->status,
            'synced_at' => $b->synced_at?->toIso8601String(),
            'plans_count' => $b->plans_count ?? $b->plans()->count(),
            'chats_today' => $b->chats_today ?? $b->conversations()->whereDate('created_at', today())->count(),
        ];

        if ($full) {
            $b->loadMissing('plans', 'addOns');
            $data['profile'] = $b->profile ?? (object) [];
            $data['currency'] = $b->region->currency;
            $data['plans'] = $b->plans->map(fn ($p) => [
                'id' => $p->id, 'name' => $p->name, 'price' => $p->price, 'floor' => $p->floor, 'regular_price' => $p->regular_price,
                'regular_text' => $p->regular_price ? $b->region->money($p->regular_price) : null,
                'price_text' => $b->region->money($p->price),
                'floor_text' => $b->region->money($p->floorPrice()), 'features' => $p->features ?? [],
            ]);
            $data['add_ons'] = $b->addOns->map(fn ($a) => [
                'id' => $a->id, 'name' => $a->name, 'price' => $a->price,
                'price_text' => $b->region->money($a->price), 'unit' => $a->unit,
            ]);
            $data['snippet'] = sprintf(
                '<script src="%s/widget.js" data-brand="%s" async></script>',
                rtrim(config('app.widget_url'), '/'),
                $b->public_key,
            );
        }

        return $data;
    }

    public static function visitor(Visitor $v): array
    {
        $v->loadMissing('brand.region');
        $open = $v->conversations()->where('status', 'open')->with('persona', 'rep')->latest()->first();

        return [
            'id' => $v->public_id,
            'name' => $v->displayName(),
            'email' => $v->email,
            'phone' => $v->phone,
            'notes' => $v->notes,
            'tags' => $v->tags ?? [],
            'color' => $v->color,
            'brand_id' => $v->brand_id,
            'brand' => $v->brand->name,
            'region' => $v->brand->region->code,
            'lead_score' => $v->lead_score,
            'lead_label' => $v->leadLabel(),
            'lead' => $v->lead ?? (object) [],
            'path' => $v->path ?? [],
            'viewing' => $v->current_title ?: collect($v->path ?? [])->last(),
            'viewing_url' => $v->current_url,
            'referrer' => $v->referrer,
            'ip' => $v->ip,
            'location' => array_filter([
                'city' => $v->city,
                'region' => $v->region_name,
                'country' => $v->country,
                'country_name' => $v->country_name,
                'lat' => $v->lat !== null ? (float) $v->lat : null,
                'lng' => $v->lng !== null ? (float) $v->lng : null,
                'timezone' => $v->timezone,
            ], fn ($x) => $x !== null) ?: null,
            'browser' => $v->browser,
            'os' => $v->os,
            'device' => $v->device,
            'online' => (bool) ($v->last_seen_at && $v->last_seen_at->gte(now()->subSeconds(90))),
            'visits' => $v->visits,
            'time_on_site' => $v->time_on_site,
            'last_seen_at' => $v->last_seen_at?->toIso8601String(),
            'state' => $open ? 'chatting' : 'browsing',
            'served_by' => $open?->servedBy(),
            'conversation_id' => $open?->id,
        ];
    }

    public static function message(Message $m, Conversation $c): array
    {
        $name = match ($m->author) {
            'visitor' => $c->visitor->displayName(),
            'agent' => $c->persona->label(),
            'human' => $m->user?->displayName() ?? 'Rep',
            'note' => ($m->user?->displayName() ?? 'Rep').' · internal note',
        };

        return [
            'id' => $m->id,
            'author' => $m->author,
            'name' => $name,
            'text' => $m->body,
            'sent_at' => $m->sent_at->toIso8601String(),
            'time' => $m->sent_at->copy()->setTimezone(AgentResolver::SHIFT_TZ)->format('g:i A'),
            'queued' => $m->sent_at->isFuture(), // AI bubble the visitor hasn't seen yet (still "typing")
        ];
    }

    public static function conversation(Conversation $c): array
    {
        $c->loadMissing('visitor', 'brand.region', 'persona', 'rep', 'messages.user');

        $past = Conversation::where('visitor_id', $c->visitor_id)
            ->where('id', '!=', $c->id)->latest()->get()
            ->map(fn (Conversation $p) => [
                'id' => $p->id,
                'status' => $p->status,
                'date' => $p->created_at->toDateString(),
                'won_amount' => $p->won_amount ? $c->brand->region->money($p->won_amount) : null,
            ]);

        return [
            'id' => $c->id,
            'visitor' => self::visitor($c->visitor),
            'brand' => self::brand($c->brand),
            'owner' => $c->owner,
            'status' => $c->status,
            'ai_agent' => $c->persona->name,
            'rep' => $c->rep?->displayName(),
            'approval' => $c->pending_approval,
            'needs_rep' => $c->needs_rep,
            'needs_rep_note' => $c->needs_rep_note,
            'summary' => self::summary($c),
            'hot' => (bool) $c->hot_at,
            'reply_due' => $c->reply_due_at?->toIso8601String(),
            'won_amount' => $c->won_amount ? $c->brand->region->money($c->won_amount) : null,
            'messages' => $c->messages->map(fn ($m) => self::message($m, $c))->values(),
            'past_chats' => $past,
        ];
    }

    /**
     * The 3-line brief a rep reads before jumping in: who and what, what was offered, what's still missing.
     * Built from what the chat already knows, so it costs nothing and is always current.
     */
    public static function summary(Conversation $c): array
    {
        $c->loadMissing('visitor', 'brand.region', 'brand.category', 'messages');
        $v = $c->visitor;
        $lead = $v->lead ?? [];
        $need = trim((string) ($lead['need'] ?? ''));
        $who = $v->name ?: 'Visitor';

        // What was offered: the last plan card or price the team sent.
        $offer = null;
        foreach ($c->messages->whereIn('author', ['agent', 'human'])->sortByDesc('id') as $m) {
            if (preg_match('/\*\*([^*]+)\*\*(?:.*?)\*\*((?:\$|£|AU\$)[\d,.]+)\*\*/s', $m->body, $x)) {
                $offer = trim($x[1]).' '.$x[2];
                if (preg_match('/Start with \*\*([^*]+)\*\*/', $m->body, $s)) {
                    $offer .= ", start {$s[1]}";
                }
                break;
            }
            if (preg_match('/([A-Z][\w &+-]{3,60}?)\s*(?:is|at|for)?\s*((?:\$|£|AU\$)[\d,]+(?:\.\d\d)?)/', $m->body, $x)) {
                $offer = trim($x[1]).' '.$x[2];
                break;
            }
        }
        $coupon = null;
        if ($c->brand->category->slug === 'ebook') {
            $team = $c->messages->whereIn('author', ['agent', 'human'])->pluck('body')->implode(' ');
            if (preg_match('/coupon ([A-Z0-9]{4,})/', $team, $x)) {
                $coupon = $x[1];
            }
        }

        $lines = [trim($who.($need !== '' ? ' · '.$need : ''))];
        $lines[] = $offer ? 'Offered: '.$offer.($coupon ? " (coupon {$coupon})" : '') : ($coupon ? "Coupon {$coupon} given, no price yet" : 'No price shared yet');
        $third = [$v->email ? 'Has email' : 'No email', $v->phone ? 'Has phone' : 'No phone'];
        if (! empty($lead['stage'])) {
            $third[] = 'Stage: '.$lead['stage'];
        }
        if (! empty($lead['budget'])) {
            $third[] = 'Budget: '.$lead['budget'];
        }
        $lines[] = implode(' · ', $third);

        return $lines;
    }

    public static function rep(User $u): array
    {
        $u->loadMissing('category', 'region');

        return [
            'id' => $u->id,
            'name' => $u->displayName(),
            'real_name' => $u->name,
            'pseudo_name' => $u->pseudo_name,
            'email' => $u->email,
            'role' => $u->role,
            'category' => $u->category?->slug,
            'region' => $u->region?->code,
            'shift_start' => $u->shift_start ? substr($u->shift_start, 0, 5) : null,
            'shift_end' => $u->shift_end ? substr($u->shift_end, 0, 5) : null,
            'status' => $u->status,
            'presence' => $u->presence,
        ];
    }
}

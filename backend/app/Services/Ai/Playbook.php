<?php

namespace App\Services\Ai;

use App\Models\ChatNote;
use App\Models\Integration;
use App\Models\PlaybookEntry;
use App\Models\Region;
use App\Models\ZendeskChat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Turns past chats into a sales playbook:
 *  1. markWon()  – the team's list of won chats (emails / Zendesk ids)
 *  2. analyze()  – the AI reads each won chat (and a sample of non-won ones) and takes structured notes
 *  3. build()    – the AI turns all the notes into playbook points per section
 */
class Playbook
{
    private const TIME_BUDGET_SECONDS = 25;
    private const MAX_TRANSCRIPT_CHARS = 14000;
    private const LOST_SAMPLE_MAX = 300;          // non-won chats to compare against

    public function __construct(private Claude $claude) {}

    /** Chats that train one agent (category + region). */
    public function chats(string $category, Region $region): Builder
    {
        return ZendeskChat::query()
            ->where('category', $category)
            ->whereIn('integration_id', Integration::where('region_id', $region->id)->pluck('id'));
    }

    /**
     * Mark chats as won from the team's list. Accepts emails, Zendesk chat ids, or Zendesk chat links.
     * @return array{matched:int, unmatched:string[]}
     */
    public function markWon(array $items): array
    {
        $emails = [];
        $ids = [];
        foreach ($items as $raw) {
            $item = trim((string) $raw);
            if ($item === '') {
                continue;
            }
            if (filter_var($item, FILTER_VALIDATE_EMAIL)) {
                $emails[strtolower($item)] = $item;
            } elseif (preg_match('#chats/([A-Za-z0-9.\-]+)#', $item, $m)) {
                $ids[$m[1]] = $item;     // a Zendesk chat link
            } else {
                $ids[$item] = $item;     // a bare chat id
            }
        }

        $found = ZendeskChat::query()
            ->where(fn ($q) => $q->whereIn(DB::raw('lower(visitor_email)'), array_keys($emails) ?: ['-'])
                ->orWhereIn('zendesk_id', array_keys($ids) ?: ['-']))
            ->get(['id', 'visitor_email', 'zendesk_id']);

        if ($found->isNotEmpty()) {
            ZendeskChat::whereIn('id', $found->pluck('id'))->update(['outcome' => 'won', 'won_manual' => true]);
            // Notes taken while the chat was "lost" are now wrong.
            ChatNote::whereIn('zendesk_chat_id', $found->pluck('id'))->where('outcome', '!=', 'won')->delete();
        }

        $matchedEmails = $found->pluck('visitor_email')->filter()->map(fn ($e) => strtolower($e))->all();
        $matchedIds = $found->pluck('zendesk_id')->all();
        $unmatched = array_values(array_merge(
            array_values(array_diff_key($emails, array_flip($matchedEmails))),
            array_values(array_diff_key($ids, array_flip($matchedIds))),
        ));

        return ['matched' => $found->count(), 'unmatched' => $unmatched];
    }

    /** Progress for one agent. */
    public function status(string $category, Region $region): array
    {
        $won = $this->chats($category, $region)->where('outcome', 'won')->where('message_count', '>', 1);
        $lost = $this->chats($category, $region)->where('outcome', 'lost')->where('message_count', '>', 3);
        $wonTotal = (clone $won)->count();
        $lostTarget = min(self::LOST_SAMPLE_MAX, max(20, $wonTotal), (clone $lost)->count());

        return [
            'ai_ready' => $this->claude->ready(),
            'won_total' => $wonTotal,
            'won_marked_by_team' => (clone $won)->where('won_manual', true)->count(),
            'won_read' => (clone $won)->whereHas('note')->count(),
            'lost_target' => $lostTarget,
            'lost_read' => (clone $lost)->whereHas('note')->count(),
            'entries' => PlaybookEntry::where('category', $category)->where('region_id', $region->id)->count(),
            'approved' => PlaybookEntry::where('category', $category)->where('region_id', $region->id)->where('status', 'approved')->count(),
        ];
    }

    /** Read the next chats (won first, then a sample of non-won) for this agent. */
    public function analyze(string $category, Region $region): array
    {
        $started = microtime(true);
        $read = 0;

        while (microtime(true) - $started < self::TIME_BUDGET_SECONDS) {
            $status = $this->status($category, $region);
            $chat = null;

            if ($status['won_read'] < $status['won_total']) {
                $chat = $this->chats($category, $region)->where('outcome', 'won')->where('message_count', '>', 1)
                    ->whereDoesntHave('note')->orderByDesc('won_manual')->orderByDesc('message_count')->first();
            } elseif ($status['lost_read'] < $status['lost_target']) {
                // Longer non-won chats are the useful comparison: the rep tried and didn't close.
                $chat = $this->chats($category, $region)->where('outcome', 'lost')->where('message_count', '>', 3)
                    ->whereDoesntHave('note')->orderByDesc('agent_message_count')->first();
            }

            if (! $chat) {
                break;
            }
            $this->analyzeChat($chat);
            $read++;
        }

        return ['read' => $read] + $this->status($category, $region);
    }

    public function analyzeChat(ZendeskChat $chat): ChatNote
    {
        $transcript = collect($chat->transcript ?? [])
            ->map(fn ($m) => ($m['author'] === 'agent' ? 'REP' : 'CUSTOMER').': '.str_replace("\n", ' ', $m['text']))
            ->implode("\n");
        if (mb_strlen($transcript) > self::MAX_TRANSCRIPT_CHARS) {
            $half = intdiv(self::MAX_TRANSCRIPT_CHARS, 2);
            $transcript = mb_substr($transcript, 0, $half)."\n[…middle of chat cut…]\n".mb_substr($transcript, -$half);
        }
        $category = $chat->category === 'website' ? 'website design' : 'e-book writing and publishing';
        $result = $chat->outcome === 'won' ? 'The customer BOUGHT (this is a winning chat).' : 'The customer did NOT buy.';

        $system = <<<TXT
You are a sales coach studying live-chat transcripts from an agency that sells {$category} services.
Read the chat and take short, factual notes about how the rep sold. Quote real lines exactly when asked for lines (keep each under 25 words).
Never include the customer's name, email, phone number or any payment link/number in your notes: write [customer] instead.
Reply with JSON only, no other text.
TXT;
        $user = <<<TXT
{$result}

Chat:
{$transcript}

Return JSON with exactly these keys:
{
  "customer_need": "what they wanted, in a few words",
  "first_customer_message": "short paraphrase",
  "rep_opener": "the rep's first reply (exact line)",
  "discovery_questions": ["questions the rep asked to understand the need (exact lines)"],
  "pitch_points": ["benefits or proof the rep used: samples, guarantees, process, timelines"],
  "objections": [{"objection": "what the customer worried about", "reply": "the rep's reply (exact line)", "worked": true}],
  "price_presented": "how and when price came up, packages, discounts",
  "closing_line": "the line that got the commitment or payment (exact), or empty",
  "follow_up": "how the rep kept momentum or followed up",
  "tone": "a few words on the rep's style",
  "why_it_won_or_lost": "one sentence",
  "mistakes": ["anything the rep did that hurt the sale"]
}
TXT;

        $notes = $this->claude->json(config('services.anthropic.notes_model'), $system, $user, 1500);

        return ChatNote::updateOrCreate(
            ['zendesk_chat_id' => $chat->id],
            ['outcome' => $chat->outcome, 'notes' => $notes, 'model' => config('services.anthropic.notes_model')],
        );
    }

    /** Write (or rewrite) the draft playbook for one agent from all notes. Approved points are kept. */
    public function build(string $category, Region $region): array
    {
        $notes = ChatNote::query()
            ->whereIn('zendesk_chat_id', $this->chats($category, $region)->select('id'))
            ->get(['zendesk_chat_id', 'outcome', 'notes']);

        $won = $notes->where('outcome', 'won');
        if ($won->count() < 3) {
            throw new \RuntimeException('Read at least 3 won chats first.');
        }

        $pack = fn ($set, $limit) => $set->take($limit)->map(fn ($n) => ['chat' => $n->zendesk_chat_id] + array_intersect_key($n->notes, array_flip([
            'customer_need', 'rep_opener', 'discovery_questions', 'pitch_points', 'objections', 'price_presented', 'closing_line', 'follow_up', 'tone', 'why_it_won_or_lost', 'mistakes',
        ])))->values()->all();

        $approved = PlaybookEntry::where('category', $category)->where('region_id', $region->id)->where('status', 'approved')
            ->get(['section', 'title', 'guidance'])->toArray();

        $agent = $region->code.' '.($category === 'ebook' ? 'e-book' : 'website').' sales';
        $spelling = $region->locale === 'en-US' ? 'American' : ($region->locale === 'en-AU' ? 'Australian' : 'British');
        $system = <<<TXT
You write sales playbooks for a live-chat sales agent ({$agent}). You get structured notes from real chats: WON chats (customer bought) and LOST chats (customer did not).
Find what the winning reps actually do, especially what they do that lost chats lack. Be concrete and practical; no generic sales advice.
Use {$spelling} spelling. Never include customer names, emails, phone numbers or payment links. Reply with JSON only.
TXT;
        $user = json_encode([
            'won_chats' => $pack($won, 400),
            'lost_chats' => $pack($notes->where('outcome', 'lost'), 250),
            'already_approved_points' => $approved,
            'instructions' => 'Return {"entries":[{"section":"opener|discovery|pitch|objection|pricing|closing|followup|tone|avoid","title":"short heading","guidance":"1-3 sentences of what to do","examples":["up to 3 short real rep lines from won chats"],"source_chats":[chat ids]}]}. '
                .'Give 3-6 entries per section where the notes support it; for "objection" make one entry per common objection with the reply that worked; '
                .'"avoid" lists what lost chats did wrong. Do not repeat already approved points.',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $out = $this->claude->json(config('services.anthropic.playbook_model'), $system, $user, 8000);
        $validChatIds = $notes->pluck('zendesk_chat_id')->all();

        DB::transaction(function () use ($out, $category, $region, $validChatIds) {
            PlaybookEntry::where('category', $category)->where('region_id', $region->id)->where('status', 'draft')->delete();
            foreach (array_values($out['entries'] ?? []) as $i => $e) {
                $section = in_array($e['section'] ?? '', PlaybookEntry::SECTIONS, true) ? $e['section'] : 'tone';
                if (blank($e['title'] ?? null) || blank($e['guidance'] ?? null)) {
                    continue;
                }
                PlaybookEntry::create([
                    'category' => $category,
                    'region_id' => $region->id,
                    'section' => $section,
                    'title' => mb_substr((string) $e['title'], 0, 250),
                    'guidance' => (string) $e['guidance'],
                    'examples' => array_slice(array_map('strval', (array) ($e['examples'] ?? [])), 0, 3),
                    'source_chat_ids' => array_values(array_intersect(array_map('intval', (array) ($e['source_chats'] ?? [])), $validChatIds)),
                    'status' => 'draft',
                    'sort' => $i,
                ]);
            }
        });

        return $this->status($category, $region);
    }
}

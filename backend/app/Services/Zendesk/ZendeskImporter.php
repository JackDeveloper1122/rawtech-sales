<?php

namespace App\Services\Zendesk;

use App\Models\Integration;
use App\Models\ZendeskChat;
use Illuminate\Support\Carbon;

/**
 * Pulls past chats in small batches so it works on shared hosting without a queue worker.
 * The dashboard calls batch() repeatedly until `done`.
 *
 * Zendesk caps each search at 10,000 results, so we walk backwards through time in date windows
 * (30 days by default, smaller if a window holds more than 10,000 chats).
 */
class ZendeskImporter
{
    private const WINDOW_DAYS = 30;
    private const STOP_AFTER_EMPTY_WINDOWS = 6;   // 6 empty months in a row = reached the start of the account
    private const TIME_BUDGET_SECONDS = 20;       // per request, to stay well under hosting timeouts

    public function __construct(private ZendeskClient $client) {}

    /** @return array{imported:int, done:bool, total:int, window:?string} */
    public function batch(Integration $integration): array
    {
        if ($integration->status !== 'connected') {
            throw new \RuntimeException('Connect Zendesk first.');
        }

        $state = $this->state($integration);
        $started = microtime(true);
        $imported = 0;
        $done = false;

        $oldest = now()->subMonths(max(1, (int) $integration->import_months))->toDateString();

        while (microtime(true) - $started < self::TIME_BUDGET_SECONDS) {
            if ($state['to'] <= $oldest) {
                $done = true;
                break;
            }
            $from = max($oldest, Carbon::parse($state['to'])->subDays($state['days'])->toDateString());

            try {
                $page = $this->client->searchWindow($integration, $from, $state['to'], $state['next']);
            } catch (\RuntimeException $e) {
                // Zendesk returns 400 when paging past its 10,000 cap: redo this window in smaller pieces.
                if (str_contains($e->getMessage(), 'HTTP 400') && $state['days'] > 1) {
                    $state['days'] = max(1, intdiv($state['days'], 2));
                    $state['next'] = null;
                    continue;
                }
                throw $e;
            }

            // Window holds as many chats as one search can return: shrink it and try again.
            if ($state['next'] === null && $page['count'] >= 10000 && $state['days'] > 1) {
                $state['days'] = max(1, intdiv($state['days'], 2));
                continue;
            }

            foreach (array_chunk($page['ids'], 50) as $ids) {
                foreach ($this->client->chats($integration, $ids) as $chat) {
                    if ($this->store($integration, $chat)) {
                        $imported++;
                    }
                }
            }

            if ($page['next']) {
                $state['next'] = $page['next'];
                continue;
            }

            // Window finished: step back in time. Keep a small window if the last one needed it.
            $state['empty'] = $page['count'] === 0 && $page['ids'] === [] ? $state['empty'] + 1 : 0;
            $state['to'] = $from;
            $state['next'] = null;
            $state['days'] = $page['count'] > 5000 ? $state['days'] : min(self::WINDOW_DAYS, $state['days'] * 2);

            if ($state['empty'] >= self::STOP_AFTER_EMPTY_WINDOWS || $from <= $oldest) {
                $done = true;
                break;
            }
        }

        $integration->update([
            'cursor' => $done ? null : json_encode($state),
            'import_done' => $done,
            'last_synced_at' => now(),
            'last_error' => null,
        ]);

        return [
            'imported' => $imported,
            'done' => $done,
            'total' => $integration->chats()->count(),
            'window' => $done ? null : $state['to'],
        ];
    }

    /** Re-read every stored chat (authors, outcome) without downloading again. */
    public function reclassify(Integration $integration): void
    {
        $after = 0;
        do {
            $after = $this->rereadChunk($integration, $after, 1000);
        } while ($after !== null);
    }

    /** Re-read up to $limit stored chats with id > $after. Returns the last id, or null when finished. */
    public function rereadChunk(Integration $integration, int $after, int $limit = 1500): ?int
    {
        $chats = $integration->chats()->where('id', '>', $after)->orderBy('id')->limit($limit)->get();
        if ($chats->isEmpty()) {
            return null;
        }
        (function ($chats) use ($integration) {
            foreach ($chats as $c) {
                $raw = $c->raw ? json_decode($c->raw, true) : null;
                if (is_array($raw)) {
                    $fields = $this->fields($integration, $raw);
                    if ($c->won_manual) {
                        $fields['outcome'] = 'won';
                    }
                    $c->update($fields);
                } elseif (! $c->won_manual) {
                    $c->update(['outcome' => $this->outcome($integration, $c->tags ?? [], $c->transcript ?? [], $c->link_hosts ?? [], (bool) $c->payment_confirmed)]);
                }
            }
        })($chats);

        return $chats->count() < $limit ? null : $chats->last()->id;
    }

    /** Where the import resumes: date window end, page link, window size, empty windows seen. */
    private function state(Integration $integration): array
    {
        $saved = $integration->cursor ? json_decode($integration->cursor, true) : null;
        if (is_array($saved) && isset($saved['to'])) {
            return $saved + ['next' => null, 'days' => self::WINDOW_DAYS, 'empty' => 0];
        }

        // Fresh start, or "check for new chats": begin from tomorrow so today is included.
        return ['to' => now()->addDay()->toDateString(), 'next' => null, 'days' => self::WINDOW_DAYS, 'empty' => 0];
    }

    private function store(Integration $integration, array $chat): bool
    {
        $id = (string) ($chat['id'] ?? '');
        if ($id === '' || ($chat['type'] ?? 'chat') === 'offline_msg') {
            return false;
        }

        $fields = $this->fields($integration, $chat) + ['raw' => json_encode($chat)];
        $existing = ZendeskChat::where('integration_id', $integration->id)->where('zendesk_id', $id)->first(['id', 'won_manual']);
        if ($existing?->won_manual) {
            $fields['outcome'] = 'won'; // the team marked it won; keep that
        }
        ZendeskChat::updateOrCreate(['integration_id' => $integration->id, 'zendesk_id' => $id], $fields);

        return true;
    }

    private function fields(Integration $integration, array $chat): array
    {
        $agents = array_map(fn ($n) => mb_strtolower(trim((string) $n)), $chat['agent_names'] ?? []);
        $visitorName = mb_strtolower(trim((string) ($chat['visitor']['name'] ?? '')));

        $transcript = collect($chat['history'] ?? [])
            ->filter(fn ($h) => is_array($h) && in_array($h['type'] ?? 'chat.msg', ['chat.msg', 'chat'], true) && trim((string) ($h['msg'] ?? '')) !== '')
            ->map(fn ($h) => [
                'author' => $this->isAgent($h, $agents, $visitorName) ? 'agent' : 'visitor',
                'name' => $h['name'] ?? null,
                'text' => (string) $h['msg'],
                'at' => $h['timestamp'] ?? null,
            ])->values()->all();

        $tags = array_values(array_map('strval', $chat['tags'] ?? []));
        $site = $this->site($chat);
        $guess = $this->guess($transcript);
        $department = $chat['department_name'] ?? null;
        $linkHosts = $this->linkHosts($chat, $transcript);
        $confirmed = $this->paymentConfirmed($transcript);

        return [
            'link_hosts' => $linkHosts,
            'payment_confirmed' => $confirmed,
            'site' => $site,
            'guess' => $guess,
            'category' => $integration->categoryFor($department, $site, $guess),
            'type' => (string) ($chat['type'] ?? 'chat'),
            'department' => $chat['department_name'] ?? null,
            'visitor_name' => $chat['visitor']['name'] ?? null,
            'visitor_email' => $chat['visitor']['email'] ?? null,
            'agent_names' => $chat['agent_names'] ?? [],
            'tags' => $tags,
            'transcript' => $transcript,
            'message_count' => count($transcript),
            'agent_message_count' => collect($transcript)->where('author', 'agent')->count(),
            'outcome' => $this->outcome($integration, $tags, $transcript, $linkHosts, $confirmed),
            'started_at' => isset($chat['timestamp']) ? Carbon::parse($chat['timestamp']) : null,
        ];
    }

    /** Referrers and tools that are never one of our brand sites. */
    private const NOT_A_BRAND = '/(^|\.)(google|bing|yahoo|msn|duckduckgo|ecosia|baidu|yandex|aol|ask|brave|startpage|qwant)\.|'
        .'(^|\.)(facebook|fb|instagram|linkedin|twitter|x|t|youtube|tiktok|pinterest|reddit|whatsapp|messenger|snapchat)\.(com|co|me)$|'
        .'(^|\.)(outlook|live|hotmail|gmail|mail)\.|(^|\.)zendesk\.com$|zopim|lovable\.(dev|app)$|^localhost$|^(\d+\.){3}\d+$|'
        .'preview--|^id-preview|^[0-9a-f]{8}-[0-9a-f]{4}-|^com\.google\.|trustpilot|menlosecurity|themediatrust|ads\.microsoft|'
        .'securepayment|paypal|stripe|checkout|doubleclick|googleadservices|googlesyndication|bit\.ly|lnkd\.in/i';

    /** Brand site the chat happened on: the visitor's own pages first, never search engines or other referrers. */
    private function site(array $chat): ?string
    {
        $path = array_values(array_filter((array) ($chat['webpath'] ?? []), 'is_array'));
        // Pages the visitor was on (latest first), then their current page, then where they came from.
        $urls = array_merge(
            array_reverse(array_map(fn ($p) => $p['to'] ?? null, $path)),
            [$chat['visitor']['url'] ?? null, $chat['url'] ?? null],
            array_map(fn ($p) => $p['from'] ?? null, $path),
        );

        foreach ($urls as $u) {
            $host = is_string($u) ? parse_url($u, PHP_URL_HOST) : null;
            if (! $host) {
                continue;
            }
            $host = preg_replace('/^(www\d?|m)\./', '', strtolower($host));
            if (! preg_match(self::NOT_A_BRAND, $host)) {
                return $host;
            }
        }

        return null;
    }

    /** ebook / website suggested from a brand's domain name, e.g. bookwritingleague.com -> ebook. */
    public static function suggestFromDomain(string $host): ?string
    {
        $name = explode('.', $host)[0] ?? $host;
        $book = preg_match_all('/book|publish|author|kindle|writ|novel|ghost|memoir|press|ink(?!s?and)|story|manuscript|ebook/', $name);
        $web = preg_match_all('/web|site|design|logo|digital|tunnel|pixel|app|seo|animation|studio|labs|tech|cruise|maverick|dev/', $name);
        if ($book === $web) {
            return null;
        }

        return $book > $web ? 'ebook' : 'website';
    }

    /** ebook / website from what the visitor wrote, or null if it isn't clear. */
    private function guess(array $transcript): ?string
    {
        $text = mb_strtolower(implode(' ', array_column(array_filter($transcript, fn ($m) => $m['author'] === 'visitor'), 'text')));
        if ($text === '') {
            return null;
        }
        $count = fn (array $words) => array_sum(array_map(fn ($w) => preg_match_all('/\b'.$w.'\b/u', $text), $words));
        $book = $count(['e-?books?', 'books?', 'publish(ing|ed|er)?', 'manuscripts?', 'author', 'novel', 'chapters?', 'ghost ?writ\w*', 'kindle', 'amazon kdp', 'kdp', 'memoir', 'audiobook', 'isbn', 'paperback', 'editing', 'proofread\w*', 'illustrat\w*']);
        $web = $count(['websites?', 'web ?sites?', 'domain', 'hosting', 'seo', 'wordpress', 'shopify', 'e-?commerce', 'online store', 'landing page', 'web design', 'logo', 'app', 'homepage', 'site']);

        if ($book === $web) {
            return null;
        }

        return $book > $web ? 'ebook' : 'website';
    }

    /** A message is from a rep if Zendesk marks it as an agent, or the sender is one of the chat's agents. */
    private function isAgent(array $h, array $agents, string $visitorName): bool
    {
        $nick = mb_strtolower((string) ($h['nick'] ?? ''));
        if (str_starts_with($nick, 'agent:')) {
            return true;
        }
        if (str_starts_with($nick, 'visitor')) {
            return false;
        }
        $name = mb_strtolower(trim((string) ($h['name'] ?? '')));

        return $name !== '' && in_array($name, $agents, true) && $name !== $visitorName;
    }

    /** Sites linked in rep messages, plus sites the visitor opened during the chat. */
    private function linkHosts(array $chat, array $transcript): array
    {
        $hosts = [];
        foreach ($transcript as $m) {
            if ($m['author'] !== 'agent') {
                continue;
            }
            // Full URLs and bare domains like "digital-payutility.com/pay/123"
            preg_match_all('#(?:https?://)?((?:[a-z0-9-]+\.)+[a-z]{2,})(?:/[^\s]*)?#i', $m['text'], $mm);
            foreach ($mm[1] as $h) {
                $hosts[] = $h;
            }
        }
        foreach ((array) ($chat['webpath'] ?? []) as $p) {
            if (is_array($p)) {
                foreach ([$p['to'] ?? null, $p['from'] ?? null] as $u) {
                    if (is_string($u) && ($h = parse_url($u, PHP_URL_HOST))) {
                        $hosts[] = $h;
                    }
                }
            }
        }

        return array_values(array_unique(array_map(fn ($h) => preg_replace('/^www\./', '', strtolower($h)), $hosts)));
    }

    private const REP_CONFIRMS = '/welcome (aboard|on ?board)|payment (has been |was |is )?(received|processed|confirmed|went through)|'
        .'(received|got) (a |the )?(payment )?confirmation|order (is|has been) confirmed|invoice has been (paid|cleared)|paid invoice/i';
    private const CUSTOMER_CONFIRMS = '/^\s*(done|paid|payment (made|done|sent)|it went through|just paid|i (have |just )?paid|payment (is )?complete)\b/i';

    /** After a link was sent, did the chat confirm the payment? (Rep: "welcome aboard", "payment received"; customer: "done", "paid".) */
    private function paymentConfirmed(array $transcript): bool
    {
        $linkSeen = false;
        foreach ($transcript as $m) {
            $text = (string) $m['text'];
            if ($m['author'] === 'agent' && preg_match('#https?://|www\.|\.(com|net|io|co)/|secure (payment |invoice )?link|invoice link#i', $text)) {
                $linkSeen = true;
            }
            if (! $linkSeen) {
                continue;
            }
            if ($m['author'] === 'agent' && preg_match(self::REP_CONFIRMS, $text)) {
                return true;
            }
            if ($m['author'] === 'visitor' && preg_match(self::CUSTOMER_CONFIRMS, $text)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Won: a "sold" tag, or a payment link (sent by a rep or opened by the visitor) AND the payment confirmed in the chat.
     * Lost: a rep replied but that didn't happen. Unknown: no rep ever replied.
     */
    private function outcome(Integration $integration, array $tags, array $transcript, array $linkHosts = [], bool $confirmed = false): string
    {
        $lower = array_map('strtolower', $tags);
        if (array_intersect($lower, $integration->wonTags()) || ($confirmed && $integration->hasPaymentHost($linkHosts))) {
            return 'won';
        }

        return collect($transcript)->contains('author', 'agent') ? 'lost' : 'unknown';
    }
}

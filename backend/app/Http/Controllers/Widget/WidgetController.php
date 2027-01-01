<?php

namespace App\Http\Controllers\Widget;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Visitor;
use App\Services\AgentResolver;
use App\Services\VisitorInfo;
use App\Services\Ai\SalesAgent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Public API for the chat widget on brand sites. The visitor holds a random token (kept in
 * the browser); only its hash is stored. Bodies are sent as text/plain JSON so no CORS preflight is needed.
 */
class WidgetController extends Controller
{
    private const COLORS = ['#C0392B', '#2E7D4F', '#1F4E79', '#8E44AD', '#D35400', '#16A085', '#7F8C8D', '#2C3E50'];

    public function __construct(private SalesAgent $agent, private AgentResolver $resolver) {}

    public function config(Request $request, string $key): JsonResponse
    {
        $brand = $this->brand($request, $key);

        return response()->json($this->settings($brand));
    }

    /** Start or resume the visitor's session; returns settings and the current chat. */
    public function session(Request $request, string $key): JsonResponse
    {
        $brand = $this->brand($request, $key);
        $in = $this->input($request);

        $visitor = $this->visitorFrom($brand, $in['token'] ?? null);
        $token = null;
        if (! $visitor) {
            $token = Str::random(40);
            $visitor = Visitor::create([
                'public_id' => $this->newPublicId(),
                'brand_id' => $brand->id,
                'token_hash' => hash('sha256', $token),
                'color' => self::COLORS[array_rand(self::COLORS)],
                'visits' => 1,
                'path' => [],
                'country' => $this->country($request),
                'last_seen_at' => now(),
            ]);
        } elseif (! $visitor->last_seen_at || $visitor->last_seen_at->lt(now()->subMinutes(30))) {
            $visitor->increment('visits');
        }

        $this->trackPage($visitor, $in, true);
        $this->trackDevice($request, $visitor, $in);
        $chat = $this->openChat($visitor);

        return response()->json($this->settings($brand) + [
            'token' => $token,
            'visitor' => $visitor->public_id,
            'messages' => $chat ? $this->delivered($chat, 0) : [],
            'typing' => $chat ? $this->agent->isTyping($chat) : false,
        ]);
    }

    public function send(Request $request, string $key): JsonResponse
    {
        $brand = $this->brand($request, $key);
        $in = $this->input($request);
        $visitor = $this->visitorFrom($brand, $in['token'] ?? null);
        abort_unless($visitor, 401, 'Session expired. Reload the page.');

        $text = trim(strip_tags((string) ($in['text'] ?? '')));
        abort_if($text === '' || mb_strlen($text) > 2000, 422, 'Message must be 1 to 2000 characters.');

        $chat = $this->openChat($visitor);
        if (! $chat) {
            $persona = $this->resolver->persona($brand);
            $chat = $visitor->conversations()->create([
                'brand_id' => $brand->id,
                'agent_persona_id' => $persona->id,
                'user_id' => $this->resolver->coveringRep($brand)?->id,
                'owner' => 'agent',
            ]);
            // The greeting the visitor saw becomes the first line of the transcript.
            $set = $this->settings($brand);
            // Plus any follow-ups the widget showed while the visitor was quiet (fixed lines, never free text).
            $lines = array_filter([$set['greeting'], $set['greeting2']]);
            $shown = max(0, min(count($set['idle']), (int) ($in['idle_shown'] ?? 0)));
            $lines = [...$lines, ...array_slice($set['idle'], 0, $shown)];
            foreach (array_values($lines) as $i => $line) {
                $chat->messages()->create(['author' => 'agent', 'body' => $line, 'sent_at' => now()->subSeconds(count($lines) - $i)]);
            }
        }
        abort_if($chat->messages()->where('author', 'visitor')->count() >= 200, 429, 'This chat is very long. Please email us.');

        $chat->messages()->create(['author' => 'visitor', 'body' => $text, 'sent_at' => now()]);
        $chat->touch();
        $visitor->fill(['last_seen_at' => now()] + self::contactIn($text, $visitor))->save();
        $this->agent->queueReply($chat->fresh(), $text);

        return response()->json([
            'messages' => $this->delivered($chat, (int) ($in['after'] ?? 0)),
            'typing' => false,
        ]);
    }

    /** Called every few seconds while the widget is open. Also lets the agent answer when its reply is due. */
    public function poll(Request $request, string $key): JsonResponse
    {
        $brand = $this->brand($request, $key);
        $in = $this->input($request);
        $visitor = $this->visitorFrom($brand, $in['token'] ?? null);
        abort_unless($visitor, 401, 'Session expired. Reload the page.');

        if ($visitor->last_seen_at?->lt(now()->subSeconds(20))) {
            $visitor->update(['last_seen_at' => now()]);
        }
        if (! $visitor->geo_checked_at && $visitor->ip && ! app()->runningUnitTests()) {
            VisitorInfo::locate($visitor); // check-ins finish the location lookup if the first try missed
        }

        $chat = $this->openChat($visitor);
        if (! $chat) {
            return response()->json(['messages' => [], 'typing' => false]);
        }

        @set_time_limit(90);
        if (! empty($in['typing'])) {
            \Illuminate\Support\Facades\Cache::put("visitor-typing-{$chat->id}", 1, 8); // so the reply waits for the rest of their message
        }
        if (! $this->agent->tick($chat)) {
            $this->agent->maybeNudge($chat, (bool) ($in['typing'] ?? false));
        }
        $chat->refresh();

        return response()->json([
            'messages' => $this->delivered($chat, (int) ($in['after'] ?? 0)),
            'typing' => $this->agent->isTyping($chat),
        ]);
    }

    /** Visitor ends the chat from the widget menu. */
    public function end(Request $request, string $key): JsonResponse
    {
        $brand = $this->brand($request, $key);
        $visitor = $this->visitorFrom($brand, $this->input($request)['token'] ?? null);
        abort_unless($visitor, 401, 'Session expired. Reload the page.');

        if ($chat = $this->openChat($visitor)) {
            $chat->messages()->where('author', 'agent')->where('sent_at', '>', now())->delete();
            $chat->messages()->create(['author' => 'note', 'body' => 'Visitor ended the chat.', 'sent_at' => now()]);
            $chat->update(['status' => 'closed', 'closed_at' => now(), 'reply_due_at' => null]);
        }

        return response()->json(['ok' => true]);
    }

    /** Page views, so reps (and the agent) know what the visitor is looking at. */
    public function page(Request $request, string $key): JsonResponse
    {
        $brand = $this->brand($request, $key);
        $in = $this->input($request);
        $visitor = $this->visitorFrom($brand, $in['token'] ?? null);
        abort_unless($visitor, 401, 'Session expired. Reload the page.');

        $this->trackPage($visitor, $in, false);

        return response()->json(['ok' => true]);
    }

    // ── helpers ────────────────────────────────────────────────────────

    private function brand(Request $request, string $key): Brand
    {
        $brand = Brand::with('region', 'category')->where('public_key', $key)->first();
        abort_if(! $brand || $brand->status === 'paused', 404, 'Chat is not available.');
        abort_unless($this->originAllowed($request, $brand), 403, 'This site is not allowed to use this chat.');

        return $brand;
    }

    /** Only the brand's own site (any subdomain), the dashboard's test page, or localhost may embed the chat. */
    private function originAllowed(Request $request, Brand $brand): bool
    {
        $origin = $request->headers->get('Origin');
        if (! $origin || $origin === 'null') {
            return true; // non-browser calls; protected by rate limits
        }
        $host = strtolower((string) parse_url($origin, PHP_URL_HOST));
        $strip = fn (?string $h) => preg_replace('/^www\./', '', strtolower((string) $h));

        // Draft brands only work on the dashboard's test page until they're set Live.
        $allowed = array_filter($brand->status === 'draft'
            ? [$strip(parse_url(config('app.frontend_url'), PHP_URL_HOST))]
            : [
                $strip(parse_url($brand->url, PHP_URL_HOST)),
                $strip(parse_url(config('app.frontend_url'), PHP_URL_HOST)),
                ...array_map($strip, (array) ($brand->profile['extra_domains'] ?? [])),
            ]);

        if (in_array($host, ['localhost', '127.0.0.1'], true)) {
            return true;
        }
        foreach ($allowed as $domain) {
            if ($strip($host) === $domain || str_ends_with($host, '.'.$domain)) {
                return true;
            }
        }

        return false;
    }

    /** Widget bodies arrive as text/plain JSON (no preflight) or normal JSON. */
    private function input(Request $request): array
    {
        $data = $request->json()->all();
        if (! $data) {
            $data = json_decode((string) $request->getContent(), true) ?: [];
        }

        return is_array($data) ? $data : [];
    }

    private function visitorFrom(Brand $brand, mixed $token): ?Visitor
    {
        if (! is_string($token) || strlen($token) < 20) {
            return null;
        }

        return Visitor::where('token_hash', hash('sha256', $token))->where('brand_id', $brand->id)->first();
    }

    private function openChat(Visitor $visitor): ?Conversation
    {
        return $visitor->conversations()->where('status', 'open')->latest()->first();
    }

    /** Messages the visitor can see now (team replies appear only once their typing time is over). */
    private function delivered(Conversation $chat, int $after): array
    {
        $name = $chat->persona?->name ?? 'Support';

        return $chat->messages()->whereIn('author', ['visitor', 'agent', 'human'])
            ->where('id', '>', $after)->where('sent_at', '<=', now())
            ->orderBy('sent_at')->orderBy('id')->get()
            ->map(fn (Message $m) => [
                'id' => $m->id,
                'from' => $m->author === 'visitor' ? 'me' : 'agent',
                'name' => $m->author === 'visitor' ? null : $name,
                'text' => $m->body,
                'at' => $m->sent_at->toIso8601String(),
            ])->values()->all();
    }

    private function trackPage(Visitor $visitor, array $in, bool $arrival): void
    {
        $title = mb_substr(trim(strip_tags((string) ($in['title'] ?? ''))), 0, 120);
        $url = mb_substr((string) ($in['page'] ?? ''), 0, 300);
        $entry = $title ?: (parse_url($url, PHP_URL_PATH) ?: $url);
        $path = $visitor->path ?? [];

        if ($arrival && empty($path) && ($ref = (string) ($in['referrer'] ?? ''))) {
            $refHost = parse_url($ref, PHP_URL_HOST);
            if ($refHost && $refHost !== parse_url($url, PHP_URL_HOST)) {
                $path[] = preg_replace('/^www\./', '', $refHost);
            }
        }
        if ($entry && end($path) !== $entry) {
            $path[] = $entry;
        }

        $seconds = (int) ($in['seconds'] ?? 0);
        $visitor->update([
            'current_url' => $url ?: $visitor->current_url,
            'current_title' => $title ?: ($url ? $entry : $visitor->current_title),
            'path' => array_slice($path, -15),
            'time_on_site' => $visitor->time_on_site + max(0, min(600, $seconds)),
            'last_seen_at' => now(),
        ]);
    }

    /** IP, browser and device; location is looked up after the response so the widget isn't slowed down. */
    private function trackDevice(Request $request, Visitor $visitor, array $in): void
    {
        $ip = VisitorInfo::ip($request);
        $ua = mb_substr((string) $request->userAgent(), 0, 400);
        $fill = ['user_agent' => $ua, ...VisitorInfo::device($ua)];
        if ($ip !== $visitor->ip) {
            $fill += ['ip' => $ip, 'geo_checked_at' => null];
        }
        $tz = (string) ($in['tz'] ?? '');
        if ($tz && in_array($tz, timezone_identifiers_list(), true)) {
            $fill['timezone'] = $tz; // the visitor's own clock setting, more exact than the IP
        }
        $ref = mb_substr((string) ($in['referrer'] ?? ''), 0, 500);
        if (! $visitor->referrer && $ref && parse_url($ref, PHP_URL_HOST) !== parse_url((string) ($in['page'] ?? ''), PHP_URL_HOST)) {
            $fill['referrer'] = $ref;
        }
        $visitor->forceFill($fill)->save();

        if (! app()->runningUnitTests()) {
            app()->terminating(fn () => VisitorInfo::locate($visitor->fresh()));
        }
    }

    /**
     * What Emily says if the visitor doesn't answer the welcome: no apologies, keep them interested
     * with today's promotion, then offer to register them for the discount. Shown at 60s and +2 min.
     */
    private function idleLines(Brand $brand): array
    {
        if ($brand->category->slug !== 'ebook') {
            return [
                'Are you still there? Happy to share a few ideas for your website and what it would cost.',
                'No rush at all. If you share your name, email and phone number, I can send the details over.',
            ];
        }
        $promo = \App\Services\Ai\Promo::for($brand);
        $name = $promo->defaultName();
        $off = (int) $brand->plans->filter(fn ($p) => $p->regular_price > $p->price)
            ->map(fn ($p) => (int) round(100 - $p->price * 100 / $p->regular_price))->max();
        $deal = $off ? ", with up to {$off}% off publishing" : '';

        return [
            "Are you still there? We're running our {$name} today{$deal}, and I can activate a special coupon for you.",
            'No rush at all. If you share your name, email and phone number, I can register the coupon under your name and send the details over.',
        ];
    }

    private function settings(Brand $brand): array
    {
        $persona = $this->resolver->persona($brand);
        $p = $brand->profile ?? [];
        $greeting = $p['greeting'] ?? ($brand->category->slug === 'ebook'
            ? "Hi, this is {$persona->name}. Is your manuscript ready to get published?"
            : "Hi, this is {$persona->name}. Are you looking for a new website or a redesign of your current one?");

        return [
            'brand' => $brand->name,
            'agent' => $persona->name,
            'color' => preg_match('/^#[0-9a-f]{6}$/i', $p['color'] ?? '') ? $p['color'] : '#1B1A8C',
            'greeting' => $greeting,
            // One question across both welcome lines: if the first already asks, the second doesn't.
            'greeting2' => $p['greeting2'] ?? match (true) {
                str_contains($greeting, '?') => $brand->category->slug === 'ebook'
                    ? "I'm here to help with writing, editing, publishing and marketing."
                    : "I'm here to help with design, development and SEO.",
                $brand->category->slug === 'ebook' => "I'm here to help with writing, editing, publishing and marketing. What's your book about?",
                default => "I'm here to help with design, development and SEO. What's your business about?",
            },
            'title' => $p['agent_title'] ?? ($brand->category->slug === 'ebook' ? 'Senior Book Consultant' : 'Senior Web Consultant'),
            'header' => $p['header'] ?? 'Chat Now',
            'bar_title' => $p['bar_title'] ?? 'Senior Consultant',
            'bar_subtitle' => $p['bar_subtitle'] ?? 'Customer Support',
            'placeholder' => 'Type a message here...',
            'idle' => $this->idleLines($brand),
        ];
    }

    /** Email and phone typed in a message, saved straight away (only fills empty fields). */
    public static function contactIn(string $text, Visitor $v): array
    {
        $found = [];
        if (! $v->email && preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $text, $m)) {
            $found['email'] = strtolower($m[0]);
        }
        if (! $v->phone && preg_match('/(?:\+?\d[\s().\-]?){7,15}\d/', preg_replace('/[A-Z0-9._%+\-]+@\S+/i', '', $text), $m)) {
            $digits = preg_replace('/\D/', '', $m[0]);
            if (strlen($digits) >= 8 && strlen($digits) <= 15) {
                $found['phone'] = trim($m[0]);
            }
        }

        return $found;
    }

    private function newPublicId(): string
    {
        do {
            $id = 'v-'.random_int(1000000, 99999999);
        } while (Visitor::where('public_id', $id)->exists());

        return $id;
    }

    private function country(Request $request): ?string
    {
        $c = strtoupper((string) ($request->headers->get('CF-IPCountry') ?? ''));

        return preg_match('/^[A-Z]{2}$/', $c) ? $c : null;
    }
}

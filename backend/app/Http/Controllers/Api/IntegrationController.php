<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Integration;
use App\Models\Region;
use App\Services\Zendesk\ZendeskClient;
use App\Services\Zendesk\ZendeskImporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use RuntimeException;

class IntegrationController extends Controller
{
    public function __construct(private ZendeskClient $zendesk, private ZendeskImporter $importer) {}

    public function index(Request $request): JsonResponse
    {
        $this->admin($request);

        return response()->json(Integration::with('region')->orderBy('id')->get()->map(fn ($i) => $this->present($i)));
    }

    /** Save the Zendesk account and its API client, then send the admin to Zendesk to approve access. */
    public function store(Request $request): JsonResponse
    {
        $this->admin($request);
        $data = $request->validate([
            'subdomain' => ['required', 'string', 'max:80'],
            'region' => ['required', Rule::exists('regions', 'code')],
            'client_id' => ['required', 'string', 'max:200'],
            'client_secret' => ['required', 'string', 'max:300'],
            'category' => ['nullable', 'in:ebook,website,mixed'],
        ]);

        $subdomain = $this->cleanSubdomain($data['subdomain']);
        abort_unless($subdomain, 422, 'Enter the Zendesk address, e.g. websitecruise.zendesk.com');

        $integration = Integration::updateOrCreate(
            ['provider' => 'zendesk', 'subdomain' => $subdomain],
            [
                'region_id' => Region::where('code', $data['region'])->value('id'),
                'client_id' => trim($data['client_id']),
                'client_secret' => trim($data['client_secret']),
                'redirect_uri' => rtrim(config('app.frontend_url'), '/'),
                'status' => 'pending',
                'category' => $data['category'] ?? 'mixed',
            ],
        );

        return response()->json([
            'integration' => $this->present($integration->fresh('region')),
            'authorize_url' => $this->zendesk->authorizeUrl($integration),
        ]);
    }

    /** Zendesk sent the admin back with ?code=…&state=… */
    public function callback(Request $request): JsonResponse
    {
        $this->admin($request);
        $data = $request->validate(['code' => ['required', 'string', 'max:500'], 'state' => ['required', 'string', 'max:64']]);

        $integration = Integration::where('oauth_state', $data['state'])->first();
        abort_unless($integration, 422, 'This Zendesk approval link has expired. Click Connect again.');

        try {
            $this->zendesk->exchangeCode($integration, $data['code']);
        } catch (RuntimeException $e) {
            $integration->update(['status' => 'error', 'last_error' => $e->getMessage()]);
            abort(422, $e->getMessage());
        }

        return response()->json($this->present($integration->fresh('region')));
    }

    /** Import the next batch of past chats. The dashboard keeps calling this until done. */
    public function sync(Request $request, Integration $integration): JsonResponse
    {
        $this->admin($request);
        @set_time_limit(120);

        try {
            $result = $this->importer->batch($integration);
        } catch (RuntimeException $e) {
            $integration->update(['last_error' => $e->getMessage()]);
            Log::warning('Zendesk sync failed', ['integration' => $integration->id, 'error' => $e->getMessage()]);
            abort(422, $e->getMessage());
        }

        return response()->json($result + ['integration' => $this->present($integration->fresh('region'))]);
    }

    /** Start the import again from the newest chat (keeps what's already stored). */
    public function restart(Request $request, Integration $integration): JsonResponse
    {
        $this->admin($request);
        $integration->update(['cursor' => null, 'import_done' => false]);

        return response()->json($this->present($integration->fresh('region')));
    }

    public function update(Request $request, Integration $integration): JsonResponse
    {
        $this->admin($request);
        $data = $request->validate([
            'won_tags' => ['nullable', 'array', 'max:30'],
            'won_tags.*' => ['string', 'max:60'],
            'payment_domains' => ['nullable', 'array', 'max:20'],
            'payment_domains.*' => ['string', 'max:120'],
            'category' => ['nullable', 'in:ebook,website,mixed'],
            'import_months' => ['nullable', 'integer', 'min:1', 'max:60'],
            'department_categories' => ['nullable', 'array', 'max:100'],
            'department_categories.*' => ['in:ebook,website,skip'],
            'site_categories' => ['nullable', 'array', 'max:200'],
            'site_categories.*' => ['in:ebook,website,skip'],
        ]);

        $integration->update(array_filter([
            'won_tags' => isset($data['won_tags']) ? array_values(array_unique(array_map('trim', $data['won_tags']))) : null,
            'payment_domains' => isset($data['payment_domains']) ? array_values(array_unique(array_filter(array_map('trim', $data['payment_domains'])))) : null,
            'category' => $data['category'] ?? null,
            'import_months' => $data['import_months'] ?? null,
            'department_categories' => isset($data['department_categories'])
                ? array_merge($integration->department_categories ?? [], $data['department_categories'])
                : null,
            'site_categories' => isset($data['site_categories'])
                ? array_merge($integration->site_categories ?? [], $data['site_categories'])
                : null,
        ], fn ($v) => $v !== null));

        if (isset($data['won_tags']) || isset($data['payment_domains'])) {
            $this->reoutcome($integration->fresh());
        }
        if (array_intersect_key($data, array_flip(['category', 'department_categories', 'site_categories']))) {
            $this->recategorize($integration->fresh());
        }

        return response()->json($this->present($integration->fresh('region')));
    }

    /** Re-read stored chats (site, word guess, category) without downloading again. */
    public function reread(Request $request, Integration $integration): JsonResponse
    {
        $this->admin($request);
        @set_time_limit(120);
        $after = (int) $request->input('after', 0);
        $next = $this->importer->rereadChunk($integration, $after);

        return response()->json([
            'next_after' => $next,
            'done' => $next === null,
            'integration' => $next === null ? $this->present($integration->fresh('region')) : null,
        ]);
    }

    /** Re-mark won / lost after the sold tags change (uses stored tags and rep message counts). */
    private function reoutcome(Integration $integration): void
    {
        $won = $integration->wonTags();
        DB::transaction(function () use ($integration, $won) {
            $base = fn () => DB::table('zendesk_chats')->where('integration_id', $integration->id);
            $base()->where('won_manual', false)->update(['outcome' => DB::raw("case when agent_message_count > 0 then 'lost' else 'unknown' end")]);
            // Only chats with tags or links can be won; check those in PHP (both are JSON).
            $base()->where(fn ($q) => $q->where(fn ($t) => $t->whereNotNull('tags')->where('tags', '!=', '[]'))
                ->orWhere(fn ($l) => $l->whereNotNull('link_hosts')->where('link_hosts', '!=', '[]')))
                ->select('id', 'tags', 'link_hosts', 'payment_confirmed')->orderBy('id')
                ->chunk(2000, function ($rows) use ($won, $integration) {
                    $ids = $rows->filter(fn ($r) => array_intersect(array_map('strtolower', json_decode($r->tags ?? '[]', true) ?: []), $won)
                        || ($r->payment_confirmed && $integration->hasPaymentHost(json_decode($r->link_hosts ?? '[]', true) ?: [])))->pluck('id');
                    if ($ids->isNotEmpty()) {
                        DB::table('zendesk_chats')->whereIn('id', $ids)->update(['outcome' => 'won']);
                    }
                });
        });
    }

    /**
     * Apply the e-book / website choices to every stored chat with a few bulk updates
     * (same order as Integration::categoryFor: website choice, then department, then the word guess).
     */
    private function recategorize(Integration $integration): void
    {
        $chats = fn () => DB::table('zendesk_chats')->where('integration_id', $integration->id);

        DB::transaction(function () use ($integration, $chats) {
            if ($integration->category !== 'mixed') {
                $chats()->update(['category' => $integration->category]);

                return;
            }

            $sites = $integration->site_categories ?? [];
            $depts = $integration->department_categories ?? [];
            $chats()->update(['category' => null]);

            foreach (['ebook', 'website'] as $cat) {
                $list = array_keys(array_filter($sites, fn ($c) => $c === $cat));
                foreach (array_chunk($list, 500) as $chunk) {
                    $chats()->whereIn('site', $chunk)->update(['category' => $cat]);
                }
            }

            // Not decided by a website choice (including "skip"): the department decides, then the words.
            $undecidedBySite = function ($q) use ($sites) {
                $q->whereNull('site');
                if ($sites) {
                    $q->orWhereNotIn('site', array_keys($sites));
                }
            };

            foreach (['ebook', 'website'] as $cat) {
                $list = array_keys(array_filter($depts, fn ($c) => $c === $cat));
                if ($list) {
                    $chats()->where($undecidedBySite)->whereIn('department', $list)->update(['category' => $cat]);
                }
            }

            $chats()->where($undecidedBySite)
                ->where(function ($q) use ($depts) {
                    $q->whereNull('department');
                    if ($depts) {
                        $q->orWhereNotIn('department', array_keys($depts));
                    }
                })
                ->whereIn('guess', ['ebook', 'website'])
                ->update(['category' => DB::raw('guess')]);
        });
    }

    public function destroy(Request $request, Integration $integration): JsonResponse
    {
        $this->admin($request);
        $integration->delete();

        return response()->json(['ok' => true]);
    }

    private function present(Integration $i): array
    {
        $counts = $i->chats()->selectRaw('outcome, count(*) as n')->groupBy('outcome')->pluck('n', 'outcome');
        $departments = $i->chats()->whereNotNull('department')->select('department')->selectRaw('count(*) as n')
            ->groupBy('department')->orderByDesc('n')->limit(50)->pluck('n', 'department');
        $sites = $i->chats()->whereNotNull('site')->select('site')->selectRaw('count(*) as n')
            ->groupBy('site')->orderByDesc('n')->limit(60)->pluck('n', 'site');
        $byCategory = $i->chats()->selectRaw("coalesce(category, 'unsorted') as c, count(*) as n")->groupBy('c')->pluck('n', 'c');
        $guesses = $i->chats()->whereNull('site')->selectRaw("coalesce(guess, 'unclear') as g, count(*) as n")->groupBy('g')->pluck('n', 'g');
        $msgs = $i->chats()->selectRaw('count(*) as chats, sum(message_count) as messages, sum(agent_message_count) as rep_messages, sum(case when message_count > 0 then 1 else 0 end) as with_messages, sum(case when raw is not null then 1 else 0 end) as with_raw')->first();
        $tags = $i->chats()->latest('id')->limit(3000)->get(['tags'])->pluck('tags')->flatten()->filter()->countBy()->sortDesc()->take(40);

        return [
            'id' => $i->id,
            'provider' => $i->provider,
            'subdomain' => $i->subdomain,
            'address' => $i->subdomain.'.zendesk.com',
            'region' => $i->region->code,
            'status' => $i->status,
            'import_done' => $i->import_done,
            'last_synced_at' => $i->last_synced_at?->toIso8601String(),
            'last_error' => $i->last_error,
            'redirect_uri' => $i->redirect_uri,
            'won_tags' => $i->won_tags ?: Integration::DEFAULT_WON_TAGS,
            'payment_domains' => $i->paymentDomains(),
            'linked_sites' => $this->linkedSites($i),
            'needs_reread' => $i->chats()->whereNotNull('raw')->whereNull('link_hosts')->exists(),
            'link_not_paid' => $this->linkNotPaid($i),
            'category' => $i->category,
            'import_months' => $i->import_months,
            'department_categories' => (object) ($i->department_categories ?? []),
            'chats' => (int) $counts->sum(),
            'won' => (int) ($counts['won'] ?? 0),
            'lost' => (int) ($counts['lost'] ?? 0),
            'unknown' => (int) ($counts['unknown'] ?? 0),
            'departments' => $departments,
            'sites' => $sites,
            'site_suggestions' => $sites->keys()->mapWithKeys(fn ($h) => [$h => ZendeskImporter::suggestFromDomain($h)])->filter(),
            'site_categories' => (object) ($i->site_categories ?? []),
            'by_category' => ['ebook' => (int) ($byCategory['ebook'] ?? 0), 'website' => (int) ($byCategory['website'] ?? 0), 'unsorted' => (int) ($byCategory['unsorted'] ?? 0)],
            'no_site_guesses' => $guesses,
            'top_tags' => $tags,
            'check' => [
                'messages' => (int) $msgs->messages,
                'rep_messages' => (int) $msgs->rep_messages,
                'chats_with_messages' => (int) $msgs->with_messages,
                'chats_with_raw' => (int) $msgs->with_raw,
                'sample' => $this->sampleShape($i),
            ],
        ];
    }

    /** Chats where a payment link was sent but no payment was confirmed (follow-up opportunities). */
    private function linkNotPaid(Integration $i): int
    {
        $n = 0;
        $i->chats()->where('payment_confirmed', false)->whereNotNull('link_hosts')->where('link_hosts', '!=', '[]')
            ->select('id', 'link_hosts')->chunkById(3000, function ($rows) use (&$n, $i) {
                foreach ($rows as $r) {
                    $n += $i->hasPaymentHost($r->link_hosts ?? []) ? 1 : 0;
                }
            });

        return $n;
    }

    /** Sites reps link to most in chats (from the stored link lists), so missed payment links are easy to spot. */
    private function linkedSites(Integration $i): array
    {
        $counts = [];
        $i->chats()->whereNotNull('link_hosts')->where('link_hosts', '!=', '[]')->select('id', 'link_hosts')
            ->chunkById(3000, function ($rows) use (&$counts) {
                foreach ($rows as $r) {
                    foreach (array_unique($r->link_hosts ?? []) as $h) {
                        $counts[$h] = ($counts[$h] ?? 0) + 1;
                    }
                }
            });
        arsort($counts);

        return array_slice($counts, 0, 40, true);
    }

    /** Field names (never message text) of one stored chat, so problems with Zendesk's data can be diagnosed. */
    private function sampleShape(Integration $i): ?array
    {
        $raw = $i->chats()->whereNotNull('raw')->latest('id')->value('raw');
        $chat = $raw ? json_decode($raw, true) : null;
        if (! is_array($chat)) {
            return null;
        }
        $history = is_array($chat['history'] ?? null) ? $chat['history'] : [];

        return [
            'chat_fields' => array_keys($chat),
            'history_items' => count($history),
            'history_types' => collect($history)->pluck('type')->filter()->countBy()->all(),
            'history_fields' => collect($history)->flatMap(fn ($h) => is_array($h) ? array_keys($h) : [])->unique()->values()->all(),
            'nick_prefixes' => collect($history)->pluck('nick')->filter()->map(fn ($n) => explode(':', (string) $n)[0])->countBy()->all(),
            'agent_names_count' => count($chat['agent_names'] ?? []),
        ];
    }

    /** "https://websitecruise.zendesk.com/" -> "websitecruise" */
    private function cleanSubdomain(string $input): ?string
    {
        $host = strtolower(trim($input));
        $host = preg_replace('#^https?://#', '', $host);
        $host = explode('/', $host)[0];
        $sub = str_ends_with($host, '.zendesk.com') ? substr($host, 0, -12) : $host;

        return preg_match('/^[a-z0-9][a-z0-9-]{0,62}$/', $sub) ? $sub : null;
    }

    private function admin(Request $request): void
    {
        abort_unless($request->user()->isAdmin(), 403, 'Only admins can manage integrations.');
    }
}

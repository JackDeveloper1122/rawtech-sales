<?php

namespace Tests\Feature;

use App\Models\Integration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class ZendeskIntegrationTest extends ApiTestCase
{
    private function connect(): Integration
    {
        $this->asAdmin();
        $res = $this->postJson('/api/integrations/zendesk', [
            'subdomain' => 'https://websitecruise.zendesk.com/', 'region' => 'UK',
            'client_id' => 'cid-123', 'client_secret' => 'secret-xyz', 'category' => 'mixed',
        ])->assertOk();

        $url = $res->json('authorize_url');
        $this->assertStringStartsWith('https://websitecruise.zendesk.com/oauth2/chat/authorizations/new?', $url);
        $this->assertStringContainsString('client_id=cid-123', $url);
        $this->assertStringNotContainsString('secret-xyz', $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $q);

        Http::fake(['websitecruise.zendesk.com/oauth2/chat/token' => Http::response(['access_token' => 'tok-1', 'token_type' => 'Bearer'])]);
        $this->postJson('/api/integrations/zendesk/callback', ['code' => 'abc', 'state' => $q['state']])
            ->assertOk()->assertJsonPath('status', 'connected')->assertJsonPath('region', 'UK');

        return Integration::firstOrFail();
    }

    public function test_secrets_are_stored_encrypted_and_never_returned(): void
    {
        $integration = $this->connect();

        $raw = DB::table('integrations')->first();
        $this->assertNotSame('secret-xyz', $raw->client_secret);
        $this->assertNotSame('tok-1', $raw->access_token);
        $this->assertSame('secret-xyz', $integration->client_secret);

        $json = json_encode($this->getJson('/api/integrations')->assertOk()->json());
        $this->assertStringNotContainsString('secret-xyz', $json);
        $this->assertStringNotContainsString('tok-1', $json);
    }

    public function test_wrong_state_is_rejected(): void
    {
        $this->connect();
        $this->postJson('/api/integrations/zendesk/callback', ['code' => 'abc', 'state' => 'nope'])->assertStatus(422);
    }

    public function test_reps_cannot_manage_integrations(): void
    {
        $this->asRep();
        $this->getJson('/api/integrations')->assertForbidden();
        $this->postJson('/api/integrations/zendesk', ['subdomain' => 'x', 'region' => 'UK', 'client_id' => 'a', 'client_secret' => 'b'])->assertForbidden();
    }

    public function test_import_walks_back_in_date_windows_and_tags_won_and_lost(): void
    {
        $integration = $this->connect();
        $msg = fn ($nick, $name, $text) => ['type' => 'chat.msg', 'nick' => $nick, 'name' => $name, 'msg' => $text, 'timestamp' => '2026-11-01T10:00:00Z'];
        $docs = [
            'c1' => ['id' => 'c1', 'type' => 'chat', 'department_name' => 'PageCraft E-books', 'tags' => ['Sale', 'ebook'],
                'visitor' => ['name' => 'Ann', 'email' => 'ann@x.com'], 'agent_names' => ['Harry'], 'timestamp' => '2026-11-01T10:00:00Z',
                'history' => [$msg('visitor:1', 'Ann', 'can you write my ebook?'), $msg('agent:9', 'Harry', 'yes! what is it about?'), ['type' => 'chat.memberjoin']]],
            // No nick: rep found by name from agent_names
            'c2' => ['id' => 'c2', 'type' => 'chat', 'department_name' => 'PageCraft E-books', 'tags' => [], 'agent_names' => ['Grace'],
                'visitor' => ['name' => 'Bob'], 'history' => [['type' => 'chat.msg', 'name' => 'Bob', 'msg' => 'how much?'], ['type' => 'chat.msg', 'name' => 'Grace', 'msg' => '£399']]],
            'c3' => ['id' => 'c3', 'type' => 'chat', 'history' => [$msg('visitor:3', 'Cy', 'hello?')]],
            'o1' => ['id' => 'o1', 'type' => 'offline_msg'],
        ];

        Http::fake(function ($request) use ($docs) {
            $url = urldecode($request->url());
            if (str_contains($url, '/chats/search')) {
                // First window holds c1+c2 over two pages, the next holds c3+o1, every older window is empty.
                if (str_contains($url, 'page=2')) {
                    return Http::response(['results' => [['id' => 'c2']], 'next_url' => null, 'count' => 2]);
                }
                if (str_contains($url, now()->addDay()->toDateString().']')) {
                    return Http::response(['results' => [['id' => 'c1']], 'count' => 2,
                        'next_url' => 'https://websitecruise.zendesk.com/api/v2/chat/chats/search?q=x&page=2']);
                }
                if (str_contains($url, now()->addDay()->subDays(30)->toDateString().']')) {
                    return Http::response(['results' => [['id' => 'c3'], ['id' => 'o1']], 'next_url' => null, 'count' => 2]);
                }

                return Http::response(['results' => [], 'next_url' => null, 'count' => 0]);
            }
            preg_match('/ids=([^&]+)/', $url, $m);
            $ids = explode(',', $m[1] ?? '');

            return Http::response(['docs' => array_intersect_key($docs, array_flip($ids))]);
        });

        $res = $this->postJson("/api/integrations/{$integration->id}/sync")->assertOk();
        $this->assertTrue($res->json('done'));
        $res->assertJsonPath('integration.chats', 3)
            ->assertJsonPath('integration.won', 1)
            ->assertJsonPath('integration.lost', 1)
            ->assertJsonPath('integration.unknown', 1)
            ->assertJsonPath('integration.departments.PageCraft E-books', 2)
            ->assertJsonPath('integration.check.rep_messages', 2)
            ->assertJsonPath('integration.check.chats_with_raw', 3);

        $c2 = $integration->chats()->where('zendesk_id', 'c2')->first();
        $this->assertSame(['visitor', 'agent'], array_column($c2->transcript, 'author'));
        $this->assertNotNull($this->getJson('/api/integrations')->json('0.check.sample.history_fields'));

        // A website-only account trains the website brain whatever the department.
        $this->putJson("/api/integrations/{$integration->id}", ['category' => 'website'])->assertOk()->assertJsonPath('category', 'website');
        $this->assertSame('website', $integration->fresh()->categoryFor('PageCraft E-books'));

        // A mixed account uses the per-department choice.
        $this->putJson("/api/integrations/{$integration->id}", ['category' => 'mixed', 'department_categories' => ['PageCraft E-books' => 'ebook']])
            ->assertOk()->assertJsonPath('department_categories.PageCraft E-books', 'ebook');
        $this->assertSame('ebook', $integration->fresh()->categoryFor('PageCraft E-books'));
        $this->assertNull($integration->fresh()->categoryFor('Unknown dept'));

        // Change what counts as sold: re-read from the saved raw chats, now nothing is won.
        $this->putJson("/api/integrations/{$integration->id}", ['won_tags' => ['paid']])
            ->assertOk()->assertJsonPath('won', 0)->assertJsonPath('lost', 2);
    }

    public function test_busy_windows_are_split_and_import_stops_at_the_chosen_age(): void
    {
        $integration = $this->connect();
        $integration->update(['import_months' => 1]);
        $windows = [];

        Http::fake(function ($request) use (&$windows) {
            $url = urldecode($request->url());
            if (str_contains($url, '/chats/search')) {
                preg_match('/timestamp:\[(\S+) TO (\S+)\]/', $url, $m);
                $windows[] = [$m[1], $m[2]];
                $days = \Illuminate\Support\Carbon::parse($m[1])->diffInDays(\Illuminate\Support\Carbon::parse($m[2]));

                // Any window longer than 7 days is "full" (10,000 = Zendesk's cap); a 1-day page 2 returns 400.
                if ($days > 7) {
                    return Http::response(['results' => [], 'count' => 10000, 'next_url' => null]);
                }

                return Http::response(['results' => [['id' => 'd'.count($windows)]], 'count' => 1, 'next_url' => null]);
            }
            preg_match('/ids=([^&]+)/', $url, $m);

            return Http::response(['docs' => [$m[1] => ['id' => $m[1], 'type' => 'chat', 'history' => []]]]);
        });

        $res = $this->postJson("/api/integrations/{$integration->id}/sync")->assertOk();
        $this->assertTrue($res->json('done'));

        $imported = array_filter($windows, fn ($w) => \Illuminate\Support\Carbon::parse($w[0])->diffInDays(\Illuminate\Support\Carbon::parse($w[1])) <= 7);
        $this->assertNotEmpty($imported);
        // Never went further back than one month.
        $oldestFrom = min(array_column($windows, 0));
        $this->assertGreaterThanOrEqual(now()->subMonths(1)->toDateString(), $oldestFrom);
    }

    public function test_mixed_account_sorts_chats_by_site_then_words(): void
    {
        $integration = $this->connect();
        // Visitors arrive from search engines; the brand site is the page they were on ("to").
        $chat = fn ($id, $site, $words) => ['id' => $id, 'type' => 'chat', 'agent_names' => ['Harry'],
            'webpath' => $site ? [['from' => 'https://www.bing.com/search?q=x', 'to' => "https://www.$site/", 'title' => 'Home'],
                ['from' => "https://www.$site/", 'to' => "https://www.$site/pricing", 'title' => 'Pricing']]
                : [['from' => 'https://www.google.com/', 'to' => 'https://ntp.msn.com/', 'title' => '']],
            'visitor' => ['name' => 'V'], 'history' => [['type' => 'chat.msg', 'nick' => 'visitor:1', 'name' => 'V', 'msg' => $words]]];
        $docs = [
            'a' => $chat('a', 'pagecraftbooks.co.uk', 'hi there'),
            'b' => $chat('b', 'pagecraftbooks.co.uk', 'need a website?'),
            'c' => $chat('c', 'webcraft.co.uk', 'hello'),
            'd' => $chat('d', null, 'I want to publish my ebook on kindle'),
            'e' => $chat('e', null, 'my wordpress site needs seo'),
            'f' => $chat('f', null, 'hello?'),
        ];
        Http::fake(function ($request) use ($docs) {
            $url = urldecode($request->url());
            if (str_contains($url, '/chats/search')) {
                return str_contains($url, now()->addDay()->toDateString().']')
                    ? Http::response(['results' => array_map(fn ($id) => ['id' => $id], array_keys($docs)), 'count' => 6, 'next_url' => null])
                    : Http::response(['results' => [], 'count' => 0, 'next_url' => null]);
            }
            preg_match('/ids=([^&]+)/', $url, $m);

            return Http::response(['docs' => array_intersect_key($docs, array_flip(explode(',', $m[1])))]);
        });

        $sync = $this->postJson("/api/integrations/{$integration->id}/sync")->assertOk();
        $this->assertSame(2, $sync->json('integration.sites')['pagecraftbooks.co.uk']);
        $this->assertArrayNotHasKey('bing.com', $sync->json('integration.sites'));
        $this->assertArrayNotHasKey('msn.com', $sync->json('integration.sites'));
        $this->assertSame('ebook', $sync->json('integration.site_suggestions')['pagecraftbooks.co.uk']);
        $this->assertSame(1, $sync->json('integration.no_site_guesses')['ebook']);
        $this->assertSame(1, $sync->json('integration.no_site_guesses')['website']);

        // Pick per site: PageCraft = e-book even though one visitor asked about a website.
        $res = $this->putJson("/api/integrations/{$integration->id}", ['site_categories' => ['pagecraftbooks.co.uk' => 'ebook', 'webcraft.co.uk' => 'website']])->assertOk();
        $this->assertSame(['ebook' => 3, 'website' => 2, 'unsorted' => 1], $res->json('by_category'));

        // Bulk update matches the per-chat rule for every chat.
        $fresh = $integration->fresh();
        foreach ($fresh->chats as $c) {
            $this->assertSame($fresh->categoryFor($c->department, $c->site, $c->guess), $c->category, "chat {$c->zendesk_id}");
        }

        // Skipping a site removes its chats, even ones whose words look like e-book.
        $res = $this->putJson("/api/integrations/{$integration->id}", ['site_categories' => ['pagecraftbooks.co.uk' => 'skip']])->assertOk();
        $this->assertSame(['ebook' => 1, 'website' => 2, 'unsorted' => 3], $res->json('by_category'));

        // Single-category account: everything goes to that brain.
        $this->putJson("/api/integrations/{$integration->id}", ['category' => 'website'])->assertOk()
            ->assertJsonPath('by_category.website', 6);
    }

    public function test_payment_links_mark_chats_as_won(): void
    {
        $integration = $this->connect();
        $m = fn ($nick, $name, $text) => ['type' => 'chat.msg', 'nick' => $nick, 'name' => $name, 'msg' => $text];
        $docs = [
            // Link sent, customer says done, rep confirms: won.
            'p1' => ['id' => 'p1', 'type' => 'chat', 'agent_names' => ['Harry'], 'visitor' => ['name' => 'A'],
                'history' => [$m('visitor:1', 'A', 'ok lets go'), $m('agent:1', 'Harry', 'here you go: https://digital-payutility.com/pay/88123'),
                    $m('visitor:1', 'A', 'done!'), $m('agent:1', 'Harry', 'Welcome aboard')]],
            // Old payment site, rep confirms: won.
            'p2' => ['id' => 'p2', 'type' => 'chat', 'agent_names' => ['Harry'], 'visitor' => ['name' => 'B'],
                'history' => [$m('visitor:1', 'B', 'sure'), $m('agent:1', 'Harry', 'pay at checkout.digital-securepayment.com/inv/5 please'),
                    $m('agent:1', 'Harry', 'I just received the confirmation from the billing team')]],
            // Link sent but the customer backed out: not won.
            'p3' => ['id' => 'p3', 'type' => 'chat', 'agent_names' => ['Harry'], 'visitor' => ['name' => 'C'],
                'history' => [$m('visitor:1', 'C', 'ok'), $m('agent:1', 'Harry', 'Here is the secure link https://digital-payutility.com/pay/1 let me know once the invoice has been furnished'),
                    $m('visitor:1', 'C', 'too expensive, i will use a different company')]],
            'p4' => ['id' => 'p4', 'type' => 'chat', 'agent_names' => ['Harry'], 'visitor' => ['name' => 'D'],
                'history' => [$m('visitor:1', 'D', 'how much'), $m('agent:1', 'Harry', 'see bookwritingleague.com/pricing')]],
            // A visitor pasting the link is not a rep sending it.
            'p5' => ['id' => 'p5', 'type' => 'chat', 'agent_names' => ['Harry'], 'visitor' => ['name' => 'E'],
                'history' => [$m('visitor:1', 'E', 'is digital-payutility.com legit?'), $m('agent:1', 'Harry', 'yes')]],
        ];
        Http::fake(function ($request) use ($docs) {
            $url = urldecode($request->url());
            if (str_contains($url, '/chats/search')) {
                return str_contains($url, now()->addDay()->toDateString().']')
                    ? Http::response(['results' => array_map(fn ($id) => ['id' => $id], array_keys($docs)), 'count' => 5, 'next_url' => null])
                    : Http::response(['results' => [], 'count' => 0, 'next_url' => null]);
            }
            preg_match('/ids=([^&]+)/', $url, $mm);

            return Http::response(['docs' => array_intersect_key($docs, array_flip(explode(',', $mm[1])))]);
        });

        $this->postJson("/api/integrations/{$integration->id}/sync")->assertOk()
            ->assertJsonPath('integration.won', 2)->assertJsonPath('integration.lost', 3)
            ->assertJsonPath('integration.link_not_paid', 1)
            ->assertJsonPath('integration.payment_domains', ['digital-payutility.com', 'digital-securepayment.com']);
        $linked = $this->getJson('/api/integrations')->json('0.linked_sites');
        $this->assertSame(2, $linked['digital-payutility.com']);
        $this->assertSame(1, $linked['bookwritingleague.com']);

        // Only the new payment site counts: the old-site chat drops out.
        $this->putJson("/api/integrations/{$integration->id}", ['payment_domains' => ['https://www.digital-payutility.com']])
            ->assertOk()->assertJsonPath('won', 1)->assertJsonPath('payment_domains', ['digital-payutility.com']);
    }

    public function test_domain_suggestions(): void
    {
        $s = fn ($h) => \App\Services\Zendesk\ZendeskImporter::suggestFromDomain($h);
        $this->assertSame('ebook', $s('bookwritingleague.com'));
        $this->assertSame('ebook', $s('valuedbookpublishers.com'));
        $this->assertSame('ebook', $s('australiapublishinggurus.com'));
        $this->assertSame('ebook', $s('kindlepublicationcentre.com'));
        $this->assertSame('website', $s('valuedwebdesigners.com'));
        $this->assertSame('website', $s('websitecruise.com'));
        $this->assertSame('website', $s('digitaltunnel.us'));
        $this->assertSame('website', $s('logocruise.com.au'));
    }

    public function test_expired_token_marks_the_connection_as_needing_reconnect(): void
    {
        $integration = $this->connect();
        Http::fake(['websitecruise.zendesk.com/api/v2/chat/*' => Http::response([], 401)]);

        $this->postJson("/api/integrations/{$integration->id}/sync")->assertStatus(422);
        $this->assertSame('error', $integration->fresh()->status);
    }
}

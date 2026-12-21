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

    public function test_import_pulls_chats_in_batches_and_tags_won_and_lost(): void
    {
        $integration = $this->connect();
        $base = 'https://websitecruise.zendesk.com/api/v2/chat';
        $msg = fn ($nick, $name, $text) => ['type' => 'chat.msg', 'nick' => $nick, 'name' => $name, 'msg' => $text, 'timestamp' => '2026-11-01T10:00:00Z'];

        Http::fake([
            'websitecruise.zendesk.com/api/v2/chat/chats/search?q=type%3Achat' => Http::response([
                'results' => [['id' => 'c1'], ['id' => 'c2']], 'next_url' => "$base/chats/search?q=type%3Achat&cursor=p2",
            ]),
            'websitecruise.zendesk.com/api/v2/chat/chats/search?q=type%3Achat&cursor=p2' => Http::response([
                'results' => [['id' => 'c3']], 'next_url' => null,
            ]),
            'websitecruise.zendesk.com/api/v2/chat/chats?ids=c1%2Cc2' => Http::response(['docs' => [
                'c1' => ['id' => 'c1', 'type' => 'chat', 'department_name' => 'PageCraft E-books', 'tags' => ['Sale', 'ebook'],
                    'visitor' => ['name' => 'Ann', 'email' => 'ann@x.com'], 'agent_names' => ['Harry'], 'timestamp' => '2026-11-01T10:00:00Z',
                    'history' => [$msg('visitor:1', 'Ann', 'can you write my ebook?'), $msg('agent:9', 'Harry', 'yes! what is it about?'), ['type' => 'chat.memberjoin']]],
                'c2' => ['id' => 'c2', 'type' => 'chat', 'department_name' => 'PageCraft E-books', 'tags' => [],
                    'visitor' => ['name' => 'Bob'], 'history' => [$msg('visitor:2', 'Bob', 'how much?'), $msg('agent:9', 'Harry', '£399')]],
            ]]),
            'websitecruise.zendesk.com/api/v2/chat/chats?ids=c3' => Http::response(['docs' => [
                'c3' => ['id' => 'c3', 'type' => 'chat', 'history' => [$msg('visitor:3', 'Cy', 'hello?')]],
            ]]),
        ]);

        $this->postJson("/api/integrations/{$integration->id}/sync")->assertOk()
            ->assertJsonPath('imported', 2)->assertJsonPath('done', false);
        $this->postJson("/api/integrations/{$integration->id}/sync")->assertOk()
            ->assertJsonPath('imported', 1)->assertJsonPath('done', true)
            ->assertJsonPath('integration.chats', 3)
            ->assertJsonPath('integration.won', 1)
            ->assertJsonPath('integration.lost', 1)
            ->assertJsonPath('integration.unknown', 1)
            ->assertJsonPath('integration.departments.PageCraft E-books', 2);

        $c1 = $integration->chats()->where('zendesk_id', 'c1')->first();
        $this->assertSame(['visitor', 'agent'], array_column($c1->transcript, 'author'));

        // A website-only account trains the website brain whatever the department.
        $this->putJson("/api/integrations/{$integration->id}", ['category' => 'website'])->assertOk()->assertJsonPath('category', 'website');
        $this->assertSame('website', $integration->fresh()->categoryFor('PageCraft E-books'));

        // A mixed account uses the per-department choice.
        $this->putJson("/api/integrations/{$integration->id}", ['category' => 'mixed', 'department_categories' => ['PageCraft E-books' => 'ebook']])
            ->assertOk()->assertJsonPath('department_categories.PageCraft E-books', 'ebook');
        $this->assertSame('ebook', $integration->fresh()->categoryFor('PageCraft E-books'));
        $this->assertNull($integration->fresh()->categoryFor('Unknown dept'));

        // Change what counts as sold: now nothing is won.
        $this->putJson("/api/integrations/{$integration->id}", ['won_tags' => ['paid']])
            ->assertOk()->assertJsonPath('won', 0)->assertJsonPath('lost', 2);
    }

    public function test_expired_token_marks_the_connection_as_needing_reconnect(): void
    {
        $integration = $this->connect();
        Http::fake(['websitecruise.zendesk.com/api/v2/chat/*' => Http::response([], 401)]);

        $this->postJson("/api/integrations/{$integration->id}/sync")->assertStatus(422);
        $this->assertSame('error', $integration->fresh()->status);
    }
}

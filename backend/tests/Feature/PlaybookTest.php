<?php

namespace Tests\Feature;

use App\Models\Integration;
use App\Models\PlaybookEntry;
use App\Models\Region;
use App\Models\ZendeskChat;
use Illuminate\Support\Facades\Http;

class PlaybookTest extends ApiTestCase
{
    private Integration $zd;

    protected function setUp(): void
    {
        parent::setUp();
        $this->zd = Integration::create([
            'subdomain' => 'websitecruise', 'region_id' => Region::where('code', 'US')->value('id'),
            'client_id' => 'a', 'client_secret' => 'b', 'access_token' => 't', 'redirect_uri' => 'https://x', 'status' => 'connected', 'category' => 'mixed',
        ]);
        $t = fn ($n) => collect(range(1, $n))->map(fn ($i) => ['author' => $i % 2 ? 'visitor' : 'agent', 'name' => $i % 2 ? 'V' : 'Rep', 'text' => "line $i", 'at' => null])->all();
        foreach ([['a@x.com', 'z1', 8], ['b@x.com', 'z2', 6], ['c@x.com', 'z3', 10], ['d@x.com', 'z4', 12], [null, 'z5', 9]] as [$email, $zid, $n]) {
            ZendeskChat::create([
                'integration_id' => $this->zd->id, 'zendesk_id' => $zid, 'visitor_email' => $email, 'transcript' => $t($n),
                'message_count' => $n, 'agent_message_count' => intdiv($n, 2), 'outcome' => 'lost', 'category' => 'ebook', 'tags' => [],
            ]);
        }
    }

    private function fakeClaude(): void
    {
        Http::fake(['api.anthropic.com/*' => function ($request) {
            $isPlaybook = $request['model'] === config('services.anthropic.playbook_model');
            $text = $isPlaybook
                ? json_encode(['entries' => [
                    ['section' => 'discovery', 'title' => 'Ask the deadline early', 'guidance' => 'Winning reps ask when the book is needed within the first few messages.', 'examples' => ['when do you need it by?'], 'source_chats' => [1, 2, 999]],
                    ['section' => 'objection', 'title' => '"Too expensive"', 'guidance' => 'Offer the split payment.', 'examples' => ['we can split it in two'], 'source_chats' => [3]],
                    ['section' => 'nonsense', 'title' => 'Bad section', 'guidance' => 'Goes to tone.'],
                    ['section' => 'closing', 'title' => '', 'guidance' => 'Skipped: no title'],
                ]])
                : "```json\n".json_encode(['customer_need' => '30 page ebook', 'rep_opener' => 'hey! happy to help', 'objections' => [], 'why_it_won_or_lost' => 'fast reply'])."\n```";

            return Http::response(['content' => [['type' => 'text', 'text' => $text]]]);
        }]);
    }

    public function test_team_list_marks_chats_won_and_survives_re_marking(): void
    {
        $this->asAdmin();

        $res = $this->postJson('/api/playbook/won', ['items' => ['A@x.com', 'b@x.com ', 'https://websitecruise.zendesk.com/chat/agent#chats/z3', 'nobody@x.com', '']])
            ->assertOk()->assertJsonPath('matched', 3);
        $this->assertSame(['nobody@x.com'], $res->json('unmatched'));
        $this->assertSame(3, ZendeskChat::where('outcome', 'won')->where('won_manual', true)->count());

        // Changing the sold tags must not undo the team's picks.
        $this->putJson("/api/integrations/{$this->zd->id}", ['won_tags' => ['paid']])->assertOk()->assertJsonPath('won', 3);
    }

    public function test_reading_chats_needs_the_api_key(): void
    {
        $this->asAdmin();
        config(['services.anthropic.key' => null]);

        $this->getJson('/api/playbook?category=ebook&region=US')->assertOk()->assertJsonPath('status.ai_ready', false);
        $this->postJson('/api/playbook/analyze', ['category' => 'ebook', 'region' => 'US'])
            ->assertStatus(422)->assertJsonPath('message', 'Add the Anthropic API key (repo secret ANTHROPIC_API_KEY) to turn on chat reading.');
    }

    public function test_read_chats_then_write_and_review_the_playbook(): void
    {
        $this->asAdmin();
        config(['services.anthropic.key' => 'sk-test']);
        $this->fakeClaude();
        $this->postJson('/api/playbook/won', ['items' => ['a@x.com', 'b@x.com', 'c@x.com']])->assertOk();

        $this->postJson('/api/playbook/build', ['category' => 'ebook', 'region' => 'US'])->assertStatus(422); // nothing read yet

        $res = $this->postJson('/api/playbook/analyze', ['category' => 'ebook', 'region' => 'US'])->assertOk();
        $res->assertJsonPath('won_total', 3)->assertJsonPath('won_read', 3)->assertJsonPath('lost_read', 2)->assertJsonPath('lost_target', 2);
        Http::assertSent(fn ($r) => $r->hasHeader('x-api-key', 'sk-test') && str_contains($r['messages'][0]['content'], 'The customer BOUGHT'));

        $this->postJson('/api/playbook/build', ['category' => 'ebook', 'region' => 'US'])->assertOk()->assertJsonPath('entries', 3);

        $show = $this->getJson('/api/playbook?category=ebook&region=US')->assertOk();
        $this->assertSame(['discovery', 'objection', 'tone'], collect($show->json('entries'))->pluck('section')->sort()->values()->all());
        $deadline = PlaybookEntry::where('title', 'Ask the deadline early')->firstOrFail();
        $this->assertNotContains(999, $deadline->source_chat_ids); // unknown chat ids dropped

        // Approve one, rebuild: approved stays, drafts are replaced.
        $this->putJson("/api/playbook/entries/{$deadline->id}", ['status' => 'approved'])->assertOk();
        $this->postJson('/api/playbook/build', ['category' => 'ebook', 'region' => 'US'])->assertOk();
        $this->assertSame(1, PlaybookEntry::where('status', 'approved')->count());
        $this->assertSame(3, PlaybookEntry::where('status', 'draft')->count());

        // Reps can view but not change.
        $this->asRep();
        $this->getJson('/api/playbook?category=ebook&region=US')->assertOk();
        $this->postJson('/api/playbook/analyze', ['category' => 'ebook', 'region' => 'US'])->assertForbidden();
        $this->putJson("/api/playbook/entries/{$deadline->id}", ['status' => 'draft'])->assertForbidden();
    }

    public function test_export_removes_personal_details_and_import_loads_a_playbook(): void
    {
        $this->asAdmin();
        ZendeskChat::create([
            'integration_id' => $this->zd->id, 'zendesk_id' => 'zx', 'visitor_name' => 'Sarah Jones', 'agent_names' => ['Harry Smith'],
            'visitor_email' => 's@x.com', 'outcome' => 'won', 'won_manual' => true, 'category' => 'ebook', 'message_count' => 4, 'agent_message_count' => 2, 'tags' => [],
            'transcript' => [
                ['author' => 'visitor', 'text' => 'Hi I am Sarah, email sarah.j@gmail.com, call +1 (415) 555-0199'],
                ['author' => 'agent', 'text' => 'Hey Sarah! Harry here. Pay at https://digital-payutility.com/pay/88123 or see bookwritingleague.com/samples'],
                ['author' => 'visitor', 'text' => 'my card 4242 4242 4242 4242 ok'],
                ['author' => 'agent', 'text' => 'thanks, 50% now and the rest on delivery'],
            ],
        ]);

        $res = $this->get('/api/playbook/export?category=ebook&region=US')->assertOk();
        $this->assertStringContainsString('attachment; filename="training-chats-US-ebook-', $res->headers->get('Content-Disposition'));
        $chat = collect($res->json('won'))->firstWhere('chat', ZendeskChat::where('zendesk_id', 'zx')->value('id'));
        $text = json_encode($chat['transcript']);

        foreach (['Sarah', 'Harry', 'sarah.j@gmail.com', '555-0199', '4242', 'digital-payutility', 'bookwritingleague'] as $leak) {
            $this->assertStringNotContainsString($leak, $text, "leaked: $leak");
        }
        $this->assertStringContainsString('[payment link]', $text);
        $this->assertStringContainsString('[link]', $text);
        $this->assertStringContainsString('50% now', $text);
        $this->assertSame('REP', $chat['transcript'][1]['who']);
        $this->assertTrue($chat['picked_by_team']);

        $this->postJson('/api/playbook/import', ['category' => 'ebook', 'region' => 'US', 'entries' => [
            ['section' => 'pricing', 'title' => 'Offer 50/50', 'guidance' => 'Half now, half on delivery.', 'examples' => ['50% now and the rest on delivery'], 'source_chats' => [1]],
            ['section' => 'closing', 'title' => '', 'guidance' => 'skipped'],
        ]])->assertOk()->assertJsonPath('imported', 1);
        $this->assertSame('pricing', PlaybookEntry::firstOrFail()->section);

        $this->asRep();
        $this->get('/api/playbook/export?category=ebook&region=US')->assertForbidden();
    }
}

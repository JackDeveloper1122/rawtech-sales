<?php

namespace Tests\Feature;

class DashboardTest extends ApiTestCase
{
    public function test_home_shows_stats_attention_and_team(): void
    {
        $this->asRep();

        $res = $this->getJson('/api/home')->assertOk()
            ->assertJsonStructure(['stats' => ['chats', 'handled_by_ai', 'taken_over', 'won', 'revenue'], 'attention', 'team']);

        $why = collect($res->json('attention'))->pluck('why', 'visitor');
        $this->assertStringContainsString('Price approval', $why['Tom Hughes']);
        $this->assertStringContainsString('Hot lead', $why['Mike R.']);
        $this->assertContains('Charlotte (AI)', collect($res->json('team'))->pluck('name'));
    }

    public function test_visitors_are_split_into_served_and_browsing(): void
    {
        $this->asRep();

        $res = $this->getJson('/api/visitors')->assertOk();
        $served = collect($res->json('served'))->pluck('name');

        $this->assertEqualsCanonicalizing(['Tom Hughes', 'Jess T.', 'Mike R.'], $served->all());
        $this->assertCount(3, $res->json('browsing'));
        $this->assertSame('Ryan', collect($res->json('served'))->firstWhere('name', 'Mike R.')['served_by']);
    }

    public function test_history_search_finds_by_message_text(): void
    {
        $this->asRep();

        $res = $this->getJson('/api/history?q=roofing')->assertOk();
        $mike = collect($res->json('data'))->firstWhere('visitor', 'Mike R.');
        $this->assertStringContainsString('roofing', $mike['preview']);

        $won = $this->getJson('/api/history?status=won')->assertOk();
        $this->assertSame(3, $won->json('meta.total'));
    }

    public function test_monitor_lists_brands(): void
    {
        $this->asRep();

        $this->getJson('/api/monitor?range=7d')->assertOk()->assertJsonCount(6, 'brands')
            ->assertJsonStructure(['stats' => ['chats', 'open', 'taken_over', 'won', 'unanswered'], 'team' => [['id', 'name', 'kind', 'presence']]]);
    }
}

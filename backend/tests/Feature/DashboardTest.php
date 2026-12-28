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

    public function test_a_chat_won_after_midnight_karachi_time_shows_in_todays_stats(): void
    {
        // 00:30 in Karachi = 19:30 UTC the day before: the case that used to be missed.
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-29 00:30', 'Asia/Karachi'));
        $this->asAdmin();
        $before = $this->getJson('/api/home')->assertOk()->json('stats.won');

        $c = \App\Models\Conversation::where('status', 'open')->firstOrFail();
        $c->update(['created_at' => now()->subMinutes(10)]);
        $this->postJson("/api/conversations/{$c->id}/close", ['outcome' => 'won', 'amount' => 49900])->assertOk();

        $home = $this->getJson('/api/home')->assertOk();
        $this->assertSame($before + 1, $home->json('stats.won'));
        $this->assertNotEmpty($home->json('stats.revenue'));
        $this->assertSame($before + 1, $this->getJson('/api/monitor?range=today')->assertOk()->json('stats.won'));
    }
}

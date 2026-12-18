<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Visitor;

class ConversationTest extends ApiTestCase
{
    private function chatOf(string $publicId): Conversation
    {
        return Visitor::where('public_id', $publicId)->firstOrFail()->conversations()->where('status', 'open')->firstOrFail();
    }

    public function test_conversation_shows_messages_and_pending_approval(): void
    {
        $this->asRep();
        $chat = $this->chatOf('v-4821');

        $res = $this->getJson("/api/conversations/{$chat->id}")->assertOk()
            ->assertJsonPath('owner', 'agent')
            ->assertJsonPath('ai_agent', 'Charlotte')
            ->assertJsonPath('approval.needs_approval', true)
            ->assertJsonCount(5, 'messages');

        $this->assertSame('Charlotte (AI)', $res->json('messages.1.name'));
        $this->assertStringContainsString('Pro plan £399', $res->json('approval.breakdown'));
    }

    public function test_rep_must_take_over_before_replying(): void
    {
        $harry = $this->asRep();
        $chat = $this->chatOf('v-4821');

        $this->postJson("/api/conversations/{$chat->id}/reply", ['text' => 'hello'])->assertStatus(409);

        $this->postJson("/api/conversations/{$chat->id}/take-over")->assertOk()->assertJsonPath('owner', 'human');
        $this->postJson("/api/conversations/{$chat->id}/reply", ['text' => 'hey Tom, Harry here'])
            ->assertOk()->assertJsonPath('messages.5.author', 'human')->assertJsonPath('messages.5.name', 'Harry');

        $this->assertSame($harry->id, $chat->fresh()->user_id);

        $this->postJson("/api/conversations/{$chat->id}/hand-back")->assertOk()->assertJsonPath('owner', 'agent');
    }

    public function test_approve_clears_the_approval_and_logs_a_note(): void
    {
        $this->asRep();
        $chat = $this->chatOf('v-4821');

        $this->postJson("/api/conversations/{$chat->id}/approve")->assertOk()
            ->assertJsonPath('approval', null)
            ->assertJsonPath('messages.5.author', 'note');

        $this->postJson("/api/conversations/{$chat->id}/approve")->assertStatus(409);
    }

    public function test_notes_are_allowed_while_ai_is_replying(): void
    {
        $this->asRep();
        $chat = $this->chatOf('v-4819');

        $this->postJson("/api/conversations/{$chat->id}/note", ['text' => 'send the coaching samples'])
            ->assertOk()->assertJsonPath('owner', 'agent')->assertJsonPath('messages.5.author', 'note');
    }

    public function test_closing_as_won_records_the_amount(): void
    {
        $this->asRep('Ryan');
        $chat = $this->chatOf('v-4817');

        $this->postJson("/api/conversations/{$chat->id}/close", ['outcome' => 'won'])->assertStatus(422);
        $this->postJson("/api/conversations/{$chat->id}/close", ['outcome' => 'won', 'amount' => 320000])
            ->assertOk()->assertJsonPath('status', 'won')->assertJsonPath('won_amount', '$3,200');

        $this->postJson("/api/conversations/{$chat->id}/take-over")->assertStatus(409);
    }

    public function test_visitor_details_can_be_edited(): void
    {
        $this->asRep();

        $this->patchJson('/api/visitors/v-4821', ['email' => 'tom@studio.co.uk', 'tags' => ['ebook', 'vip']])
            ->assertOk()->assertJsonPath('email', 'tom@studio.co.uk')->assertJsonPath('tags.1', 'vip');
    }
}

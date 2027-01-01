<?php

namespace Tests\Feature;

use App\Models\AiUsage;
use App\Models\Brand;
use App\Models\Conversation;
use App\Services\Ai\SalesAgent;
use App\Services\Ai\Timing;
use Illuminate\Support\Facades\Http;

class WidgetTest extends ApiTestCase
{
    private const KEY = 'inkwell'; // US e-book demo brand (Emily)

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.anthropic.key' => 'test-key', 'services.gemini.key' => null, 'services.ai.provider' => 'auto']);
    }

    /** Fake Claude so every reply returns this JSON. */
    private function fakeClaude(array $reply): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response([
            'content' => [['type' => 'text', 'text' => json_encode($reply)]],
            'usage' => ['input_tokens' => 1200, 'cache_read_input_tokens' => 3000, 'output_tokens' => 90],
        ])]);
    }

    private function w(string $path, array $body, string $origin = 'https://inkwellwriters.com')
    {
        return $this->withHeaders(['Origin' => $origin])->postJson('/w/'.self::KEY.$path, $body);
    }

    private function start(): string
    {
        return $this->w('/session', ['page' => 'https://inkwellwriters.com/pricing', 'title' => 'Pricing | Inkwell', 'referrer' => 'https://www.bing.com/'])
            ->assertOk()->json('token');
    }

    public function test_session_starts_and_resumes_with_the_same_visitor(): void
    {
        $res = $this->w('/session', ['page' => 'https://inkwellwriters.com/', 'title' => 'Home'])->assertOk()
            ->assertJsonPath('agent', 'Emily')
            ->assertJsonPath('brand', 'Inkwell Writers')
            ->assertJsonPath('messages', []);
        $token = $res->json('token');
        $this->assertSame(40, strlen($token));
        $this->assertSame('Senior Book Consultant', $res->json('title'));
        $this->assertSame('Chat Now', $res->json('header'));
        $this->assertSame('Hi, this is Emily. Is your manuscript ready to get published?', $res->json('greeting'));
        $this->assertStringNotContainsStringIgnoringCase(' AI', json_encode($res->json()));

        $again = $this->w('/session', ['token' => $token, 'page' => 'https://inkwellwriters.com/pricing', 'title' => 'Pricing'])->assertOk();
        $this->assertNull($again->json('token'));
        $this->assertSame($res->json('visitor'), $again->json('visitor'));
        $this->assertSame(['Home', 'Pricing'], \App\Models\Visitor::where('public_id', $res->json('visitor'))->first()->path);
    }

    public function test_device_page_and_referrer_are_tracked(): void
    {
        $res = $this->withHeaders(['Origin' => 'https://inkwellwriters.com', 'User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1', 'X-Forwarded-For' => '8.8.8.8'])
            ->postJson('/w/'.self::KEY.'/session', ['page' => 'https://inkwellwriters.com/pricing', 'title' => 'Pricing | Inkwell', 'referrer' => 'https://www.google.com/'])->assertOk();
        $v = \App\Models\Visitor::where('public_id', $res->json('visitor'))->first();
        $this->assertSame('8.8.8.8', $v->ip);
        $this->assertSame('iOS', $v->os);
        $this->assertSame('Mobile', $v->device);
        $this->assertStringStartsWith('Safari', $v->browser);
        $this->assertSame('Pricing | Inkwell', $v->current_title);
        $this->assertSame('https://www.google.com/', $v->referrer);

        $this->asRep('Megan');
        $row = collect($this->getJson('/api/visitors')->assertOk()->json('browsing'))->firstWhere('id', $v->public_id);
        $this->assertSame('Pricing | Inkwell', $row['viewing']);
        $this->assertSame('8.8.8.8', $row['ip']);
        $this->assertTrue($row['online']);
    }

    public function test_other_sites_cannot_use_the_brand_chat(): void
    {
        $this->w('/session', ['page' => 'https://evil.example/'], 'https://evil.example')->assertForbidden();
        $this->w('/session', ['page' => 'https://blog.inkwellwriters.com/'], 'https://blog.inkwellwriters.com')->assertOk();
        config(['app.frontend_url' => 'https://rt-sales.websitedemolink.xyz']);
        $this->w('/session', ['page' => 'x'], 'https://rt-sales.websitedemolink.xyz')->assertOk(); // dashboard test page

        // A draft brand only works on the test page.
        Brand::where('public_key', self::KEY)->update(['status' => 'draft']);
        $this->w('/session', ['page' => 'x'])->assertForbidden();
        $this->w('/session', ['page' => 'x'], 'https://rt-sales.websitedemolink.xyz')->assertOk();
    }

    public function test_agent_replies_with_human_timing_and_scores_the_lead(): void
    {
        $this->fakeClaude([
            'messages' => ['hey Sarah! congrats on finishing it', 'is this your first book?'],
            'lead' => ['need' => 'Publish a finished novel', 'stage' => 'discovery', 'budget' => ''],
            'contact' => ['name' => 'Sarah', 'email' => null, 'phone' => null],
            'score' => 40,
            'handoff' => null,
        ]);
        $token = $this->start();

        $sent = $this->w('/messages', ['token' => $token, 'text' => 'hi im Sarah, my manuscript is finished and I want to publish it'])->assertOk();
        $this->assertSame('agent', $sent->json('messages.0.from'));   // greeting
        $this->assertSame('agent', $sent->json('messages.1.from'));   // second welcome message
        $this->assertSame('me', $sent->json('messages.2.from'));

        $chat = Conversation::latest('id')->first();
        $this->assertTrue($chat->reply_due_at->isFuture(), 'reply waits a few seconds, like a person reading');

        // Too early: no AI call yet.
        $this->w('/poll', ['token' => $token, 'after' => 0])->assertOk();
        Http::assertNothingSent();

        // After the reading delay the agent answers, but the bubbles appear only after "typing".
        $this->travel(10)->seconds();
        $poll = $this->w('/poll', ['token' => $token, 'after' => $sent->json('messages.2.id')])->assertOk()
            ->assertJsonPath('typing', true)
            ->assertJsonPath('messages', []);
        Http::assertSentCount(1);
        $this->assertSame(2, $chat->messages()->where('author', 'agent')->where('sent_at', '>', now())->count());

        $this->travel(25)->seconds(); // delivered, but not yet 30s of silence (no follow-up)
        $poll = $this->w('/poll', ['token' => $token, 'after' => $sent->json('messages.2.id')])->assertOk()
            ->assertJsonPath('typing', false)
            ->assertJsonCount(2, 'messages')
            ->assertJsonPath('messages.0.name', 'Emily');

        $visitor = $chat->visitor->fresh();
        $this->assertSame('Sarah', $visitor->name);
        $this->assertSame('Publish a finished novel', $visitor->lead['need']);
        $this->assertGreaterThan(0, $visitor->lead_score);
        $this->assertSame(1, AiUsage::count());
        $this->assertGreaterThan(0, AiUsage::first()->cost_micros);

        // The system prompt carries the honesty rules and the brand's plans.
        Http::assertSent(fn ($req) => str_contains($req['system'][0]['text'], 'never deny it or claim to be human')
            && str_contains($req['system'][0]['text'], 'Inkwell Writers'));
    }

    public function test_quick_messages_get_one_reply(): void
    {
        $this->fakeClaude(['messages' => ['sure!'], 'handoff' => null]);
        $token = $this->start();
        $this->w('/messages', ['token' => $token, 'text' => 'hi'])->assertOk();
        $this->travel(1)->seconds();
        $this->w('/messages', ['token' => $token, 'text' => 'how much is publishing?'])->assertOk();
        $this->travel(15)->seconds();
        $this->w('/poll', ['token' => $token])->assertOk();
        $this->w('/poll', ['token' => $token])->assertOk();
        Http::assertSentCount(1);
    }

    public function test_agent_never_claims_to_be_human(): void
    {
        $this->fakeClaude(['messages' => ["No I'm not a bot, I'm a real person :)", 'how can I help with your book?'], 'handoff' => null]);
        $token = $this->start();
        $this->w('/messages', ['token' => $token, 'text' => 'is this ai?']);
        $this->travel(10)->seconds();
        $this->w('/poll', ['token' => $token]);

        $bodies = Conversation::latest('id')->first()->messages()->where('author', 'agent')->pluck('body')->all();
        $this->assertNotContains("No I'm not a bot, I'm a real person :)", $bodies);
        $this->assertStringContainsString("I'm the team's virtual assistant", implode(' ', $bodies));
        $this->assertSame('asked_for_human', Conversation::latest('id')->first()->needs_rep, 'a rep is called in');
        $this->assertTrue(SalesAgent::deniesBeingAi('this is not AI'));
        $this->assertFalse(SalesAgent::deniesBeingAi("I'm an AI assistant for Inkwell, a person can join anytime"));
    }

    public function test_price_below_the_floor_goes_to_a_rep(): void
    {
        $brand = Brand::where('public_key', self::KEY)->first();
        $brand->plans()->update(['floor' => \DB::raw('price - 5000')]); // e.g. Starter $249, lowest $199

        $this->fakeClaude(['messages' => ['ok I can do the Starter for $99'], 'handoff' => null]);
        $token = $this->start();
        $this->w('/messages', ['token' => $token, 'text' => 'can you do it for $99?']);
        $this->travel(10)->seconds();
        $this->w('/poll', ['token' => $token]);

        $chat = Conversation::latest('id')->first();
        $this->assertSame('approval', $chat->needs_rep);
        $this->assertFalse($chat->messages()->where('body', 'like', '%$99%')->where('author', 'agent')->exists());
        $this->assertTrue($chat->messages()->where('author', 'agent')->where('body', 'like', '%lowest I can do%')->exists());
        $this->assertFalse($chat->messages()->where('author', 'agent')->where('body', 'like', '%billing%')->exists());
        $this->assertTrue($chat->messages()->where('author', 'note')->exists());
    }

    public function test_handoff_with_amount_creates_an_approval_and_shows_on_home(): void
    {
        $this->fakeClaude([
            'messages' => ['For 70 pages with publishing on 3 platforms it comes to $520 total.'],
            'handoff' => ['reason' => 'custom_quote', 'note' => 'Wants Pro + 30 extra pages', 'amount' => 520, 'plan' => 'Pro + 30 pages'],
            'score' => 85,
        ]);
        $token = $this->start();
        $this->w('/messages', ['token' => $token, 'text' => 'I need 70 pages, ready to start today, what would that be?']);
        $this->travel(10)->seconds();
        $this->w('/poll', ['token' => $token]);

        $chat = Conversation::latest('id')->first();
        $this->assertSame(52000, $chat->pending_approval['amount']);
        $this->assertGreaterThanOrEqual(50, $chat->visitor->fresh()->lead_score);

        $this->asRep('Megan');
        $why = collect($this->getJson('/api/home')->assertOk()->json('attention'))->firstWhere('conversation_id', $chat->id);
        $this->assertStringContainsString('$520', $why['why']);

        // Approving lets the agent tell the visitor straight away.
        $this->postJson("/api/conversations/{$chat->id}/approve")->assertOk()->assertJsonPath('needs_rep', null);
        $this->assertNotNull($chat->fresh()->reply_due_at);
    }

    public function test_take_over_removes_bubbles_still_being_typed(): void
    {
        $this->fakeClaude(['messages' => ['one', 'two', 'three'], 'handoff' => null]);
        $token = $this->start();
        $this->w('/messages', ['token' => $token, 'text' => 'hello there']);
        $this->travel(10)->seconds();
        $this->w('/poll', ['token' => $token]);

        $chat = Conversation::latest('id')->first();
        $this->assertSame(2, $chat->messages()->where('author', 'agent')->where('sent_at', '>', now())->count()); // one+two+three, then the book question

        $this->asRep('Megan');
        $this->postJson("/api/conversations/{$chat->id}/take-over")->assertOk()->assertJsonPath('owner', 'human');
        $this->assertSame(0, $chat->messages()->where('author', 'agent')->where('sent_at', '>', now())->count());

        $this->postJson("/api/conversations/{$chat->id}/reply", ['text' => 'hey! I can help with that'])->assertOk();
        $poll = $this->w('/poll', ['token' => $token])->assertOk();
        $last = collect($poll->json('messages'))->last();
        $this->assertSame('hey! I can help with that', $last['text']);
        $this->assertSame('Emily', $last['name'], 'reps reply under the same chat name, no "joined" message');

        // While a rep owns the chat, the AI stays quiet.
        $this->w('/messages', ['token' => $token, 'text' => 'great']);
        $this->travel(20)->seconds();
        $this->w('/poll', ['token' => $token]);
        Http::assertSentCount(1);
    }

    public function test_without_an_ai_key_the_chat_goes_to_reps(): void
    {
        config(['services.anthropic.key' => null]);
        Http::fake();
        $token = $this->start();
        $this->w('/messages', ['token' => $token, 'text' => 'hi']);
        $this->travel(10)->seconds();
        $this->w('/poll', ['token' => $token]);

        $chat = Conversation::latest('id')->first();
        $this->assertSame('no_ai', $chat->needs_rep);
        $this->assertSame(3, $chat->messages()->where('author', 'agent')->count()); // 2 greetings + "getting a colleague"
        Http::assertNothingSent();
    }

    public function test_budget_cap_stops_the_ai(): void
    {
        Http::fake();
        AiUsage::create(['provider' => 'anthropic', 'model' => 'claude-haiku-5-5', 'cost_micros' => 46_000_000, 'created_at' => now()]);
        $token = $this->start();
        $this->w('/messages', ['token' => $token, 'text' => 'hi']);
        $this->travel(10)->seconds();
        $this->w('/poll', ['token' => $token]);

        $this->assertSame('budget', Conversation::latest('id')->first()->needs_rep);
        Http::assertNothingSent();

        $this->asAdmin();
        $this->getJson('/api/settings/ai')->assertOk()->assertJsonPath('budget.level', 'stop')->assertJsonPath('provider', 'anthropic');
        $this->putJson('/api/settings/ai', ['monthly_budget_usd' => 100])->assertOk()->assertJsonPath('budget.level', 'ok');
    }

    public function test_visitor_can_end_the_chat(): void
    {
        $this->fakeClaude(['messages' => ['ok']]);
        $token = $this->start();
        $this->w('/messages', ['token' => $token, 'text' => 'hello']);
        $this->w('/end', ['token' => $token])->assertOk();
        $this->assertSame('closed', Conversation::latest('id')->first()->status);
    }

    public function test_paused_brand_hides_the_chat_and_bad_tokens_are_rejected(): void
    {
        $this->w('/poll', ['token' => str_repeat('x', 40)])->assertUnauthorized();
        Brand::where('public_key', self::KEY)->update(['status' => 'paused']);
        $this->w('/session', ['page' => 'x'])->assertNotFound();
    }

    public function test_plan_floor_must_not_be_above_the_price(): void
    {
        $this->asAdmin();
        $brand = Brand::where('public_key', self::KEY)->first();
        $body = ['name' => $brand->name, 'url' => $brand->url, 'category' => 'ebook', 'region' => 'US'];

        $this->putJson("/api/brands/{$brand->id}", $body + ['plans' => [['name' => 'Starter', 'price' => 29900, 'floor' => 39900]]])->assertStatus(422);
        $this->putJson("/api/brands/{$brand->id}", $body + ['plans' => [['name' => 'Starter', 'price' => 29900, 'floor' => 19900]], 'profile' => ['about' => 'We publish books.']])
            ->assertOk()->assertJsonPath('plans.0.floor_text', '$199');
    }

    public function test_email_and_phone_are_saved_from_what_the_visitor_types(): void
    {
        $this->fakeClaude(['messages' => ['thanks Mike!'], 'handoff' => null]);
        $token = $this->start();
        $this->w('/messages', ['token' => $token, 'text' => 'sure its mike.r@gmail.com and 213-555-0199'])->assertOk();

        $v = Conversation::latest('id')->first()->visitor;
        $this->assertSame('mike.r@gmail.com', $v->email);
        $this->assertSame('213-555-0199', $v->phone);
    }

    public function test_contact_details_are_asked_at_the_right_moment(): void
    {
        $reply = fn (array $r) => ['content' => [['type' => 'text', 'text' => json_encode($r)]], 'usage' => ['input_tokens' => 10, 'output_tokens' => 5]];
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push($reply(['messages' => ['Nice! What genre is it?']]))
            ->push($reply(['messages' => ['Fantasy, love it. Is this your first book.']]))
            ->push($reply(['messages' => ['Nice to meet you Ann! Our plans start at $299.'], 'contact' => ['name' => 'Ann']]))]);
        $token = $this->start();
        $chat = fn () => Conversation::latest('id')->first();
        $last = fn () => $chat()->messages()->where('author', 'agent')->reorder('id', 'desc')->value('body');
        $say = function (string $text) use ($token) {
            $this->travel(30)->seconds();
            $this->w('/messages', ['token' => $token, 'text' => $text]);
            $this->travel(10)->seconds();
            $this->w('/poll', ['token' => $token]);
        };

        $say('hi i want to publish my book');
        $this->assertSame('Nice! What genre is it?', $last(), 'no ask in the first reply');

        $say('its a fantasy novel');
        $this->assertSame('May I know your name, by the way?', $last());

        $say('Ann. how much does it cost?');
        $this->assertStringContainsString('today\'s price', $last(), 'a quick question before the price, like the reps');
        $this->assertStringNotContainsString('$299', $last());
    }

    public function test_agent_never_claims_to_have_sent_a_payment_link(): void
    {
        $this->fakeClaude(['messages' => ['Here is the secure payment link for your $359 package.'], 'handoff' => null]);
        $token = $this->start();
        $this->w('/messages', ['token' => $token, 'text' => 'yes send me the payment link']);
        $this->travel(10)->seconds();
        $this->w('/poll', ['token' => $token]);

        $chat = Conversation::latest('id')->first();
        $bodies = $chat->messages()->where('author', 'agent')->pluck('body')->implode(' ');
        $this->assertStringNotContainsString('Here is the secure payment link', $bodies);
        $this->assertStringContainsString('getting your secure payment link ready', $bodies);
        $this->assertSame('ready_to_pay', $chat->needs_rep);
    }

    public function test_agent_never_claims_to_have_sent_an_email(): void
    {
        $this->fakeClaude(['messages' => ['Take all the time you need. I have emailed the details and pricing to you.'], 'handoff' => null]);
        $token = $this->start();
        $this->w('/messages', ['token' => $token, 'text' => 'I need time to think']);
        $this->travel(10)->seconds();
        $this->w('/poll', ['token' => $token]);

        $chat = Conversation::latest('id')->first();
        $bodies = $chat->messages()->where('author', 'agent')->pluck('body')->implode(' ');
        $this->assertStringNotContainsString('I have emailed', $bodies);
        $this->assertStringContainsString('sent to your email shortly', $bodies);
        $this->assertSame('send_details', $chat->needs_rep);
    }

    public function test_a_new_message_replaces_unsent_bubbles_with_one_reply(): void
    {
        $this->fakeClaude(['messages' => ['first reply', 'second bubble'], 'handoff' => null]);
        $token = $this->start();
        $this->w('/messages', ['token' => $token, 'text' => 'hello']);
        $this->travel(10)->seconds();
        $this->w('/poll', ['token' => $token]); // reply generated, still "being typed"
        $chat = Conversation::latest('id')->first();
        $this->assertGreaterThanOrEqual(1, $chat->messages()->where('author', 'agent')->where('sent_at', '>', now())->count());

        $this->w('/messages', ['token' => $token, 'text' => 'oh and one more thing']);
        $this->assertSame(0, $chat->messages()->where('author', 'agent')->where('sent_at', '>', now())->count());
    }

    public function test_broken_ai_replies_are_rescued(): void
    {
        $this->assertSame(['Hi Dan!', 'What genre?'], SalesAgent::readReply('{"messages": ["Hi Dan!", "What genre?"], "lead": {"ne')['messages']);
        $this->assertSame(['Nice to meet you.'], SalesAgent::readReply('Nice to meet you.')['messages']);
    }

    public function test_quiet_customer_gets_up_to_two_follow_ups(): void
    {
        $reply = fn (array $r) => ['content' => [['type' => 'text', 'text' => json_encode($r)]], 'usage' => ['input_tokens' => 10, 'output_tokens' => 5]];
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push($reply(['messages' => ['Nice! What genre is it?']]))
            ->push($reply(['messages' => ['Is it fiction or non-fiction? Either is fine.']]))
            ->push($reply(['messages' => ['No rush, I am here whenever you are ready.']]))]);
        $token = $this->start();
        $chat = fn () => Conversation::latest('id')->first();
        $agentCount = fn () => $chat()->messages()->where('author', 'agent')->count();

        $this->w('/messages', ['token' => $token, 'text' => 'hi i want to publish my book']);
        $this->travel(10)->seconds();
        $this->w('/poll', ['token' => $token]);          // the reply
        $this->travel(15)->seconds();
        $this->w('/poll', ['token' => $token]);          // reply delivered, too soon to nudge
        $base = $agentCount();

        $this->travel(20)->seconds();
        $this->w('/poll', ['token' => $token, 'typing' => true]); // typing: no nudge
        $this->assertSame($base, $agentCount());

        $this->travel(15)->seconds();
        $this->w('/poll', ['token' => $token]);          // 30s+ quiet: 1st follow-up
        $this->assertSame($base + 1, $agentCount());

        $this->travel(30)->seconds();
        $this->w('/poll', ['token' => $token]);          // too soon for the 2nd
        $this->assertSame($base + 1, $agentCount());

        $this->travel(70)->seconds();
        $this->w('/poll', ['token' => $token]);          // 2nd follow-up
        $this->assertSame($base + 2, $agentCount());

        $this->travel(300)->seconds();
        $this->w('/poll', ['token' => $token]);          // never a 3rd
        $this->assertSame($base + 2, $agentCount());
    }

    public function test_no_follow_up_when_a_rep_owns_the_chat(): void
    {
        $this->fakeClaude(['messages' => ['ok']]);
        $token = $this->start();
        $this->w('/messages', ['token' => $token, 'text' => 'hello']);
        $this->asRep('Megan');
        $chat = Conversation::latest('id')->first();
        $this->postJson("/api/conversations/{$chat->id}/take-over")->assertOk();
        $this->postJson("/api/conversations/{$chat->id}/reply", ['text' => 'hi there!'])->assertOk();
        $this->travel(200)->seconds();
        $this->w('/poll', ['token' => $token]);
        $this->assertSame(0, $chat->messages()->where('author', 'agent')->where('id', '>', $chat->messages()->where('author', 'human')->max('id'))->count());
    }

    public function test_busy_ai_is_retried_quietly(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push(['error' => ['message' => 'Rate limit exceeded']], 429)
            ->push(['error' => ['message' => 'Rate limit exceeded']], 429)
            ->push(['error' => ['message' => 'Rate limit exceeded']], 429)
            ->push(['content' => [['type' => 'text', 'text' => json_encode(['messages' => ['Hi! What genre is it?']])]], 'usage' => ['input_tokens' => 1, 'output_tokens' => 1]])]);
        $token = $this->start();
        $this->w('/messages', ['token' => $token, 'text' => 'hello']);
        $this->travel(10)->seconds();
        $this->w('/poll', ['token' => $token]);   // busy (with its own internal retry), try again later
        $chat = Conversation::latest('id')->first();
        $this->assertNotNull($chat->fresh()->reply_due_at);
        $this->assertNull($chat->fresh()->needs_rep, 'no hand-off just because the AI was busy');

        $this->travel(30)->seconds();
        $this->w('/poll', ['token' => $token]);
        $this->assertSame('Hi! What genre is it?', $chat->messages()->where('author', 'agent')->reorder('id', 'desc')->value('body'));
        $this->assertTrue(SalesAgent::isRateLimit('Gemini API error: Resource has been exhausted (e.g. check quota).'));
        $this->assertTrue(SalesAgent::isRateLimit('Gemini API error: This model is currently experiencing high demand. Please try again later.'));
    }

    public function test_replies_are_cleaned_of_ai_sounding_phrases(): void
    {
        $this->assertSame('Sure, we can help with that.', SalesAgent::humanize('Absolutely! Sure — we can help with that.'));
        $this->assertSame('I can help.', SalesAgent::humanize("I'd be happy to help. Let me know if you have any other questions!"));
        $this->assertSame('Nice to meet you Ann!', SalesAgent::humanize('Nice to meet you Ann! 😊 :)'));
    }

    public function test_timing_feels_human(): void
    {
        $short = Timing::typing('ok!');
        $long = Timing::typing(str_repeat('a', 300));
        $this->assertGreaterThanOrEqual(2.0, $short);
        $this->assertLessThanOrEqual(10.9, $long);
        $this->assertGreaterThan($short, $long);
        $this->assertLessThanOrEqual(7.0, Timing::readDelay(str_repeat('x', 2000)));

        $offsets = Timing::schedule(['first bubble', 'second one here']);
        $this->assertCount(2, $offsets);
        $this->assertGreaterThan($offsets[0], $offsets[1]);
    }

    public function test_price_waits_one_reply_for_the_discount_signup_then_plans_go_out(): void
    {
        $brand = Brand::where('public_key', self::KEY)->firstOrFail();
        $brand->plans()->orderBy('sort')->first()->update(['price' => 35900, 'regular_price' => 99900]);
        $reply = fn (array $r) => ['content' => [['type' => 'text', 'text' => json_encode($r)]], 'usage' => ['input_tokens' => 10, 'output_tokens' => 5]];
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push($reply(['messages' => ['Sure! Is this for Amazon or do you need printed copies too?']]))
            ->push($reply(['messages' => ['Got it, we are running a promotion today.']]))]);
        $token = $this->start();
        $chat = fn () => Conversation::latest('id')->first();
        $agent = fn () => $chat()->messages()->where('author', 'agent')->reorder('id', 'desc')->pluck('body')->implode("\n");
        $say = function (string $text) use ($token) {
            $this->travel(30)->seconds();
            $this->w('/messages', ['token' => $token, 'text' => $text]);
            $this->travel(15)->seconds();
            $this->w('/poll', ['token' => $token]);
        };

        $say('how much does it cost to publish?');
        $this->assertStringNotContainsString('$', $agent(), 'first reply asks a question instead of the price');

        $say('I would rather not share my number, too many junk calls');
        $this->assertStringContainsString('~~$999~~ **$359** with your coupon (64% OFF)', $agent(), 'plans go out after a refusal');
    }

    public function test_promotion_uses_real_slot_counts(): void
    {
        $brand = Brand::where('public_key', self::KEY)->firstOrFail();
        $brand->update(['profile' => array_merge($brand->profile ?? [], ['promo_slots' => 50, 'promo_booked' => 30])]);
        $this->start();
        Conversation::latest('id')->first()->forceFill(['brand_id' => $brand->id, 'status' => 'won', 'closed_at' => now()])->save();
        $promo = \App\Services\Ai\Promo::for($brand->fresh());
        $this->assertSame(31, $promo->booked);
        $this->assertSame(19, $promo->left());
        $this->assertStringContainsString('50 slots, 31 booked, 19 left', $promo->prompt());
        $this->assertContains('Happy Tuesday promotion', \App\Services\Ai\Promo::themes(\Carbon\Carbon::parse('2026-12-29')));
        $this->assertContains('New Year promotion', \App\Services\Ai\Promo::themes(\Carbon\Carbon::parse('2026-12-29')));
    }

    public function test_new_book_brands_get_the_reps_ladder_and_promo(): void
    {
        $admin = \App\Models\User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin, 'sanctum')->postJson('/api/brands', ['name' => 'Book Writers League', 'url' => 'https://bookwritersleague.example', 'category' => 'ebook', 'region' => 'AU'])->assertCreated();
        $b = Brand::where('name', 'Book Writers League')->firstOrFail();
        $this->assertStringContainsString('with your coupon', SalesAgent::planLines($b));
        $this->assertStringContainsString('Start with **', SalesAgent::planLines($b));
        $this->assertSame(50, (int) $b->profile['promo_slots']);
        $this->assertContains('Australia Day promotion', \App\Services\Ai\Promo::themes(\Carbon\Carbon::parse('2027-01-24'), 'AU'));
    }

    public function test_any_new_book_brand_gets_the_same_brain_with_local_voice(): void
    {
        $admin = \App\Models\User::factory()->create(['role' => 'admin']);
        foreach (['US' => ['Brainy US Books', 'American', 'awesome'], 'UK' => ['Brainy UK Books', 'British', 'cheers'], 'AU' => ['Brainy AU Books', 'Australian', 'no worries']] as $code => [$name, $spelling, $word]) {
            $this->actingAs($admin, 'sanctum')->postJson('/api/brands', ['name' => $name, 'url' => 'https://'.strtolower($code).'-brainy.example', 'category' => 'ebook', 'region' => $code])->assertCreated();
            $b = Brand::where('name', $name)->firstOrFail();
            $this->assertTrue($b->plans->contains(fn ($p) => str_contains($p->name, 'Ghostwriting')), "$code has a ghostwriting plan");
            $prompt = app(SalesAgent::class)->systemPrompt($b);
            $this->assertStringContainsString($name, $prompt);
            $this->assertStringContainsString("$spelling spelling", $prompt);
            $this->assertStringContainsString($word, $prompt);
            $this->assertStringContainsString('with your coupon', SalesAgent::planLines($b));
        }
    }

    public function test_book_brands_without_plans_get_the_brain_plan_list(): void
    {
        $b = Brand::where('public_key', self::KEY)->firstOrFail();
        $b->plans()->delete();
        $this->seed(\Database\Seeders\BookBrainPlansSeeder::class);
        $this->assertGreaterThanOrEqual(4, $b->fresh()->plans()->count());
        $this->seed(\Database\Seeders\BookBrainPlansSeeder::class);
        $this->assertSame(4, $b->fresh()->plans()->count());
    }

    public function test_quiet_visitor_follow_ups_are_saved_with_the_first_message(): void
    {
        $token = $this->start();
        $cfg = $this->w('/session', ['token' => $token])->assertOk();
        $this->assertCount(2, $cfg->json('idle'));
        $this->assertStringStartsWith('Are you still there?', $cfg->json('idle.0'));
        $this->assertStringNotContainsStringIgnoringCase('sorry', implode(' ', $cfg->json('idle')));

        $sent = $this->w('/messages', ['token' => $token, 'text' => 'hi', 'idle_shown' => 1])->assertOk();
        $this->assertSame($cfg->json('idle.0'), $sent->json('messages.2.text'));
        $this->assertSame('me', $sent->json('messages.3.from'));
    }

    public function test_coupon_code_follows_the_promotion(): void
    {
        $brand = Brand::where('public_key', self::KEY)->firstOrFail();
        $promo = \App\Services\Ai\Promo::for($brand);
        $this->assertMatchesRegularExpression('/^NEWYEAR\d*$/', $promo->coupon('New Year promotion'));
        $this->assertSame('New Year promotion', $promo->nameIn("We're running our New Year promotion right now"));
        $brand->update(['profile' => array_merge($brand->profile ?? [], ['promo_coupon' => 'bpm-60'])]);
        $this->assertSame('BPM60', \App\Services\Ai\Promo::for($brand->fresh())->coupon('New Year promotion'));
    }

    public function test_chat_leads_go_to_the_crm_signed_and_updated_not_duplicated(): void
    {
        $this->withoutDefer();
        config(['services.crm.url' => 'https://crm.test/api/chat-lead']);
        Http::fake(['crm.test/*' => Http::response(['status' => 'stored', 'lead_id' => 7]), 'api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => '{"messages":["Thanks!"]}']], 'usage' => ['input_tokens' => 1, 'output_tokens' => 1]])]);
        $token = $this->start();

        $this->w('/messages', ['token' => $token, 'text' => 'hi im Sarah, my manuscript is finished'])->assertOk();
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'crm.test'));

        $this->travel(30)->seconds();
        $this->w('/messages', ['token' => $token, 'text' => 'sure, sarah.crm@example.com'])->assertOk();
        $this->travel(30)->seconds();
        $this->w('/messages', ['token' => $token, 'text' => 'and my number is +1 212 555 0199'])->assertOk();

        $sent = Http::recorded(fn ($r) => str_contains($r->url(), 'crm.test'));
        $this->assertCount(2, $sent);
        $refs = $sent->map(fn ($p) => $p[0]['chat_ref'])->unique();
        $this->assertCount(1, $refs, 'same lead updated, not a new one');
        [$req] = $sent->last();
        $this->assertSame('sarah.crm@example.com', $req['email']);
        $this->assertNotEmpty($req['phone']);
        $this->assertSame(Brand::where('public_key', self::KEY)->value('name'), $req['brand_name']);
        $pub = base64_decode(\App\Services\CrmLead::publicKey());
        $msg = $req->header('X-Timestamp')[0]."\n/api/chat-lead\n".$req->body();
        $this->assertTrue(sodium_crypto_sign_verify_detached(base64_decode($req->header('X-Signature')[0]), $msg, $pub));
        $this->get('/api/crm-key')->assertOk()->assertSee(\App\Services\CrmLead::publicKey());
    }

    public function test_no_follow_up_once_they_say_they_will_get_back(): void
    {
        $this->fakeClaude(['messages' => ['Take your time!']]);
        $token = $this->start();
        $this->w('/messages', ['token' => $token, 'text' => 'hi i want to publish my book']);
        $this->travel(90)->seconds();
        $this->w('/messages', ['token' => $token, 'text' => "That's good okay, I'll let you know"]);
        $this->travel(15)->seconds();
        $this->w('/poll', ['token' => $token]);
        $chat = Conversation::latest('id')->first();
        $after = $chat->messages()->where('author', 'agent')->count();
        $this->travel(300)->seconds();
        $this->w('/poll', ['token' => $token]);
        $this->assertSame($after, $chat->messages()->where('author', 'agent')->count());
    }

    public function test_next_steps_keeps_the_coupon_sign_up(): void
    {
        $this->fakeClaude(['messages' => ['Nice to meet you, Ray.', "Great timing! We're running our New Year promotion right now. May I have your contact number and email so I can register the coupon under your name?"]]);
        $token = $this->start();
        $this->w('/messages', ['token' => $token, 'text' => "I'm Ray. Sounds great, okay what are the next steps?"]);
        $this->travel(40)->seconds();
        $this->w('/poll', ['token' => $token]);
        $all = Conversation::latest('id')->first()->messages()->where('author', 'agent')->pluck('body')->implode("\n");
        $this->assertStringContainsString('register the coupon', $all);
    }

    public function test_are_you_a_bot_always_gets_an_honest_answer(): void
    {
        $this->fakeClaude(['messages' => ['Would you like me to share our publishing plans now?']]);
        $token = $this->start();
        $this->w('/messages', ['token' => $token, 'text' => 'Are you a real person or an AI?']);
        $this->travel(30)->seconds();
        $this->w('/poll', ['token' => $token]);
        $all = Conversation::latest('id')->first()->messages()->where('author', 'agent')->pluck('body')->implode("\n");
        $this->assertStringContainsString("I'm the team's virtual assistant", $all);
    }

    public function test_the_same_question_is_never_asked_twice_in_a_row(): void
    {
        $this->fakeClaude(['messages' => ['Sure thing.', 'Would you like me to share our publishing plans now?']]);
        $token = $this->start();
        $this->w('/messages', ['token' => $token, 'text' => 'hi, tell me about editing']);
        $this->travel(30)->seconds();
        $this->w('/poll', ['token' => $token]);
        $this->travel(90)->seconds();
        $this->w('/messages', ['token' => $token, 'text' => 'ok and what about covers']);
        $this->travel(30)->seconds();
        $this->w('/poll', ['token' => $token]);
        $asked = Conversation::latest('id')->first()->messages()->where('author', 'agent')->pluck('body')
            ->filter(fn ($b) => str_contains($b, 'share our publishing plans now'))->count();
        $this->assertSame(1, $asked);
    }

    public function test_claude_structured_reply_is_read(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response([
            'content' => [['type' => 'tool_use', 'name' => 'reply', 'input' => ['think' => 'a "quoted" note', 'messages' => ['Lovely, what is the story about?'], 'handoff' => null]]],
            'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
        ])]);
        $token = $this->start();
        $this->w('/messages', ['token' => $token, 'text' => 'no its hand written only']);
        $this->travel(30)->seconds();
        $this->w('/poll', ['token' => $token]);
        $all = Conversation::latest('id')->first()->messages()->where('author', 'agent')->pluck('body')->implode(' ');
        $this->assertStringContainsString('what is the story about', $all);
    }

    public function test_odd_message_packing_never_shows_brackets(): void
    {
        $this->assertSame([], SalesAgent::messagesFrom('[]'));
        $this->assertSame([], SalesAgent::messagesFrom(['[]', '  ', '...']));
        $this->assertSame(['Hi!', 'What is it about?'], SalesAgent::messagesFrom('["Hi!", "What is it about?"]'));
        $this->assertSame(['Hi!'], SalesAgent::messagesFrom(['["Hi!"]']));
        $this->assertSame(['Hello there'], SalesAgent::messagesFrom('Hello there'));
        $this->assertSame(['Hey'], SalesAgent::messagesFrom([['type' => 'text', 'text' => 'Hey']]));
    }

    public function test_reply_written_as_text_with_an_empty_tool_call_is_kept(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response([
            'content' => [
                ['type' => 'text', 'text' => 'Sci-fi is usually fiction, so is this your own true story or an imagined one?'],
                ['type' => 'tool_use', 'name' => 'reply', 'input' => ['messages' => '[]']],
            ],
            'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
        ])]);
        $token = $this->start();
        $this->w('/messages', ['token' => $token, 'text' => 'basically its sci-fi non-fiction memoir']);
        $this->travel(30)->seconds();
        $this->w('/poll', ['token' => $token]);
        $all = Conversation::latest('id')->first()->messages()->where('author', 'agent')->pluck('body')->implode(' ');
        $this->assertStringContainsString('your own true story', $all);
        $this->assertStringNotContainsString('[]', $all);
    }

    public function test_smart_model_failure_falls_back_to_the_everyday_model_seamlessly(): void
    {
        Http::fake(['api.anthropic.com/*' => function ($r) {
            if (str_contains($r['model'], 'sonnet')) {
                return Http::response(['type' => 'error', 'error' => ['type' => 'api_error', 'message' => 'Overloaded but not retryable']], 500);
            }

            return Http::response(['content' => [['type' => 'tool_use', 'name' => 'reply', 'input' => ['messages' => ['Our plans start with a quick question: what is the book about?']]]], 'usage' => ['input_tokens' => 10, 'output_tokens' => 5]]);
        }]);
        $token = $this->start();
        $this->w('/messages', ['token' => $token, 'text' => 'how much does it cost?']);
        $this->travel(30)->seconds();
        $this->w('/poll', ['token' => $token]);
        $all = Conversation::latest('id')->first()->messages()->where('author', 'agent')->pluck('body')->implode(' ');
        $this->assertStringContainsString('what is the book about', strtolower($all));
        $this->assertStringNotContainsString('senior consultant, I', $all);
    }

    public function test_quick_second_message_gets_one_combined_reply_not_two(): void
    {
        $calls = 0;
        Http::fake(['api.anthropic.com/*' => function () use (&$calls) {
            $calls++;
            if ($calls === 1) { // while the first reply is being written, the visitor sends another message
                $chat = Conversation::latest('id')->first();
                $chat->messages()->create(['author' => 'visitor', 'body' => 'its 30 pages', 'sent_at' => now()]);
                app(\App\Services\Ai\SalesAgent::class)->queueReply($chat, 'its 30 pages');
            }
            $text = $calls === 1 ? 'Picture your life story on Amazon.' : 'Thirty pages is a solid start. What part of your life does it cover?';

            return Http::response(['content' => [['type' => 'text', 'text' => json_encode(['messages' => [$text]])]], 'usage' => ['input_tokens' => 1, 'output_tokens' => 1]]);
        }]);
        $token = $this->start();
        $this->w('/messages', ['token' => $token, 'text' => 'i want it everywhere, its my autobiography']);
        $this->travel(30)->seconds();
        $this->w('/poll', ['token' => $token]);
        $this->travel(30)->seconds();
        $this->w('/poll', ['token' => $token]);
        $all = Conversation::latest('id')->first()->messages()->where('author', 'agent')->pluck('body')->implode(' | ');
        $this->assertStringNotContainsString('Picture your life story on Amazon.', $all, 'the out-of-date reply is never sent');
        $this->assertStringContainsString('Thirty pages is a solid start', $all);
    }

    public function test_reply_waits_while_the_visitor_is_still_typing(): void
    {
        $this->fakeClaude(['messages' => ['Got it!']]);
        $token = $this->start();
        $this->w('/messages', ['token' => $token, 'text' => 'its I have been to su']);
        $this->travel(10)->seconds();
        $this->w('/poll', ['token' => $token, 'typing' => true]);
        $chat = Conversation::latest('id')->first();
        $this->assertSame(0, $chat->messages()->where('author', 'agent')->where('body', 'Got it!')->count(), 'no reply while they type');
        $this->travel(20)->seconds();
        $this->w('/poll', ['token' => $token]);
        $this->assertSame(1, $chat->messages()->where('author', 'agent')->where('body', 'Got it!')->count());
    }

    public function test_welcome_asks_only_one_question(): void
    {
        $token = $this->start();
        $cfg = $this->w('/session', ['token' => $token])->assertOk();
        $q = substr_count($cfg->json('greeting').' '.$cfg->json('greeting2'), '?');
        $this->assertSame(1, $q);
    }

    public function test_needs_you_lists_chats_waiting_for_a_person_with_a_summary(): void
    {
        $this->fakeClaude(['messages' => ['Got it.']]);
        $token = $this->start();
        $this->w('/messages', ['token' => $token, 'text' => 'are you a real person?']);
        $this->travel(30)->seconds();
        $this->w('/poll', ['token' => $token]);
        $chat = Conversation::latest('id')->first();
        $chat->visitor->update(['name' => 'Mike', 'email' => 'mike@example.com', 'lead' => ['need' => 'army memoir, 40 pages']]);

        $rep = \App\Models\User::factory()->create(['role' => 'rep']);
        $res = $this->actingAs($rep, 'sanctum')->getJson('/api/needs-you')->assertOk();
        $item = collect($res->json('data'))->firstWhere('id', $chat->id);
        $this->assertSame('Asked for a real person', $item['reason']);
        $this->assertSame('Mike · army memoir, 40 pages', $item['summary'][0]);
        $this->assertStringContainsString('Has email · No phone', $item['summary'][2]);
        $before = $res->json('count');

        $this->actingAs($rep, 'sanctum')->postJson("/api/conversations/{$chat->id}/dismiss")->assertOk();
        $this->assertSame($before - 1, $this->actingAs($rep, 'sanctum')->getJson('/api/needs-you')->json('count'));
    }
}

<?php

namespace Tests\Feature;

use App\Models\PricingRule;

class SettingsTest extends ApiTestCase
{
    public function test_settings_show_agents_reps_shortcuts_and_rules(): void
    {
        $this->asRep();

        $res = $this->getJson('/api/settings')->assertOk();
        $ebook = collect($res->json('agents'))->firstWhere('category', 'ebook');

        $this->assertSame(['US' => 'Emily', 'UK' => 'Charlotte', 'AU' => 'Chloe'], $ebook['names']);
        $this->assertCount(6, $res->json('pricing_rules'));
        $this->assertContains('/split', collect($res->json('shortcuts'))->pluck('trigger'));
    }

    public function test_admin_changes_a_pricing_rule(): void
    {
        $this->asAdmin();
        $rule = PricingRule::whereHas('region', fn ($q) => $q->where('code', 'UK'))
            ->whereHas('category', fn ($q) => $q->where('slug', 'ebook'))->firstOrFail();

        $this->putJson("/api/settings/pricing-rules/{$rule->id}", ['max_discount_pct' => 12, 'approval_over' => 70000])
            ->assertOk()->assertJsonPath('description', 'UK e-book packages over £700 need a rep to approve.');
    }

    public function test_reps_cannot_change_rules_or_add_reps(): void
    {
        $this->asRep();
        $rule = PricingRule::first();

        $this->putJson("/api/settings/pricing-rules/{$rule->id}", ['max_discount_pct' => 50, 'approval_over' => 1])->assertForbidden();
        $this->postJson('/api/settings/reps', ['name' => 'X', 'pseudo_name' => 'X', 'email' => 'x@x.com', 'password' => 'password1'])->assertForbidden();
    }

    public function test_admin_adds_a_rep_with_a_shift(): void
    {
        $this->asAdmin();

        $this->postJson('/api/settings/reps', [
            'name' => 'Ayesha Khan', 'pseudo_name' => 'Sophie', 'email' => 'ayesha@example.com', 'password' => 'password123',
            'category' => 'ebook', 'region' => 'UK', 'shift_start' => '13:00', 'shift_end' => '22:00',
        ])->assertCreated()->assertJsonPath('name', 'Sophie')->assertJsonPath('region', 'UK')->assertJsonPath('shift_start', '13:00');
    }
}

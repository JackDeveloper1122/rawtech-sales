<?php

namespace Tests\Feature;

use App\Models\Brand;

class BrandTest extends ApiTestCase
{
    private array $payload = [
        'name' => 'Northshore E-books',
        'url' => 'https://northshore-ebooks.com',
        'category' => 'ebook',
        'region' => 'UK',
        'plans' => [['name' => 'Starter', 'price' => 19900], ['name' => 'Pro', 'price' => 39900]],
        'add_ons' => [['name' => 'pages', 'price' => 800, 'unit' => 'per_page']],
    ];

    public function test_brands_list_shows_agent_per_region(): void
    {
        $this->asRep();

        $brands = collect($this->getJson('/api/brands')->assertOk()->json())->keyBy('name');
        $this->assertSame('Charlotte (AI)', $brands['PageCraft Books UK']['agent']);
        $this->assertSame('Liam (AI)', $brands['SiteSmith AU']['agent']);
    }

    public function test_only_admins_can_add_brands(): void
    {
        $this->asRep();
        $this->postJson('/api/brands', $this->payload)->assertForbidden();
    }

    public function test_admin_adds_a_brand_with_plans_and_gets_a_snippet(): void
    {
        $this->asAdmin();

        $res = $this->postJson('/api/brands', $this->payload)->assertCreated()
            ->assertJsonPath('agent', 'Charlotte (AI)')
            ->assertJsonPath('status', 'draft')
            ->assertJsonCount(2, 'plans')
            ->assertJsonPath('plans.1.price_text', '£399');

        $this->assertStringContainsString('data-brand="'.$res->json('key').'"', $res->json('snippet'));

        $this->postJson('/api/brands', $this->payload)->assertStatus(422); // same URL twice
    }

    public function test_switching_region_switches_the_agent(): void
    {
        $this->asAdmin();
        $id = $this->postJson('/api/brands', $this->payload)->json('id');

        $this->putJson("/api/brands/{$id}", ['region' => 'US'] + $this->payload)
            ->assertOk()->assertJsonPath('agent', 'Emily (AI)');
    }

    public function test_quote_flags_packages_that_need_approval(): void
    {
        $this->asRep();
        $brand = Brand::where('public_key', 'pagecraft-uk')->firstOrFail();
        $pro = $brand->plans()->where('name', 'Pro')->value('id');
        $pages = $brand->addOns()->where('name', 'pages')->value('id');
        $audio = $brand->addOns()->where('name', 'Audiobook')->value('id');

        $this->postJson("/api/brands/{$brand->id}/quote", ['plan_id' => $pro])
            ->assertOk()->assertJsonPath('amount', 39900)->assertJsonPath('needs_approval', false);

        $this->postJson("/api/brands/{$brand->id}/quote", [
            'plan_id' => $pro, 'add_ons' => [['id' => $pages, 'qty' => 20], ['id' => $audio]], 'discount_pct' => 6,
        ])->assertOk()
            ->assertJsonPath('amount', 72286)
            ->assertJsonPath('needs_approval', true)
            ->assertJsonPath('rule', 'UK e-book packages over £600 need a rep to approve.');

        $this->postJson("/api/brands/{$brand->id}/quote", ['plan_id' => $pro, 'discount_pct' => 15])
            ->assertOk()->assertJsonPath('needs_approval', true)
            ->assertJsonPath('reason', 'Discount 15% is over the 10% limit.');
    }
}

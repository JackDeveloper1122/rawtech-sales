<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Services\AgentResolver;
use Illuminate\Support\Carbon;

class AgentResolverRepsTest extends ApiTestCase
{
    public function test_right_rep_covers_each_brand_by_region_category_and_shift(): void
    {
        $resolver = app(AgentResolver::class);
        $pagecraft = Brand::where('public_key', 'pagecraft-uk')->firstOrFail();
        $inkwell = Brand::where('public_key', 'inkwell')->firstOrFail();

        $this->assertSame('Charlotte', $resolver->persona($pagecraft)->name);
        $this->assertSame('Harry', $resolver->coveringRep($pagecraft, Carbon::parse('2026-12-19 15:00', 'Asia/Karachi'))?->pseudo_name);
        $this->assertNull($resolver->coveringRep($pagecraft, Carbon::parse('2026-12-19 23:00', 'Asia/Karachi')));
        $this->assertSame('Megan', $resolver->coveringRep($inkwell, Carbon::parse('2026-12-20 01:00', 'Asia/Karachi'))?->pseudo_name);
    }
}

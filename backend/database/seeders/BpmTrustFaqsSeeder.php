<?php

namespace Database\Seeders;

use App\Models\AppSetting;
use App\Models\Brand;
use Illuminate\Database\Seeder;

/**
 * One-time: how BPM answers "where are you based?" and the Georgia/BBB address question, the way
 * the owner wants it handled. Added to the brand's FAQs (editable in Brands → Edit).
 */
class BpmTrustFaqsSeeder extends Seeder
{
    public const MARK = 'bpm_trust_faqs_2026_12_30';

    public function run(): void
    {
        $brand = Brand::where('public_key', 'bpm')->first();
        if (! $brand || AppSetting::get(self::MARK)) {
            return;
        }
        $p = $brand->profile ?? [];
        $add = "Q: Where are you based?\nA: Our main team and headquarters are in Los Angeles, California (1880 Century Park East, Los Angeles, CA 90067).\n\n"
            ."Q: I saw a Georgia address (e.g. on BBB). What's that?\nA: That's one of our regional fulfillment and partner offices that helps with printing and distribution. Our main team and headquarters are in Los Angeles.";
        $p['faqs'] = trim(trim((string) ($p['faqs'] ?? ''))."\n\n".$add);
        $brand->update(['profile' => $p]);
        AppSetting::put(self::MARK, now()->toIso8601String());
    }
}

<?php

namespace Database\Seeders;

use App\Models\AppSetting;
use App\Models\Brand;
use Illuminate\Database\Seeder;

/**
 * One-time: BPM plans and prices exactly as the team's reps quote them in chat
 * ("Standard Publishing Plan $359 instead of $999 (65% OFF)"), plus a 50-slot monthly promotion.
 * Runs once, so later edits in the dashboard are kept.
 */
class BpmChatPricesSeeder extends Seeder
{
    public const MARK = 'bpm_chat_prices_2026_12_29';

    public function run(): void
    {
        $brand = Brand::where('public_key', 'bpm')->first();
        if (! $brand || AppSetting::get(self::MARK)) {
            return;
        }

        $base = ['Complete comprehensive editing', 'Proofreading', 'Typesetting', 'Formatting (all 3 formats: ebook, paperback, hardcover)', 'Author Central account', 'Auto royalties deposit setup', 'Dedicated project manager', '100% ownership rights', '100% royalties to the author', '100% money-back guarantee'];

        // [name, today's price, regular price, lowest, features] in cents
        $plans = [
            ['Standard Publishing Plan', 35900, 99900, 19900, ['Publishing on Amazon & Kindle', ...$base]],
            ['Legacy Publishing Plan: Publishing on TOP 05 Global Platforms', 99900, 299900, 69900, ['Publishing on TOP 05 global platforms', 'ISBN & barcode', 'Social media page setup', ...$base]],
            ['Extensive Publishing Plan: Publishing on TOP 10 Global Platforms', 149900, 449900, 119900, ['Publishing on TOP 10 global platforms', 'ISBN & barcode', 'Social media page setup', ...$base]],
            ['Standard Ghostwriting Plan', 89900, 189800, 79900, ['Dedicated professional ghostwriter', 'One-on-one consultation and project discussion', 'Book concept and story development', 'Chapter outline and structure', 'Professional manuscript writing', 'Unlimited rounds of revisions', 'Proofreading and quality review', 'Dedicated project manager', 'Regular progress updates', '100% manuscript ownership and rights']],
        ];

        $brand->plans()->delete();
        foreach ($plans as $i => [$name, $price, $regular, $floor, $features]) {
            $brand->plans()->create(['name' => $name, 'price' => $price, 'regular_price' => $regular, 'floor' => $floor, 'features' => $features, 'sort' => $i]);
        }

        $profile = $brand->profile ?? [];
        $profile['promo_slots'] = $profile['promo_slots'] ?? 50;
        $profile['promo_booked'] = $profile['promo_booked'] ?? 0;
        $brand->update(['profile' => $profile]);

        AppSetting::put(self::MARK, now()->toIso8601String());
    }
}

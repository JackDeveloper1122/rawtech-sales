<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Support\BookLadder;
use Illuminate\Database\Seeder;

/**
 * Any e-book brand with no plans gets the E-book brain's plan list and promo slots.
 * Brands that already have plans are never touched, so dashboard edits stay.
 */
class BookBrainPlansSeeder extends Seeder
{
    public function run(): void
    {
        Brand::with('category', 'region')->whereHas('category', fn ($q) => $q->where('slug', 'ebook'))->doesntHave('plans')->get()
            ->each(function (Brand $b) {
                foreach (BookLadder::for($b->region->code) as $i => $p) {
                    $b->plans()->create($p + ['sort' => $i]);
                }
                $profile = $b->profile ?? [];
                $b->update(['profile' => $profile + ['promo_slots' => 50, 'promo_booked' => 0]]);
            });
    }
}

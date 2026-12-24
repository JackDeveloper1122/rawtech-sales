<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Region;
use Illuminate\Database\Seeder;

/**
 * Real agency brands with their starting price ladder. Only creates a brand if it doesn't exist,
 * so prices and facts edited in the dashboard are never overwritten.
 * Floors are placeholders until the owner confirms them.
 */
class LiveBrandsSeeder extends Seeder
{
    public function run(): void
    {
        $us = Region::where('code', 'US')->firstOrFail();
        $ebook = Category::where('slug', 'ebook')->firstOrFail();

        $base = ['Editing and proofreading', 'Typesetting and formatting (ebook, paperback, hardcover)', 'Author Central account', 'Royalty deposit setup', 'Dedicated project manager', '100% ownership rights and royalties'];

        // [name, price, floor, features] in cents
        $ladder = [
            ['Starter Publishing', 29900, 19900, array_merge(['Publishing on Amazon & Kindle'], $base)],
            ['Professional Publishing', 49900, 35900, array_merge(['Publishing on 3 major platforms'], $base)],
            ['Legacy Publishing', 99900, 79900, array_merge(['Publishing on 5 major platforms (e.g. Amazon & Kindle, Barnes & Noble, Apple Books, Google Books, Kobo)', 'ISBN and barcode', 'Social media page setup'], $base)],
            ['Extensive Publishing', 149900, 119900, array_merge(['Publishing on 10 major platforms', 'ISBN and barcode', '2 months of social media marketing'], $base)],
            ['Ghostwriting & Publishing', 129900, 79900, ['Professional ghostwriter with interview sessions', 'Outline, writing and revisions', 'Editing and proofreading', 'Custom cover design', 'Publishing on major platforms', 'Dedicated project manager', '100% ownership rights and royalties']],
        ];

        $brands = [
            ['bpm', 'Book Publishing Marvel', 'https://www.bookpublishingmarvel.com'],
        ];

        foreach ($brands as [$key, $name, $url]) {
            if (Brand::where('public_key', $key)->orWhere('url', $url)->exists()) {
                continue;
            }

            $brand = Brand::create([
                'public_key' => $key,
                'name' => $name,
                'url' => $url,
                'category_id' => $ebook->id,
                'region_id' => $us->id,
                'status' => 'draft',
                'synced_at' => now(),
                'profile' => [
                    'about' => "{$name} helps authors write, edit, design, publish, print and market their books. Based in Los Angeles, California.",
                    'services' => 'Ghostwriting, book editing and proofreading, formatting and typesetting, cover design and illustrations, publishing on major platforms, printing (print-on-demand and bulk copies), audiobooks, book marketing.',
                    'policies' => "Authors keep 100% of their rights and royalties.\nCustomers can start with a deposit (about 30%) and pay the rest as the project moves forward.\nPublishing usually takes 2-4 weeks depending on how quickly the author reviews each step.",
                    'promo' => '',
                    'faqs' => "Formats: ebook, paperback and hardcover.\nPrint-on-demand: the platform prints and ships each copy; the author sets the price and receives royalties.",
                ],
            ]);

            foreach ($ladder as $i => [$plan, $price, $floor, $features]) {
                $brand->plans()->create(['name' => $plan, 'price' => $price, 'floor' => $floor, 'features' => $features, 'sort' => $i]);
            }
        }
    }
}

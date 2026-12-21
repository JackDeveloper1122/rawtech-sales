<?php

namespace Database\Seeders;

use App\Models\AgentPersona;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Conversation;
use App\Models\Region;
use App\Models\User;
use App\Models\Visitor;
use App\Services\PricingService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Sample brands, reps, visitors and chats matching the dashboard prototype. Not run in production. */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        // On a server, seed the sample data only once.
        if (app()->isProduction() && Brand::where('public_key', 'pagecraft-uk')->exists()) {
            return;
        }

        $region = Region::all()->keyBy('code');
        $cat = Category::all()->keyBy('slug');

        // ── Brands with plans and add-ons ────────────────────────────────
        $planSets = [
            'ebook' => [
                'US' => [['Starter', 24900], ['Pro', 44900], ['Premium', 79900]],
                'UK' => [['Starter', 19900], ['Pro', 39900], ['Premium', 64900]],
                'AU' => [['Starter', 37900], ['Pro', 68900], ['Premium', 119000]],
            ],
            'website' => [
                'US' => [['Starter', 99900], ['Business', 320000], ['Store', 520000]],
                'UK' => [['Starter', 79900], ['Business', 245000], ['Store', 410000]],
                'AU' => [['Starter', 149000], ['Business', 480000], ['Store', 790000]],
            ],
        ];
        $addOnSets = [
            'ebook' => [['pages', 800, 'per_page'], ['Audiobook', 21000, 'flat'], ['Cover design', 9000, 'flat']],
            'website' => [['extra pages', 15000, 'per_page'], ['Booking system', 60000, 'flat'], ['SEO setup', 40000, 'flat']],
        ];

        $brands = [];
        foreach ([
            ['pagecraft-uk', 'PageCraft Books UK', 'https://pagecraftbooks.co.uk', 'ebook', 'UK', 'live'],
            ['inkwell', 'Inkwell Writers', 'https://inkwellwriters.com', 'ebook', 'US', 'live'],
            ['storyline-au', 'Storyline AU', 'https://storyline.com.au', 'ebook', 'AU', 'live'],
            ['pixelforge', 'Pixelforge', 'https://pixelforge.io', 'website', 'US', 'live'],
            ['webcraft-uk', 'Webcraft UK', 'https://webcraft.co.uk', 'website', 'UK', 'prices_changed'],
            ['sitesmith-au', 'SiteSmith AU', 'https://sitesmith.com.au', 'website', 'AU', 'live'],
        ] as [$key, $name, $url, $c, $r, $status]) {
            $brand = Brand::updateOrCreate(['public_key' => $key], [
                'name' => $name, 'url' => $url, 'category_id' => $cat[$c]->id, 'region_id' => $region[$r]->id,
                'status' => $status, 'synced_at' => now()->subHours(rand(1, 5)),
                'profile' => ['about' => "$name helps small businesses with {$cat[$c]->name}s."],
            ]);
            $brand->plans()->delete();
            foreach ($planSets[$c][$r] as $i => [$plan, $price]) {
                $brand->plans()->create(['name' => $plan, 'price' => $price, 'sort' => $i,
                    'features' => $c === 'ebook' ? ['Up to '.[20, 40, 80][$i].' pages'] : [[1, 5, 10][$i].' pages']]);
            }
            $brand->addOns()->delete();
            foreach ($addOnSets[$c] as [$addOn, $price, $unit]) {
                $brand->addOns()->create(['name' => $addOn, 'price' => $price, 'unit' => $unit]);
            }
            $brands[$key] = $brand;
        }

        // ── Reps (pseudo names). Random passwords: demo accounts can't be signed in to. ──
        $reps = [];
        foreach ([
            ['Harry', 'ebook', 'UK', '13:00', '22:00', 'online'],
            ['Grace', 'website', 'UK', '13:00', '22:00', 'online'],
            ['Megan', 'ebook', 'US', '18:00', '03:00', 'offline'],
            ['Ryan', 'website', 'US', '18:00', '03:00', 'online'],
            ['Zoe', 'ebook', 'AU', '04:00', '13:00', 'offline'],
            ['Mitch', 'website', 'AU', '04:00', '13:00', 'offline'],
        ] as [$name, $c, $r, $start, $end, $presence]) {
            $reps[$name] = User::updateOrCreate(['email' => strtolower($name).'@demo.rawtech.local'], [
                'name' => $name, 'pseudo_name' => $name, 'password' => Str::random(32), 'role' => 'rep',
                'category_id' => $cat[$c]->id, 'region_id' => $region[$r]->id,
                'shift_start' => $start, 'shift_end' => $end, 'status' => 'active', 'presence' => $presence,
            ]);
        }

        // ── Visitors and live chats ─────────────────────────────────────
        $now = Carbon::now();
        $tom = $this->visitor('v-4821', $brands['pagecraft-uk'], 'Tom Hughes', '#C0392B', 84, 2, 420, 'GB',
            ['need' => '60 pages + audiobook', 'stage' => 'Custom pricing', 'budget' => 'Not shared'],
            ['google.co.uk', 'Home | PageCraft Books UK', 'Pricing | PageCraft Books UK'],
            'Fitness studio owner. Wants guide for new members.', ['ebook', 'custom_package']);
        $tomChat = $this->chat($tom, null, 'agent', [
            ['visitor', 'hi, do you lot write ebooks for businesses?', 6],
            ['agent', 'hiya Tom! yes, that’s exactly what we do. is it for your business or something personal?', 6],
            ['visitor', 'business, i run a fitness studio. maybe 60 pages, could you do an audiobook version too?', 2],
            ['agent', 'we can, yes. our Pro plan covers up to 40 pages at £399, so for 60 plus the audiobook i’d put a custom package together for you', 1],
            ['visitor', 'ok what would that come to', 0],
        ], $now);
        $b = $brands['pagecraft-uk'];
        $quote = app(PricingService::class)->quote($b, $b->plans()->where('name', 'Pro')->value('id'), [
            ['id' => $b->addOns()->where('name', 'pages')->value('id'), 'qty' => 20],
            ['id' => $b->addOns()->where('name', 'Audiobook')->value('id')],
        ], 6);
        $tomChat->update(['pending_approval' => $quote + ['agent' => 'Charlotte']]);

        $jess = $this->visitor('v-4819', $brands['inkwell'], 'Jess T.', '#2E7D4F', 63, 1, 240, 'US',
            ['need' => 'Coaching e-book', 'stage' => 'Pitch', 'budget' => '$449'], ['instagram.com', 'Samples | Inkwell Writers'], null, ['ebook']);
        $this->chat($jess, null, 'agent', [
            ['visitor', 'hey, do you have samples of coaching ebooks?', 13],
            ['agent', 'hey Jess! for sure, what kind of coaching is it for?', 13],
            ['visitor', 'mindset coaching for small business owners', 11],
            ['agent', 'love that. here are two we did for business coaches, both about 30 pages', 11],
            ['visitor', 'can i see a sample?', 9],
        ], $now);

        $mike = $this->visitor('v-4817', $brands['pixelforge'], 'Mike R.', '#1F4E79', 90, 3, 660, 'US',
            ['need' => '5-page roofing site', 'stage' => 'Closing', 'budget' => '$3,200'], ['google.com', 'Checkout | Pixelforge'], null, ['website']);
        $this->chat($mike, $reps['Ryan'], 'human', [
            ['visitor', 'need a 5 page site for my roofing company before spring', 21],
            ['agent', 'got it Mike. are you mainly after more quote requests from the site?', 21],
            ['visitor', 'yes exactly', 19],
            ['human', 'perfect, the Business plan at $3,200 covers all 5 pages plus a quote form. want the link?', 13],
            ['visitor', 'ok sending the payment now', 10],
        ], $now);
        $past = $mike->conversations()->create([
            'brand_id' => $mike->brand_id, 'agent_persona_id' => $mike->brand->persona()->id,
            'status' => 'closed', 'created_at' => $now->copy()->subDays(3), 'closed_at' => $now->copy()->subDays(3),
        ]);
        $past->messages()->create(['author' => 'visitor', 'body' => 'just looking at prices for now', 'sent_at' => $now->copy()->subDays(3)]);

        foreach ([
            ['v-77717081', 'sitesmith-au', 'AU', ['Home | SiteSmith AU']],
            ['v-66840094', 'storyline-au', 'AU', ['Packages | Storyline AU']],
            ['v-41788052', 'webcraft-uk', 'GB', ['Portfolio | Webcraft UK']],
        ] as [$id, $brand, $country, $path]) {
            $this->visitor($id, $brands[$brand], null, '#8A9096', 0, 1, 120, $country, null, $path, null, []);
        }

        // ── Finished chats for History and today's stats ────────────────
        $history = [
            ['Ben C.', 'webcraft-uk', null, 'won', 145000, 20, 'need a redesign for my shop, the current one is slow on mobile'],
            ['Laura K.', 'pagecraft-uk', 'Harry', 'won', 39900, 41, 'it’s a 4 part series, romantic thriller. can you publish all 4 together?'],
            ['Sarah W.', 'sitesmith-au', null, 'closed', null, 120, 'does that include hosting? we’re a small café in Perth'],
            ['Dan P.', 'pixelforge', null, 'lost', null, 130, 'thanks but we went with another agency'],
            ['Priya S.', 'webcraft-uk', 'Grace', 'won', 210000, 240, 'booking site for my salon with deposits'],
        ];
        foreach ($history as $i => [$name, $brand, $rep, $status, $amount, $minsAgo, $text]) {
            $v = $this->visitor('v-h'.(100 + $i), $brands[$brand], $name, '#8A9096', 0, 1, 300, null, null, [], null, [], $now->copy()->subMinutes($minsAgo + 60));
            $c = $this->chat($v, $rep ? $reps[$rep] : null, $rep ? 'human' : 'agent', [['visitor', $text, $minsAgo]], $now);
            if ($rep) {
                $c->messages()->create(['author' => 'human', 'user_id' => $reps[$rep]->id, 'body' => 'happy to help with that', 'sent_at' => $now->copy()->subMinutes($minsAgo - 1)]);
            }
            $c->update(['status' => $status, 'won_amount' => $amount, 'closed_at' => $now->copy()->subMinutes(max(0, $minsAgo - 10))]);
        }
    }

    private function visitor(string $id, Brand $brand, ?string $name, string $color, int $score, int $visits, int $secs,
        ?string $country, ?array $lead, array $path, ?string $notes, array $tags, ?Carbon $seen = null): Visitor
    {
        return Visitor::updateOrCreate(['public_id' => $id], [
            'brand_id' => $brand->id, 'name' => $name, 'color' => $color, 'lead_score' => $score, 'visits' => $visits,
            'time_on_site' => $secs, 'country' => $country, 'lead' => $lead, 'path' => $path, 'notes' => $notes, 'tags' => $tags,
            'last_seen_at' => $seen ?? now(),
        ]);
    }

    /** @param array<int, array{0:string,1:string,2:int}> $lines [author, text, minutes ago] */
    private function chat(Visitor $v, ?User $rep, string $owner, array $lines, Carbon $now): Conversation
    {
        $v->conversations()->where('status', 'open')->delete();
        $persona = AgentPersona::where('category_id', $v->brand->category_id)->where('region_id', $v->brand->region_id)->firstOrFail();

        $c = $v->conversations()->create([
            'brand_id' => $v->brand_id, 'agent_persona_id' => $persona->id, 'user_id' => $rep?->id, 'owner' => $owner,
            'created_at' => $now->copy()->subMinutes($lines[0][2]),
        ]);
        foreach ($lines as [$author, $text, $ago]) {
            $c->messages()->create([
                'author' => $author, 'user_id' => $author === 'human' ? $rep?->id : null,
                'body' => $text, 'sent_at' => $now->copy()->subMinutes($ago),
            ]);
        }

        return $c;
    }
}

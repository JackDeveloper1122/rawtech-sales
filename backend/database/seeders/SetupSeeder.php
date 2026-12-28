<?php

namespace Database\Seeders;

use App\Models\AgentPersona;
use App\Models\Category;
use App\Models\PricingRule;
use App\Models\Region;
use App\Models\Shortcut;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Things every install needs: regions, categories, the six AI personas, pricing rules, first admin. */
class SetupSeeder extends Seeder
{
    public function run(): void
    {
        $regions = collect([
            ['code' => 'US', 'name' => 'United States', 'currency' => 'USD', 'symbol' => '$', 'locale' => 'en-US', 'timezone' => 'America/New_York'],
            ['code' => 'UK', 'name' => 'United Kingdom', 'currency' => 'GBP', 'symbol' => '£', 'locale' => 'en-GB', 'timezone' => 'Europe/London'],
            ['code' => 'AU', 'name' => 'Australia', 'currency' => 'AUD', 'symbol' => 'A$', 'locale' => 'en-AU', 'timezone' => 'Australia/Sydney'],
        ])->mapWithKeys(fn ($r) => [$r['code'] => Region::updateOrCreate(['code' => $r['code']], $r)]);

        $ebook = Category::updateOrCreate(['slug' => 'ebook'], ['name' => 'E-book']);
        $website = Category::updateOrCreate(['slug' => 'website'], ['name' => 'Website']);

        $personas = [
            [$ebook, 'US', 'Emily', 'female', 'Warm, casual'],
            [$ebook, 'UK', 'Charlotte', 'female', 'Warm, casual'],
            [$ebook, 'AU', 'Chloe', 'female', 'Warm, casual'],
            [$website, 'US', 'Jake', 'male', 'Friendly, direct'],
            [$website, 'UK', 'Oliver', 'male', 'Friendly, direct'],
            [$website, 'AU', 'Liam', 'male', 'Friendly, direct'],
        ];
        foreach ($personas as [$cat, $code, $name, $gender, $tone]) {
            AgentPersona::updateOrCreate(
                ['category_id' => $cat->id, 'region_id' => $regions[$code]->id],
                ['name' => $name, 'gender' => $gender, 'tone' => $tone],
            );
        }

        // [max discount %, approval over (minor units)] — e.g. UK e-book packages over £600 need a rep.
        $rules = [
            'US' => ['ebook' => [10, 80000], 'website' => [8, 300000]],
            'UK' => ['ebook' => [10, 60000], 'website' => [8, 240000]],
            'AU' => ['ebook' => [10, 120000], 'website' => [8, 450000]],
        ];
        foreach ($rules as $code => $byCategory) {
            foreach (['ebook' => $ebook, 'website' => $website] as $slug => $cat) {
                [$pct, $over] = $byCategory[$slug];
                PricingRule::updateOrCreate(
                    ['region_id' => $regions[$code]->id, 'category_id' => $cat->id],
                    ['max_discount_pct' => $pct, 'approval_over' => $over],
                );
            }
        }

        $shortcuts = [
            '/split' => 'happy to split it into two payments, half now and half on the first draft',
            '/deadline' => 'when would you need it by? that helps me lock in your writer',
            '/samples' => 'here are a few we’ve done for businesses like yours',
            '/call' => 'want me to have someone give you a quick call tomorrow?',
        ];
        foreach ($shortcuts as $trigger => $body) {
            Shortcut::updateOrCreate(['trigger' => $trigger], ['body' => $body]);
        }

        if (env('ADMIN_EMAIL') && env('ADMIN_PASSWORD')) {
            self::syncAdmin(env('ADMIN_EMAIL'), env('ADMIN_PASSWORD'));
        }

        // First admin. Only created once; later password changes happen in the app.
        if (env('ADMIN_EMAIL') && env('ADMIN_PASSWORD')) {
            User::firstOrCreate(['email' => strtolower(trim(env('ADMIN_EMAIL')))], [
                'name' => env('ADMIN_NAME', 'Admin'),
                'pseudo_name' => env('ADMIN_NAME', 'Admin'),
                'password' => env('ADMIN_PASSWORD'),
                'role' => 'admin',
                'status' => 'active',
            ]);
        }
    }

    /**
     * Admin recovery: if the ADMIN_EMAIL / ADMIN_PASSWORD secrets changed since the last deploy,
     * reset that admin's password to the secret and make sure they can log in.
     */
    public static function syncAdmin(string $email, string $password): bool
    {
        $email = strtolower(trim($email));
        $hash = hash('sha256', $email.'|'.$password);
        $admin = User::whereRaw('lower(email) = ?', [$email])->first();
        if (! $admin || \App\Models\AppSetting::get('admin_secret_hash') === $hash) {
            return false;
        }
        $admin->forceFill(['password' => $password, 'status' => 'active', 'role' => 'admin'])->save();
        \App\Models\AppSetting::put('admin_secret_hash', $hash);

        return true;
    }
}

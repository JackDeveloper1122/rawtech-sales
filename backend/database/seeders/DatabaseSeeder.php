<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(SetupSeeder::class);

        if (! app()->isProduction() || env('SEED_DEMO')) {
            $this->call(DemoSeeder::class);
        }
    }
}

<?php

namespace Database\Seeders;

use App\Models\AppSetting;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * One-time clean slate before going live: removes every test chat, message and visitor.
 * Keeps brands, plans, reps, playbook, settings and the Zendesk training data.
 * Runs once (marked in app_settings), so later deploys never delete real chats.
 */
class FreshStartSeeder extends Seeder
{
    public const MARK = 'fresh_start_2026_12_28';

    public function run(): void
    {
        if (AppSetting::get(self::MARK)) {
            return;
        }

        DB::transaction(function () {
            DB::table('messages')->delete();
            DB::table('conversations')->delete();
            DB::table('visitors')->delete();
        });

        AppSetting::put(self::MARK, now()->toIso8601String());
    }
}

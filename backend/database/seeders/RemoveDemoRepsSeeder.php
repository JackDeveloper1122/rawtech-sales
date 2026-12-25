<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Removes the sample reps (Megan, Ryan, Harry, Grace, Zoe, Mitch). Real reps are added in Settings. */
class RemoveDemoRepsSeeder extends Seeder
{
    public function run(): void
    {
        $ids = User::where('email', 'like', '%@demo.rawtech.local')->pluck('id');
        if ($ids->isEmpty()) {
            return;
        }
        DB::table('personal_access_tokens')->where('tokenable_type', User::class)->whereIn('tokenable_id', $ids)->delete();
        User::whereIn('id', $ids)->delete(); // their chats stay; "served by" becomes empty
    }
}

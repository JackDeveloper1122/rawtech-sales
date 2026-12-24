<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Answer chats whose visitor left the page before the reply was due (widget polls do this otherwise).
Illuminate\Support\Facades\Schedule::call(function () {
    $agent = app(App\Services\Ai\SalesAgent::class);
    App\Models\Conversation::where('status', 'open')->where('owner', 'agent')
        ->whereNotNull('reply_due_at')->where('reply_due_at', '<=', now())
        ->limit(20)->get()->each(fn ($c) => $agent->tick($c));
})->everyMinute()->name('agent-replies')->withoutOverlapping();

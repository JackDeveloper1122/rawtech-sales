<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Chat widget: polling every few seconds is normal; sending is limited harder to protect the AI budget.
        RateLimiter::for('widget', fn (Request $r) => Limit::perMinute(120)->by($r->ip()));
        RateLimiter::for('widget-send', fn (Request $r) => [
            Limit::perMinute(12)->by('send:'.$r->ip()),
            Limit::perDay(300)->by('send-day:'.$r->ip()),
        ]);
    }
}

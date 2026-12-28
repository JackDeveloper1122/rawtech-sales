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
        // Limits are per network address. A whole office (or a family) shares one, so leave room for many people at once.
        RateLimiter::for('widget', fn (Request $r) => Limit::perMinute(900)->by($r->ip()));
        RateLimiter::for('widget-send', fn (Request $r) => [
            Limit::perMinute(80)->by('send:'.$r->ip()),
            Limit::perDay(4000)->by('send-day:'.$r->ip()),
        ]);
    }
}

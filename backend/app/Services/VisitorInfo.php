<?php

namespace App\Services;

use App\Models\Visitor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Where a visitor is (IP → city/country/map point) and what they browse with (browser, OS, device). */
class VisitorInfo
{
    /** The visitor's real IP, also behind Cloudflare or a proxy. */
    public static function ip(Request $request): ?string
    {
        $candidates = array_filter([
            $request->headers->get('CF-Connecting-IP'),
            ...array_map('trim', explode(',', (string) $request->headers->get('X-Forwarded-For'))),
            $request->headers->get('X-Real-IP'),
            $request->ip(),
        ]);
        foreach ($candidates as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return $ip;
            }
        }

        return $request->ip();
    }

    /** @return array{browser:?string, os:?string, device:string} */
    public static function device(?string $ua): array
    {
        $ua = (string) $ua;
        $browser = match (true) {
            (bool) preg_match('/Edg\//', $ua) => 'Edge',
            (bool) preg_match('/OPR\/|Opera/', $ua) => 'Opera',
            (bool) preg_match('/SamsungBrowser/', $ua) => 'Samsung Internet',
            (bool) preg_match('/Firefox\//', $ua) => 'Firefox',
            (bool) preg_match('/Chrome\//', $ua) => 'Chrome',
            (bool) preg_match('/Safari\//', $ua) => 'Safari',
            default => null,
        };
        if ($browser && preg_match('/(?:Edg|OPR|SamsungBrowser|Firefox|Chrome|Version)\/(\d+)/', $ua, $m)) {
            $browser .= ' '.$m[1];
        }
        $os = match (true) {
            (bool) preg_match('/Windows NT 10/', $ua) => 'Windows 10/11',
            (bool) preg_match('/Windows/', $ua) => 'Windows',
            (bool) preg_match('/iPhone|iPad|iPod/', $ua) => 'iOS',
            (bool) preg_match('/Android/', $ua) => 'Android',
            (bool) preg_match('/Mac OS X/', $ua) => 'macOS',
            (bool) preg_match('/CrOS/', $ua) => 'ChromeOS',
            (bool) preg_match('/Linux/', $ua) => 'Linux',
            default => null,
        };
        $device = preg_match('/iPad|Tablet/', $ua) ? 'Tablet' : (preg_match('/Mobi|iPhone|Android.*Mobile/', $ua) ? 'Mobile' : 'Desktop');

        return ['browser' => $browser, 'os' => $os, 'device' => $device];
    }

    /** Look up city, country and map point for the visitor's IP. Successes are cached a week; failures retry after 10 minutes. */
    public static function locate(Visitor $v): void
    {
        if (! $v->ip || $v->geo_checked_at) {
            return;
        }
        $geo = Cache::get('geo:'.$v->ip);
        if (! $geo) { // nothing cached (or an empty result from an older version)
            if (! Cache::add('geo-try:'.$v->ip, 1, now()->addMinutes(10))) {
                return; // tried recently
            }
            $geo = self::lookup($v->ip);
            if (! $geo) {
                return;
            }
            Cache::put('geo:'.$v->ip, $geo, now()->addWeek());
        }

        $v->forceFill(array_filter($geo, fn ($x) => $x !== null) + ['geo_checked_at' => now()])->save();
    }

    /** For the admin check: try each service and report what happened. */
    public static function diagnose(string $ip): array
    {
        $out = [];
        foreach (['ipwho.is' => 'https://ipwho.is/'.urlencode($ip), 'ipapi.co' => 'https://ipapi.co/'.urlencode($ip).'/json/'] as $name => $url) {
            try {
                $r = Http::timeout(5)->acceptJson()->withHeaders(['User-Agent' => 'rawtech-sales/1.0'])->get($url);
                $out[$name] = ['status' => $r->status(), 'body' => mb_substr($r->body(), 0, 300)];
            } catch (Throwable $e) {
                $out[$name] = ['error' => mb_substr($e->getMessage(), 0, 300)];
            }
        }

        return $out;
    }

    /** Two free services, tried in order. */
    private static function lookup(string $ip): ?array
    {
        $providers = [
            function () use ($ip) {
                $d = Http::timeout(4)->acceptJson()->get('https://ipwho.is/'.urlencode($ip))->json();

                return ($d['success'] ?? false) ? [
                    'country' => $d['country_code'] ?? null, 'country_name' => $d['country'] ?? null,
                    'region_name' => $d['region'] ?? null, 'city' => $d['city'] ?? null,
                    'lat' => $d['latitude'] ?? null, 'lng' => $d['longitude'] ?? null,
                    'timezone' => $d['timezone']['id'] ?? null,
                ] : null;
            },
            function () use ($ip) {
                $d = Http::timeout(4)->acceptJson()->withHeaders(['User-Agent' => 'rawtech-sales/1.0'])->get('https://ipapi.co/'.urlencode($ip).'/json/')->json();

                return (! empty($d['country_code']) && empty($d['error'])) ? [
                    'country' => $d['country_code'], 'country_name' => $d['country_name'] ?? null,
                    'region_name' => $d['region'] ?? null, 'city' => $d['city'] ?? null,
                    'lat' => $d['latitude'] ?? null, 'lng' => $d['longitude'] ?? null,
                    'timezone' => $d['timezone'] ?? null,
                ] : null;
            },
        ];
        foreach ($providers as $p) {
            try {
                if ($r = $p()) {
                    return $r;
                }
            } catch (Throwable $e) {
                Log::info('IP location lookup failed', ['error' => $e->getMessage()]);
            }
        }

        return null;
    }
}

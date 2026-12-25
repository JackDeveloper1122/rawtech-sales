<?php

namespace App\Services;

use App\Models\Visitor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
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

    /** Look up city, country and map point for the visitor's IP (cached per IP for a week). */
    public static function locate(Visitor $v): void
    {
        if (! $v->ip || $v->geo_checked_at) {
            return;
        }
        $geo = Cache::remember('geo:'.$v->ip, now()->addWeek(), function () use ($v) {
            try {
                $r = Http::timeout(4)->acceptJson()->get('https://ipwho.is/'.urlencode($v->ip), ['fields' => 'success,country,country_code,region,city,latitude,longitude,timezone']);
                $d = $r->json();
                if ($r->successful() && ($d['success'] ?? false)) {
                    return [
                        'country' => $d['country_code'] ?? null,
                        'country_name' => $d['country'] ?? null,
                        'region_name' => $d['region'] ?? null,
                        'city' => $d['city'] ?? null,
                        'lat' => $d['latitude'] ?? null,
                        'lng' => $d['longitude'] ?? null,
                        'timezone' => $d['timezone']['id'] ?? null,
                    ];
                }
            } catch (Throwable) {
                // no location this time
            }

            return [];
        });

        $v->forceFill(array_filter($geo, fn ($x) => $x !== null) + ['geo_checked_at' => now()])->save();
    }
}

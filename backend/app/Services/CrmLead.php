<?php

namespace App\Services;

use App\Models\Visitor;
use App\Services\Ai\Promo;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

use function Illuminate\Support\defer;

/**
 * Sends chat leads to the CRM (digital-payutility.com, /api/chat-lead).
 *
 * As soon as a visitor gives an email or phone, the CRM creates the lead under the brand; every later
 * detail (name, the other contact, the plan) updates that same lead. Requests are signed with a key made
 * from APP_KEY; the CRM checks them with the public half from /api/crm-key. Sent after the response, so
 * the CRM being slow or down never holds up the chat.
 */
class CrmLead
{
    public const PATH = '/api/chat-lead';

    public static function sync(Visitor $v): void
    {
        if (! config('services.crm.url') || (! $v->email && ! $v->phone)) {
            return;
        }
        defer(fn () => self::send($v->fresh()))->always();
    }

    public static function payload(Visitor $v): array
    {
        $brand = $v->brand;
        $chat = $v->conversations()->latest('id')->first();
        $transcript = $chat ? $chat->messages()->whereIn('author', ['agent', 'human'])->pluck('body')->implode(' ') : '';
        $plan = $brand->plans->first(fn ($p) => $chat && $chat->messages()->where('author', 'visitor')->get()
            ->contains(fn ($m) => stripos($m->body, strtok($p->name, ':')) !== false || stripos($m->body, explode(' ', $p->name)[0].' ') !== false));
        $notes = ['Live chat lead ('.($chat?->persona?->name ?? 'chat agent').').'];
        if ($brand->category->slug === 'ebook') {
            $promo = Promo::for($brand);
            if (stripos($transcript, 'coupon') !== false) {
                $notes[] = 'Coupon given: '.$promo->coupon($promo->nameIn($transcript)).'.';
            }
        }
        if ($chat) {
            $notes[] = 'Chat #'.$chat->id.' in the chat dashboard: '.rtrim((string) config('app.frontend_url'), '/').'/history';
        }

        return array_filter([
            'chat_ref' => 'rtsales-v'.$v->id,
            'brand_identifier' => $brand->profile['crm_code'] ?? null,
            'brand_name' => $brand->name,
            'full_name' => $v->name,
            'email' => $v->email,
            'phone' => $v->phone,
            'description' => implode("\n", $notes),
            'submission_page_url' => $v->current_url,
            'ip_address' => $v->ip,
            'user_agent' => $v->user_agent,
            'package_name' => $plan?->name,
            'package_price' => $plan ? round($plan->price / 100, 2) : null,
        ], fn ($x) => $x !== null && $x !== '');
    }

    /**
     * Checks the connection without creating a lead: a signed call for a brand that doesn't exist.
     * The CRM answers 422 unknown_brand only if the signature passed (401 if not).
     */
    /** Checks the connection and that each brand exists in the CRM. Creates nothing. */
    public static function check(): array
    {
        $out = [];
        foreach (\App\Models\Brand::orderBy('name')->get() as $brand) {
            $body = json_encode(array_filter(['check' => true, 'brand_name' => $brand->name, 'brand_identifier' => $brand->profile['crm_code'] ?? null]));
            $time = (string) time();
            $sig = base64_encode(sodium_crypto_sign_detached("{$time}\n".self::PATH."\n{$body}", sodium_crypto_sign_secretkey(self::keys())));
            try {
                $r = Http::timeout(15)->acceptJson()->withHeaders(['X-Timestamp' => $time, 'X-Signature' => $sig])
                    ->withBody($body, 'application/json')->post(config('services.crm.url'));
                $out[$brand->name] = $r->status() === 200 ? ($r->json('brand_found') ? 'found' : 'not in CRM') : "HTTP {$r->status()} ".mb_substr($r->body(), 0, 120);
            } catch (\Throwable $e) {
                $out[$brand->name] = 'error: '.$e->getMessage();
            }
        }

        return $out;
    }

    private static function send(?Visitor $v): void
    {
        if (! $v) {
            return;
        }
        try {
            $body = json_encode(self::payload($v), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
            $time = (string) time();
            $sig = base64_encode(sodium_crypto_sign_detached("{$time}\n".self::PATH."\n{$body}", sodium_crypto_sign_secretkey(self::keys())));
            $r = Http::timeout(15)->connectTimeout(5)->acceptJson()
                ->withHeaders(['X-Timestamp' => $time, 'X-Signature' => $sig])
                ->withBody($body, 'application/json')
                ->post(config('services.crm.url'));
            if (! $r->successful()) {
                Log::warning("CRM lead not saved for visitor {$v->id}: HTTP {$r->status()} ".mb_substr($r->body(), 0, 300));
            }
            self::remember($r->status(), mb_substr($r->body(), 0, 300));
        } catch (\Throwable $e) {
            Log::warning("CRM lead not sent for visitor {$v->id}: ".$e->getMessage());
            self::remember(0, $e->getMessage());
        }
    }

    /** The CRM's last answer, shown to admins (Settings → AI) so problems are visible. */
    private static function remember(int $status, string $body): void
    {
        try {
            \App\Models\AppSetting::put('crm_last', ['status' => $status, 'body' => $body, 'at' => now()->toIso8601String()]);
        } catch (\Throwable) {
        }
    }

    /** The public half of the signing key, for the CRM. */
    public static function publicKey(): string
    {
        return base64_encode(sodium_crypto_sign_publickey(self::keys()));
    }

    private static function keys(): string
    {
        return sodium_crypto_sign_seed_keypair(hash_hmac('sha256', 'crm-signing-key', (string) config('app.key'), true));
    }
}

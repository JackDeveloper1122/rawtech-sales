<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Integration extends Model
{
    public const DEFAULT_WON_TAGS = ['sale', 'sold', 'paid', 'won', 'payment_received', 'converted'];

    protected $guarded = [];

    protected $hidden = ['client_id', 'client_secret', 'access_token', 'refresh_token', 'oauth_state'];

    protected function casts(): array
    {
        return [
            'client_id' => 'encrypted',
            'client_secret' => 'encrypted',
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'won_tags' => 'array',
            'ebook_departments' => 'array',
            'department_categories' => 'array',
            'site_categories' => 'array',
            'import_done' => 'boolean',
            'last_synced_at' => 'datetime',
        ];
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function chats(): HasMany
    {
        return $this->hasMany(ZendeskChat::class);
    }

    /**
     * Which brain a chat trains: ebook, website, or null (skipped / can't tell).
     * Single-category accounts: always that category. Mixed: website choice, then department choice, then the word-based guess.
     */
    public function categoryFor(?string $department, ?string $site = null, ?string $guess = null): ?string
    {
        if ($this->category !== 'mixed') {
            return $this->category;
        }
        foreach ([($this->site_categories ?? [])[$site ?? ''] ?? null, ($this->department_categories ?? [])[$department ?? ''] ?? null] as $choice) {
            if ($choice === 'skip') {
                return null;
            }
            if (in_array($choice, ['ebook', 'website'], true)) {
                return $choice;
            }
        }

        return in_array($guess, ['ebook', 'website'], true) ? $guess : null;
    }

    public function baseUrl(): string
    {
        return 'https://'.$this->subdomain.'.zendesk.com';
    }

    /** @return string[] lower-case tags that mean "sold" */
    public function wonTags(): array
    {
        return array_map('strtolower', $this->won_tags ?: self::DEFAULT_WON_TAGS);
    }
}

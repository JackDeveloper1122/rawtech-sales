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

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ZendeskChat extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'agent_names' => 'array',
            'tags' => 'array',
            'transcript' => 'array',
            'link_hosts' => 'array',
            'won_manual' => 'boolean',
            'payment_confirmed' => 'boolean',
            'started_at' => 'datetime',
        ];
    }

    public function note(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(ChatNote::class);
    }

    public function integration(): BelongsTo
    {
        return $this->belongsTo(Integration::class);
    }
}

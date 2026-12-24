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
            'started_at' => 'datetime',
        ];
    }

    public function integration(): BelongsTo
    {
        return $this->belongsTo(Integration::class);
    }
}

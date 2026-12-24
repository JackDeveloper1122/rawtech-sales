<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlaybookEntry extends Model
{
    public const SECTIONS = ['opener', 'discovery', 'pitch', 'objection', 'pricing', 'closing', 'followup', 'tone', 'avoid'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['examples' => 'array', 'source_chat_ids' => 'array'];
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }
}

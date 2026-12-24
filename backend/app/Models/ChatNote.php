<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatNote extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['notes' => 'array'];
    }

    public function chat(): BelongsTo
    {
        return $this->belongsTo(ZendeskChat::class, 'zendesk_chat_id');
    }
}

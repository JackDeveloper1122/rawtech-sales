<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversation extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['pending_approval' => 'array', 'closed_at' => 'datetime', 'reply_due_at' => 'datetime', 'hot_at' => 'datetime'];
    }

    public function visitor(): BelongsTo
    {
        return $this->belongsTo(Visitor::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(AgentPersona::class, 'agent_persona_id');
    }

    public function rep(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->orderBy('sent_at')->orderBy('id');
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    /** Who the visitor is talking to right now, as reps see it. */
    public function servedBy(): string
    {
        return $this->owner === 'human' && $this->rep
            ? $this->rep->displayName()
            : $this->persona->label();
    }
}

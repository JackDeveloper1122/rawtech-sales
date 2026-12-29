<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Visitor extends Model
{
    protected $guarded = [];

    protected static function booted(): void
    {
        // Email or phone given or changed: create/update the lead in the CRM.
        static::saved(function (Visitor $v) {
            if (($v->email || $v->phone) && $v->wasChanged(['name', 'email', 'phone']) || ($v->wasRecentlyCreated && ($v->email || $v->phone))) {
                \App\Services\CrmLead::sync($v);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'lead' => 'array',
            'path' => 'array',
            'last_seen_at' => 'datetime',
        ];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    public function displayName(): string
    {
        return $this->name ?: 'Visitor '.str_replace('v-', '', $this->public_id);
    }

    public function leadLabel(): string
    {
        return match (true) {
            $this->lead_score >= 80 => 'Hot',
            $this->lead_score >= 50 => 'Warm',
            $this->lead_score > 0 => 'Cold',
            default => '-',
        };
    }
}

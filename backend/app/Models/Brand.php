<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Brand extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['profile' => 'array', 'synced_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (Brand $brand) {
            $brand->public_key ??= Str::slug($brand->name).'-'.Str::lower(Str::random(6));
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function plans(): HasMany
    {
        return $this->hasMany(Plan::class)->orderBy('sort');
    }

    public function addOns(): HasMany
    {
        return $this->hasMany(AddOn::class);
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    public function persona(): ?AgentPersona
    {
        return AgentPersona::where('category_id', $this->category_id)
            ->where('region_id', $this->region_id)->first();
    }
}

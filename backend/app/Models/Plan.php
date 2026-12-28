<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Plan extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['features' => 'array', 'price' => 'integer', 'floor' => 'integer', 'regular_price' => 'integer'];
    }

    /** Lowest price the AI may accept; the normal price when no floor is set. */
    public function floorPrice(): int
    {
        return $this->floor !== null && $this->floor <= $this->price ? $this->floor : $this->price;
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }
}

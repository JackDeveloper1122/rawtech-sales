<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PricingRule extends Model
{
    protected $guarded = [];

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** e.g. "UK e-book packages over £600 need a rep to approve." */
    public function description(): string
    {
        $this->loadMissing('region', 'category');

        return sprintf(
            '%s %s packages over %s need a rep to approve.',
            $this->region->code,
            strtolower($this->category->name),
            $this->region->money($this->approval_over),
        );
    }
}

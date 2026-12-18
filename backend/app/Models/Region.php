<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Region extends Model
{
    protected $guarded = [];

    /** Format minor units as money for this region, e.g. 39900 -> "£399". */
    public function money(int $minor): string
    {
        $value = $minor / 100;
        $text = fmod($value, 1.0) === 0.0 ? number_format($value) : number_format($value, 2);

        return $this->symbol.$text;
    }
}

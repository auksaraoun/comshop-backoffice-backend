<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FilterOption extends Model
{
    protected $fillable = [
        'name',
    ];

    public function attr(): BelongsTo
    {
        return $this->belongsTo(FilterAttr::class, 'filter_attr_id');
    }
}

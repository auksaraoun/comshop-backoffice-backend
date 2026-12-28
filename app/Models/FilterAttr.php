<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FilterAttr extends Model
{
    protected $fillable = [
        'name',
    ];

    public function group(): BelongsTo
    {
        return $this->belongsTo(FilterGroup::class, 'filter_group_id');
    }

    public function options(): HasMany
    {
        return $this->hasMany(FilterOption::class)->orderBy('id');
    }
}

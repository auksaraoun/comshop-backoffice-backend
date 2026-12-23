<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BlueprintProductAttr extends Model
{
    protected $fillable = [
        'name',
        'type',
    ];

    public function title(): BelongsTo
    {
        return $this->belongsTo(BlueprintProductAttrTitle::class, 'title_id');
    }

    public function options(): HasMany
    {
        return $this->hasMany(BlueprintProductAttrOption::class, 'product_attr_id')->orderBy('id');
    }
}

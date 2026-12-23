<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BlueprintProductAttrTitle extends Model
{
    protected $fillable = [
        'name',
    ];

    public function group(): BelongsTo
    {
        return $this->belongsTo(BlueprintProductAttrGroup::class, 'group_id');
    }

    public function attrs(): HasMany
    {
        return $this->hasMany(BlueprintProductAttr::class, 'title_id')->orderBy('id');
    }
}

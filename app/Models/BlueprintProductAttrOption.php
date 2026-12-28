<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BlueprintProductAttrOption extends Model
{
    protected $fillable = [
        'name',
    ];

    public function attr(): BelongsTo
    {
        return $this->belongsTo(BlueprintProductAttr::class, 'product_attr_id');
    }
}

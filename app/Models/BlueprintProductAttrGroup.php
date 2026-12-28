<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BlueprintProductAttrGroup extends Model
{
    protected $fillable = [
        'product_type_id',
    ];

    public function productType(): BelongsTo
    {
        return $this->belongsTo(ProductType::class);
    }

    public function titles(): HasMany
    {
        return $this->hasMany(BlueprintProductAttrTitle::class, 'group_id')->orderBy('id');
    }

    /**
     * Hide groups whose product type is soft-deleted, so they resolve to 404.
     */
    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        return parent::resolveRouteBindingQuery($query, $value, $field)->whereHas('productType');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductType extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'admin_id',
    ];

    public function blueprintProductAttrGroup(): HasOne
    {
        return $this->hasOne(BlueprintProductAttrGroup::class);
    }

    public function filterGroup(): HasOne
    {
        return $this->hasOne(FilterGroup::class);
    }
}

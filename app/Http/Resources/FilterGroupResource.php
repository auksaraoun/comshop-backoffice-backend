<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FilterGroupResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product_type_id' => $this->product_type_id,
            'product_type_name' => $this->productType->name,
            'attrs' => FilterAttrResource::collection($this->attrs),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}

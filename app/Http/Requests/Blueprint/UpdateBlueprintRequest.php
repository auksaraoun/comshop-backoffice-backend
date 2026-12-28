<?php

namespace App\Http\Requests\Blueprint;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBlueprintRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     * Ownership of the supplied IDs is checked in BlueprintService, under the group lock.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $group = $this->route('blueprint_product_attr_group');

        return [
            'titles' => 'present|array',
            'titles.*' => 'array',
            'titles.*.id' => 'sometimes|integer|distinct',
            'titles.*.name' => 'required|string|max:255',

            'titles.*.attrs' => 'present|array',
            'titles.*.attrs.*' => 'array',
            'titles.*.attrs.*.id' => 'sometimes|integer|distinct',
            'titles.*.attrs.*.name' => 'required|string|max:255',
            'titles.*.attrs.*.type' => 'required|string|in:text,select',

            // An empty array satisfies prohibited_if, so text attributes accept only [].
            'titles.*.attrs.*.options' => 'present|array|prohibited_if:titles.*.attrs.*.type,text',
            'titles.*.attrs.*.options.*' => 'array',
            'titles.*.attrs.*.options.*.id' => 'sometimes|integer|distinct',
            'titles.*.attrs.*.options.*.name' => 'required|string|max:255',
        ];
    }
}

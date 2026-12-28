<?php

namespace App\Http\Requests\FilterGroup;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateFilterGroupRequest extends FormRequest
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
     * Ownership of the supplied IDs is checked in FilterGroupService, under the group lock.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'attrs' => 'present|array',
            'attrs.*' => 'array',
            'attrs.*.id' => 'sometimes|integer|distinct',
            'attrs.*.name' => 'required|string|max:255',

            'attrs.*.options' => 'present|array',
            'attrs.*.options.*' => 'array',
            'attrs.*.options.*.id' => 'sometimes|integer|distinct',
            'attrs.*.options.*.name' => 'required|string|max:255',
        ];
    }

    /**
     * Names are checked here because the distinct rule would also compare options across attributes.
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $attrs = $this->input('attrs');
                $this->rejectDuplicateNames($validator, $attrs, 'attrs');

                foreach ($attrs as $i => $attr) {
                    $this->rejectDuplicateNames($validator, $attr['options'], "attrs.{$i}.options");
                }
            },
        ];
    }

    private function rejectDuplicateNames(Validator $validator, array $items, string $path): void
    {
        $names = array_map(fn ($item) => mb_strtolower($item['name']), $items);
        $counts = array_count_values($names);

        foreach ($names as $i => $name) {
            if ($counts[$name] > 1) {
                $validator->errors()->add("{$path}.{$i}.name", "The {$path}.{$i}.name field has a duplicate value.");
            }
        }
    }
}

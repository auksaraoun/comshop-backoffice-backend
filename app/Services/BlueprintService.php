<?php

namespace App\Services;

use App\Models\BlueprintProductAttr;
use App\Models\BlueprintProductAttrGroup;
use App\Models\BlueprintProductAttrTitle;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BlueprintService
{
    private const RELATIONS = ['productType', 'titles.attrs.options'];

    public function getBlueprints(string $search, int $per_page, ?string $sort_by = null, ?string $sort_order = null): LengthAwarePaginator
    {

        $query = BlueprintProductAttrGroup::select('blueprint_product_attr_groups.*','product_types.name as product_type_name')
                                        ->join('product_types','product_types.id', 'blueprint_product_attr_groups.product_type_id');

        if ($search) {
            $query->where(function ($query) use ($search) {
                $query->where('name', 'ILIKE', '%' . $search . '%');
                $query->orWhere('username', 'ILIKE', '%' . $search . '%');
                $query->orWhere('email', 'ILIKE', '%' . $search . '%');
            });
        }

        if ($sort_order && $sort_by) {
            $query->orderBy($sort_by, $sort_order);
        } else {
            $query->orderBy('id', 'asc');
        }
        $query = $query->with(self::RELATIONS);
        $paginator = $query->paginate($per_page);
        return $paginator;
    }

    public function getBlueprint(BlueprintProductAttrGroup $group): BlueprintProductAttrGroup
    {
        return $group->load(self::RELATIONS);
    }

    /**
     * Make the group match the given titles exactly.
     */
    public function updateBlueprint(array $data, BlueprintProductAttrGroup $group): BlueprintProductAttrGroup
    {
        return DB::transaction(function () use ($data, $group) {
            // Lock the group so concurrent updates cannot invalidate the ID checks below.
            $group = BlueprintProductAttrGroup::whereHas('productType')
                ->lockForUpdate()
                ->findOrFail($group->id);

            $group->load(self::RELATIONS);

            $this->validateIds($data['titles'], $group);

            $this->syncTitles($group, $data['titles']);
            $group->touch();

            return $group->load(self::RELATIONS);
        });
    }

    /**
     * Ensure every supplied ID exists under the correct parent within the group.
     *
     * @throws ValidationException
     */
    private function validateIds(array $titles, BlueprintProductAttrGroup $group): void
    {
        $errors = [];

        // Returns the existing item, or null when it is new or its ID is invalid.
        $resolve = function (array $item, ?Collection $siblings, string $path) use (&$errors) {
            if (! isset($item['id'])) {
                return null;
            }

            $existing = $siblings?->find($item['id']);

            if (! $existing) {
                $errors["{$path}.id"] = ["The selected {$path}.id is invalid."];
            }

            return $existing;
        };

        foreach ($titles as $i => $titleData) {
            $titlePath = "titles.{$i}";
            $title = $resolve($titleData, $group->titles, $titlePath);

            foreach ($titleData['attrs'] as $j => $attrData) {
                $attrPath = "{$titlePath}.attrs.{$j}";
                $attr = $resolve($attrData, $title?->attrs, $attrPath);

                foreach ($attrData['options'] as $k => $optionData) {
                    $resolve($optionData, $attr?->options, "{$attrPath}.options.{$k}");
                }
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function syncTitles(BlueprintProductAttrGroup $group, array $titles): void
    {
        foreach ($this->omitted($group->titles, $titles) as $title) {
            $this->syncAttrs($title, []);
            $title->delete();
        }

        foreach ($titles as $data) {
            $title = isset($data['id']) ? $group->titles->find($data['id']) : $group->titles()->make();
            $title->fill(['name' => $data['name']])->save();

            $this->syncAttrs($title, $data['attrs']);
        }
    }

    private function syncAttrs(BlueprintProductAttrTitle $title, array $attrs): void
    {
        foreach ($this->omitted($title->attrs, $attrs) as $attr) {
            $this->syncOptions($attr, []);
            $attr->delete();
        }

        foreach ($attrs as $data) {
            $attr = isset($data['id']) ? $title->attrs->find($data['id']) : $title->attrs()->make();
            $attr->fill(['name' => $data['name'], 'type' => $data['type']])->save();

            $this->syncOptions($attr, $data['options']);
        }
    }

    private function syncOptions(BlueprintProductAttr $attr, array $options): void
    {
        foreach ($this->omitted($attr->options, $options) as $option) {
            $option->delete();
        }

        foreach ($options as $data) {
            $option = isset($data['id']) ? $attr->options->find($data['id']) : $attr->options()->make();
            $option->fill(['name' => $data['name']])->save();
        }
    }

    /**
     * Existing items whose ID is not present in the payload.
     */
    private function omitted(Collection $existing, array $items): Collection
    {
        return $existing->except(array_column($items, 'id'));
    }
}

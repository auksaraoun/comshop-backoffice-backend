<?php

namespace App\Services;

use App\Models\FilterGroup;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FilterGroupService
{
    private const RELATIONS = ['productType', 'attrs.options'];

    public function getFilterGroups(string $search, int $per_page, ?string $sort_by = null, ?string $sort_order = null): LengthAwarePaginator
    {
        $query = FilterGroup::select('filter_groups.*', 'product_types.name as product_type_name')
            ->join('product_types', 'product_types.id', 'filter_groups.product_type_id')
            ->whereNull('product_types.deleted_at');

        if ($search) {
            $query->where('product_types.name', 'ILIKE', '%'.$search.'%');
        }

        if ($sort_order && $sort_by) {
            $query->orderBy($sort_by, $sort_order);
        } else {
            $query->orderBy('id', 'asc');
        }

        return $query->with(self::RELATIONS)->paginate($per_page);
    }

    public function getFilterGroup(FilterGroup $group): FilterGroup
    {
        return $group->load(self::RELATIONS);
    }

    /**
     * Make the group match the given attributes exactly.
     */
    public function updateFilterGroup(array $data, FilterGroup $group): FilterGroup
    {
        return DB::transaction(function () use ($data, $group) {
            // Lock the group so concurrent updates cannot invalidate the ID checks below.
            $group = FilterGroup::whereHas('productType')
                ->lockForUpdate()
                ->findOrFail($group->id);

            $group->load(self::RELATIONS);

            $this->validateIds($data['attrs'], $group);

            $attrs = $this->sync($group->attrs(), $group->attrs, $data['attrs']);

            foreach ($data['attrs'] as $i => $attrData) {
                $this->sync($attrs[$i]->options(), $attrs[$i]->options, $attrData['options']);
            }

            $group->touch();

            return $group->load(self::RELATIONS);
        });
    }

    /**
     * Ensure every supplied ID exists under the correct parent within the group.
     *
     * @throws ValidationException
     */
    private function validateIds(array $attrs, FilterGroup $group): void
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

        foreach ($attrs as $i => $attrData) {
            $attr = $resolve($attrData, $group->attrs, "attrs.{$i}");

            foreach ($attrData['options'] as $j => $optionData) {
                $resolve($optionData, $attr?->options, "attrs.{$i}.options.{$j}");
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Make the relation match the given items; children of deleted items are removed by the database cascade.
     *
     * @return array The saved models, keyed like $items.
     */
    private function sync(HasMany $relation, Collection $existing, array $items): array
    {
        $models = array_map(
            fn ($item) => isset($item['id']) ? $existing->find($item['id']) : $relation->make(),
            $items,
        );

        $existing->diff(array_filter($models, fn ($model) => $model->exists))->each->delete();

        // Move renamed items to a temporary name first, so names can be swapped without hitting the unique index.
        foreach ($models as $i => $model) {
            if ($model->exists && $model->name !== $items[$i]['name']) {
                $model->update(['name' => (string) Str::uuid()]);
            }
        }

        foreach ($models as $i => $model) {
            $model->fill(['name' => $items[$i]['name']])->save();
        }

        return $models;
    }
}

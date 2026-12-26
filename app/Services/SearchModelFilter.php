<?php

namespace App\Services;

use App\Models\VehicleModel;
use Illuminate\Http\Request;

class SearchModelFilter
{
    /**
     * The picked models and every model of the picked series. A single model_id is
     * the older form of the same choice and counts only without the lists.
     *
     * @return list<int>
     */
    public static function resolveIds(Request $request): array
    {
        $ids = array_values(array_unique([
            ...self::idList($request->input('model_ids')),
            ...self::withDescendants(self::idList($request->input('series_ids'))),
        ]));

        return $ids !== [] ? $ids : self::idList($request->input('model_id'));
    }

    /**
     * The series themselves and everything below them.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    public static function withDescendants(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $found = VehicleModel::query()->whereIn('id', $ids)->pluck('id')->all();
        $level = $found;

        while ($level !== []) {
            $level = VehicleModel::query()->whereIn('parent_id', $level)->whereNotIn('id', $found)->pluck('id')->all();
            $found = [...$found, ...$level];
        }

        return array_map('intval', $found);
    }

    /**
     * Ids from an address. Anything that isn't a plain number is skipped, also a list inside the list.
     *
     * @return list<int>
     */
    public static function idList(mixed $values): array
    {
        return array_values(array_unique(array_filter(
            array_map('intval', array_filter((array) $values, 'is_scalar')),
            fn (int $id) => $id > 0,
        )));
    }
}

<?php

namespace App\Services;

use App\Models\VehicleModel;
use App\Models\VehicleModification;
use App\Support\ListingFields;
use App\Support\VehicleCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;

/** The exact versions a seller can pick from. The list comes from our own table and is empty until data is imported. */
class VehicleModifications
{
    /**
     * Grouped by generation. A group has a title only when the year fits more than one.
     *
     * @return list<array{title: ?string, items: list<array<string, mixed>>}>
     */
    public function forForm(Request $request): array
    {
        $check = Validator::make($request->query(), [
            'model_id' => ['required', 'integer'],
            'year' => ['required', 'integer', 'min:1950', 'max:'.(date('Y') + 1)],
            'fuel_type' => ListingFields::rule(ListingFields::FUELS),
            'body_type' => ListingFields::rule(ListingFields::BODIES),
        ]);

        if ($check->fails()) {
            return [];
        }

        $wanted = $check->validated();
        $found = $this->ofModel((int) $wanted['model_id'], (int) $wanted['year']);

        // A fact the source doesn't know hides nothing.
        foreach (['fuel_type', 'body_type'] as $fact) {
            if (filled($wanted[$fact] ?? null)) {
                $found = $found->filter(fn (VehicleModification $item) => $item->{$fact} === null || $item->{$fact} === $wanted[$fact]);
            }
        }

        $groups = $found->groupBy(fn (VehicleModification $item) => $item->generation.'|'.$item->generation_from);

        return $groups->values()->map(fn (Collection $items) => [
            'title' => $groups->count() > 1 ? $this->generationTitle($items->first()) : null,
            'items' => $items->map(fn (VehicleModification $item) => [
                'id' => $item->id,
                'name' => $this->label($item),
                'facts' => array_filter($item->only(VehicleModification::FACTS), fn ($value) => $value !== null),
            ])->values()->all(),
        ])->all();
    }

    /** Whether the picked modification is one of this car. */
    public function fits(?VehicleModification $modification, int $modelId): bool
    {
        $model = VehicleModel::query()->find($modelId);

        return $modification && $model && in_array($modification->model_id, array_filter([$model->id, $model->parent_id]), true);
    }

    /** @return Collection<int, VehicleModification> */
    private function ofModel(int $modelId, int $year): Collection
    {
        $model = VehicleModel::query()->find($modelId);

        if (! $model || $model->is_other) {
            return collect();
        }

        $own = $this->inYear($model->id, $year);

        if ($own->isNotEmpty() || ! $model->parent_id) {
            return $own;
        }

        // Our "320" is half a modification. The source has it under "3 Series", as "320d", "320i" and so on.
        $series = $this->inYear($model->parent_id, $year);
        $key = VehicleCatalog::key((string) $model->getRawOriginal('name'));
        $named = $series->filter(fn (VehicleModification $item) => str_starts_with(VehicleCatalog::key($item->name), $key));

        return $named->isNotEmpty() ? $named : $series;
    }

    /** @return Collection<int, VehicleModification> */
    private function inYear(int $modelId, int $year): Collection
    {
        return VehicleModification::query()
            ->where('model_id', $modelId)
            ->where(fn (Builder $query) => $query->whereNull('year_from')->orWhere('year_from', '<=', $year))
            ->where(fn (Builder $query) => $query->whereNull('year_to')->orWhere('year_to', '>=', $year))
            ->orderBy('generation_from')
            ->orderBy('name')
            ->orderBy('engine_power_hp')
            ->get();
    }

    private function generationTitle(VehicleModification $item): string
    {
        $years = $item->generation_from
            ? $item->generation_from.'–'.($item->generation_to ?? __('messages.modification_now'))
            : null;

        return implode(', ', array_filter([$item->generation, $years]));
    }

    /** The power tells versions with the same name apart. */
    private function label(VehicleModification $item): string
    {
        if (! $item->engine_power_hp || preg_match('/\b'.$item->engine_power_hp.'\b/', $item->name)) {
            return $item->name;
        }

        return $item->name.' ('.$item->engine_power_hp.' '.__('messages.hp').')';
    }
}

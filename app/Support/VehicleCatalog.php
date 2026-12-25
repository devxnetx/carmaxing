<?php

namespace App\Support;

use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The one list of car brands and models, kept in database/data/vehicle_catalog.json.
 * The seeder, the website, the app, and the imports all read their names from it.
 */
final class VehicleCatalog
{
    public const OTHER = 'Other';

    /** Keeps "Other" under every named model. */
    public const OTHER_SORT = 65535;

    /** Brands and models that came from an import or an admin sit under the listed ones. */
    public const ADDED_SORT = 999;

    /** @var list<array{name: string, popular?: bool, aliases?: list<string>, models: list<string|array{name: string, models: list<string>}>}>|null */
    private static ?array $brands = null;

    /** @var array<string, string>|null */
    private static ?array $names = null;

    /** @return list<array{name: string, popular?: bool, aliases?: list<string>, models: list<string|array{name: string, models: list<string>}>}> */
    public static function brands(): array
    {
        return self::$brands ??= json_decode(
            (string) file_get_contents(database_path('data/vehicle_catalog.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        )['brands'];
    }

    /** "Citroën", "citroen" and "CITROEN" are the same name. So are "C-Class" and "C Class". */
    public static function key(string $name): string
    {
        $name = str_replace('+', ' plus ', $name);
        $key = preg_replace('/[^a-z0-9]+/', '', Str::lower(Str::ascii($name))) ?? '';

        return $key !== '' ? $key : Str::lower(trim($name));
    }

    /** The name we use for a brand that another site may spell differently. */
    public static function canonicalBrand(string $name): string
    {
        return self::brandNames()[self::key($name)] ?? trim($name);
    }

    /**
     * Splits "Land Rover Discovery Sport" into the brand and the model.
     *
     * @return array{0: string, 1: ?string}
     */
    public static function splitBrand(string $text): array
    {
        $words = preg_split('/\s+/', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        for ($length = min(3, count($words)); $length > 1; $length--) {
            if (isset(self::brandNames()[self::key(implode(' ', array_slice($words, 0, $length)))])) {
                return [
                    implode(' ', array_slice($words, 0, $length)),
                    implode(' ', array_slice($words, $length)) ?: null,
                ];
            }
        }

        return [$words[0] ?? '', implode(' ', array_slice($words, 1)) ?: null];
    }

    /**
     * Adds what is missing and marks the "Other" choices. It never renames or deletes,
     * so ads, imports, and what an admin added stay as they are.
     *
     * @return array{brands: int, models: int}
     */
    public static function sync(): array
    {
        $added = DB::transaction(function () {
            $brands = 0;
            $models = 0;
            $existing = VehicleBrand::query()->orderBy('id')->get()
                ->keyBy(fn (VehicleBrand $brand) => self::key((string) $brand->getRawOriginal('name')));
            $order = (int) VehicleBrand::query()->where('sort_order', '<', self::ADDED_SORT)->max('sort_order');

            foreach (self::brands() as $row) {
                $brand = $existing->get(self::key($row['name']));

                if (! $brand) {
                    $brand = VehicleBrand::query()->create([
                        'name' => $row['name'],
                        'slug' => self::brandSlug($row['name']),
                        'is_popular' => $row['popular'] ?? false,
                        'sort_order' => ++$order,
                    ]);
                    $brands++;
                }

                $models += self::addModels($brand, $row['models']);
            }

            self::otherBrand();
            VehicleBrand::query()->get()->each(fn (VehicleBrand $brand) => self::otherModel($brand));

            return ['brands' => $brands, 'models' => $models];
        });

        CatalogCache::clear();

        return $added;
    }

    public static function otherBrand(): VehicleBrand
    {
        $brand = VehicleBrand::query()->where('is_other', true)->first()
            ?? VehicleBrand::query()->firstOrNew(['slug' => 'other'], ['name' => self::OTHER]);

        $brand->fill(['is_other' => true, 'sort_order' => self::OTHER_SORT])->save();

        return $brand;
    }

    public static function otherModel(VehicleBrand $brand): VehicleModel
    {
        $models = VehicleModel::query()->where('brand_id', $brand->id)->whereNull('parent_id');

        $model = (clone $models)->where('is_other', true)->first()
            ?? (clone $models)->whereRaw('LOWER(name) = ?', ['other'])->first()
            ?? new VehicleModel([
                'brand_id' => $brand->id,
                'name' => self::OTHER,
                'slug' => self::modelSlug($brand, self::OTHER),
                'type' => 'model',
            ]);

        $model->fill(['is_other' => true, 'sort_order' => self::OTHER_SORT]);

        if ($model->isDirty()) {
            $model->save();
        }

        return $model;
    }

    public static function addBrand(string $name): VehicleBrand
    {
        $brand = VehicleBrand::query()->create([
            'name' => trim($name),
            'slug' => self::brandSlug($name),
            'is_popular' => false,
            'sort_order' => self::ADDED_SORT,
        ]);

        self::otherModel($brand);
        CatalogCache::clear();

        return $brand;
    }

    public static function addModel(VehicleBrand $brand, string $name, ?VehicleModel $series = null): VehicleModel
    {
        $model = VehicleModel::query()->create([
            'brand_id' => $brand->id,
            'parent_id' => $series?->id,
            'name' => trim($name),
            'slug' => self::modelSlug($brand, $series ? $series->slug.'-'.$name : $name),
            'type' => 'model',
            'sort_order' => self::ADDED_SORT,
        ]);

        CatalogCache::clear();

        return $model;
    }

    public static function findBrand(string $name): ?VehicleBrand
    {
        $key = self::key(self::canonicalBrand($name));

        return VehicleBrand::query()->orderBy('id')->get()
            ->first(fn (VehicleBrand $brand) => self::key((string) $brand->getRawOriginal('name')) === $key);
    }

    public static function findModel(VehicleBrand $brand, string $name, ?VehicleModel $series = null): ?VehicleModel
    {
        $key = self::key($name);

        return VehicleModel::query()
            ->where('brand_id', $brand->id)
            ->when($series, fn ($query) => $query->where('parent_id', $series->id))
            ->orderBy('id')
            ->get()
            ->first(fn (VehicleModel $model) => self::key((string) $model->getRawOriginal('name')) === $key);
    }

    /** @param  list<string|array{name: string, models: list<string>}>  $rows */
    private static function addModels(VehicleBrand $brand, array $rows): int
    {
        $added = 0;
        $existing = [];
        $slugs = [];

        foreach (VehicleModel::query()->where('brand_id', $brand->id)->orderBy('id')->get() as $model) {
            $existing[$model->type.':'.(int) $model->parent_id.':'.self::key((string) $model->getRawOriginal('name'))] = $model;
            $slugs[$model->slug] = true;
        }

        $place = function (string $name, string $type, ?VehicleModel $parent, int $position) use ($brand, &$existing, &$slugs, &$added): VehicleModel {
            $key = $type.':'.(int) $parent?->id.':'.self::key($name);

            if (isset($existing[$key])) {
                $existing[$key]->sort_order = $position;

                if ($existing[$key]->isDirty()) {
                    $existing[$key]->save();
                }

                return $existing[$key];
            }

            $base = Str::slug($parent ? $parent->slug.'-'.$name : $name) ?: 'model';
            $slug = $base;

            for ($number = 2; isset($slugs[$slug]); $number++) {
                $slug = $base.'-'.$number;
            }

            $slugs[$slug] = true;
            $added++;

            return $existing[$key] = VehicleModel::query()->create([
                'brand_id' => $brand->id,
                'parent_id' => $parent?->id,
                'name' => $name,
                'slug' => $slug,
                'type' => $type,
                'sort_order' => $position,
            ]);
        };

        foreach ($rows as $index => $row) {
            if (is_string($row)) {
                $place($row, 'model', null, $index + 1);

                continue;
            }

            $series = $place($row['name'], 'series', null, $index + 1);

            foreach ($row['models'] as $childIndex => $child) {
                $place($child, 'model', $series, $childIndex + 1);
            }
        }

        return $added;
    }

    /** @return array<string, string> */
    private static function brandNames(): array
    {
        if (self::$names !== null) {
            return self::$names;
        }

        $names = [];

        foreach (self::brands() as $brand) {
            foreach ([$brand['name'], ...($brand['aliases'] ?? [])] as $name) {
                $names[self::key($name)] = $brand['name'];
            }
        }

        return self::$names = $names;
    }

    private static function brandSlug(string $name): string
    {
        return self::freeSlug($name, 'brand', fn (string $slug) => VehicleBrand::query()->where('slug', $slug)->exists());
    }

    private static function modelSlug(VehicleBrand $brand, string $name): string
    {
        return self::freeSlug($name, 'model', fn (string $slug) => VehicleModel::query()
            ->where('brand_id', $brand->id)
            ->where('slug', $slug)
            ->exists());
    }

    /** @param  callable(string): bool  $taken */
    private static function freeSlug(string $name, string $fallback, callable $taken): string
    {
        $base = Str::slug($name) ?: $fallback;
        $slug = $base;

        for ($number = 2; $taken($slug); $number++) {
            $slug = $base.'-'.$number;
        }

        return $slug;
    }
}

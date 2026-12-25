<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuctionLot;
use App\Models\Listing;
use App\Models\Tender;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use App\Services\ListingShowService;
use App\Support\CatalogCache;
use App\Support\VehicleCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CatalogController extends Controller
{
    /** Everything that points at a brand or a model. */
    private const USERS = [Listing::class, Tender::class, AuctionLot::class];

    public function index(): View
    {
        return view('admin.catalog.index', [
            'typed' => $this->typedNames(),
            'brands' => VehicleBrand::query()
                ->withCount([
                    'listings',
                    'models' => fn ($query) => $query->where('type', 'model')->where('is_other', false),
                ])
                ->orderBy('is_other')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function show(VehicleBrand $brand): View
    {
        return view('admin.catalog.show', [
            'brand' => $brand,
            'models' => $brand->models()->with('parent')->where('type', 'model')->orderBy('name')->get()
                ->sortBy(fn (VehicleModel $model) => (int) $model->is_other.'|'.$model->parent?->name.'|'.$model->name, SORT_NATURAL)
                ->values(),
            'series' => $brand->series()->get(),
            'counts' => Listing::query()
                ->where('brand_id', $brand->id)
                ->selectRaw('model_id, COUNT(*) as total')
                ->groupBy('model_id')
                ->pluck('total', 'model_id'),
        ]);
    }

    public function storeBrand(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60']]);

        if (VehicleCatalog::findBrand($data['name'])) {
            throw ValidationException::withMessages(['name' => __('admin.catalog_exists')]);
        }

        return redirect()
            ->route('admin.catalog.show', VehicleCatalog::addBrand($data['name']))
            ->with('success', __('admin.catalog_brand_added'));
    }

    public function storeModel(Request $request, VehicleBrand $brand): RedirectResponse
    {
        abort_if($brand->is_other, 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'parent_id' => [
                'nullable',
                Rule::exists('vehicle_models', 'id')->where('brand_id', $brand->id)->where('type', 'series'),
            ],
        ]);

        $series = isset($data['parent_id']) ? VehicleModel::query()->find($data['parent_id']) : null;

        if (VehicleCatalog::findModel($brand, $data['name'], $series)) {
            throw ValidationException::withMessages(['name' => __('admin.catalog_exists')]);
        }

        VehicleCatalog::addModel($brand, $data['name'], $series);

        return back()->with('success', __('admin.catalog_model_added'));
    }

    /** Puts a typed name on the list and moves the ads that used it. */
    public function adopt(Request $request, ListingShowService $shows): RedirectResponse
    {
        $data = $request->validate([
            'brand_id' => ['required', 'exists:vehicle_brands,id'],
            'typed_brand' => ['nullable', 'string', 'max:60'],
            'typed_model' => ['nullable', 'string', 'max:60'],
            'brand' => ['required_with:typed_brand', 'nullable', 'string', 'max:60'],
            'model' => ['required_with:typed_model', 'nullable', 'string', 'max:60'],
        ]);

        DB::transaction(function () use ($data, $shows) {
            $typedBrand = $data['typed_brand'] ?? null;
            $typedModel = $data['typed_model'] ?? null;

            $brand = $typedBrand === null
                ? VehicleBrand::query()->findOrFail($data['brand_id'])
                : (VehicleCatalog::findBrand($data['brand']) ?? VehicleCatalog::addBrand($data['brand']));

            $model = $typedModel === null
                ? VehicleCatalog::otherModel($brand)
                : (VehicleCatalog::findModel($brand, $data['model']) ?? VehicleCatalog::addModel($brand, $data['model']));

            foreach ([Listing::class, Tender::class] as $class) {
                $class::query()
                    ->where('brand_id', $data['brand_id'])
                    ->where('custom_brand', $typedBrand)
                    ->where('custom_model', $typedModel)
                    ->get()
                    ->each(function (Listing|Tender $ad) use ($brand, $model, $shows) {
                        $ad->timestamps = false;
                        $ad->fill([
                            'brand_id' => $brand->id,
                            'model_id' => $model->id,
                            'custom_brand' => null,
                            'custom_model' => null,
                        ])->save();

                        if ($ad instanceof Listing) {
                            $shows->forget($ad);
                        }
                    });
            }
        });

        return back()->with('success', __('admin.catalog_model_added'));
    }

    public function destroyBrand(VehicleBrand $brand): RedirectResponse
    {
        abort_if($brand->is_other, 404);

        if ($this->isUsed('brand_id', [$brand->id])) {
            return back()->with('error', __('admin.catalog_in_use'));
        }

        $brand->delete();
        CatalogCache::clear();

        return redirect()->route('admin.catalog.index')->with('success', __('admin.catalog_deleted'));
    }

    public function destroyModel(VehicleBrand $brand, VehicleModel $model): RedirectResponse
    {
        abort_if($model->is_other || $model->isSeries(), 404);

        if ($this->isUsed('model_id', $model->descendantIds())) {
            return back()->with('error', __('admin.catalog_in_use'));
        }

        $model->delete();
        CatalogCache::clear();

        return back()->with('success', __('admin.catalog_deleted'));
    }

    /**
     * Deleting a brand or a model deletes its ads with it, so a used one has to stay.
     *
     * @param  list<int>  $ids
     */
    private function isUsed(string $column, array $ids): bool
    {
        foreach (self::USERS as $class) {
            if ($class::query()->whereIn($column, $ids)->exists()) {
                return true;
            }
        }

        return false;
    }

    /** @return Collection<int, object{brand_id: int, brand: ?VehicleBrand, custom_brand: ?string, custom_model: ?string, total: int}> */
    private function typedNames(): Collection
    {
        $rows = collect([Listing::class, Tender::class])
            ->flatMap(fn (string $class) => $class::query()
                ->toBase()
                ->where(fn ($query) => $query->whereNotNull('custom_brand')->orWhereNotNull('custom_model'))
                ->groupBy('brand_id', 'custom_brand', 'custom_model')
                ->selectRaw('brand_id, custom_brand, custom_model, COUNT(*) as total')
                ->get())
            ->groupBy(fn (object $row) => json_encode([(int) $row->brand_id, $row->custom_brand, $row->custom_model]));

        $brands = VehicleBrand::query()->get()->keyBy('id');

        return $rows
            ->map(fn (Collection $same) => (object) [
                'brand_id' => (int) $same->first()->brand_id,
                'brand' => $brands->get($same->first()->brand_id),
                'custom_brand' => $same->first()->custom_brand,
                'custom_model' => $same->first()->custom_model,
                'total' => (int) $same->sum('total'),
            ])
            ->sortByDesc('total')
            ->values();
    }
}

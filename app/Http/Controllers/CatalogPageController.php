<?php

namespace App\Http\Controllers;

use App\Models\Listing;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use App\Services\ListingSearchService;
use App\Support\LastPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CatalogPageController extends Controller
{
    public function __construct(private ListingSearchService $search) {}

    public function brand(Request $request, string $brand): View|RedirectResponse
    {
        $brand = VehicleBrand::query()->where('slug', $brand)->firstOrFail();

        return $this->page($request, $brand, null);
    }

    public function model(Request $request, string $brand, string $model): View|RedirectResponse
    {
        $brand = VehicleBrand::query()->where('slug', $brand)->firstOrFail();
        $model = VehicleModel::query()
            ->where('brand_id', $brand->id)
            ->where('slug', $model)
            ->firstOrFail();

        $live = Listing::query()->inMarket()->where('model_id', $model->id)->exists();
        abort_unless($live, 404);

        return $this->page($request, $brand, $model);
    }

    private function page(Request $request, VehicleBrand $brand, ?VehicleModel $model): View|RedirectResponse
    {
        $filters = ['brand_id' => $brand->id, 'page' => max(1, $request->integer('page', 1))];

        if ($model) {
            $filters['model_id'] = $model->id;
        }

        $listings = $this->search->search(Request::create('/search', 'GET', $filters), 24);

        if ($redirect = LastPage::redirect($listings)) {
            return $redirect;
        }

        $name = $model ? $brand->name.' '.$model->name : $brand->name;

        return view('catalog.make', [
            'title' => __('messages.catalog_ads', ['name' => $name]),
            'count' => $listings->total(),
            'listings' => $listings,
            'favoritedIds' => auth()->check()
                ? auth()->user()->favorites()->pluck('listing_id')->all()
                : [],
        ]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Listing;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use App\Services\ListingSearchService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CatalogPageController extends Controller
{
    public function __construct(private ListingSearchService $search) {}

    public function brand(string $brand): View
    {
        $brand = VehicleBrand::query()->where('slug', $brand)->firstOrFail();

        return $this->page($brand, null);
    }

    public function model(string $brand, string $model): View
    {
        $brand = VehicleBrand::query()->where('slug', $brand)->firstOrFail();
        $model = VehicleModel::query()
            ->where('brand_id', $brand->id)
            ->where('slug', $model)
            ->firstOrFail();

        $live = Listing::query()->inMarket()->where('model_id', $model->id)->exists();
        abort_unless($live, 404);

        return $this->page($brand, $model);
    }

    private function page(VehicleBrand $brand, ?VehicleModel $model): View
    {
        $filters = ['brand_id' => $brand->id];

        if ($model) {
            $filters['model_id'] = $model->id;
        }

        $listings = $this->search->search(Request::create('/search', 'GET', $filters), 24);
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

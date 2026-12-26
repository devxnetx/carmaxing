<?php

namespace App\Http\Controllers;

use App\Enums\SearchScope;
use App\Models\Company;
use App\Models\Region;
use App\Models\VehicleBrand;
use App\Services\AuctionLotSearchService;
use App\Services\CatalogCountService;
use App\Services\ListingSearchService;
use App\Services\ProductEvents;
use App\Services\SearchFilterHelper;
use App\Services\SearchHistoryService;
use App\Services\TenderSearchService;
use App\Services\WiderSearch;
use App\Support\CatalogCache;
use App\Support\LastPage;
use App\Support\LocationCatalog;
use App\Support\SearchSeoBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SearchController extends Controller
{
    public function __construct(
        private ListingSearchService $listingSearch,
        private AuctionLotSearchService $importSearch,
        private TenderSearchService $auctionSearch,
        private SearchFilterHelper $filterHelper,
        private SearchHistoryService $searchHistory,
        private CatalogCountService $catalogCounts,
    ) {}

    public function form(Request $request): View|RedirectResponse
    {
        $scope = SearchScope::fromRequest($request->input('scope'));

        // The cars for parts have their form above the results.
        if ($scope === SearchScope::Parts) {
            return redirect()->to($this->filterHelper->resultsUrlFromRequest($request, $scope));
        }

        return view('search.form', $this->catalogViewData($request, $scope, extendedOpen: true));
    }

    public function index(Request $request): View|RedirectResponse
    {
        return $this->results($request, SearchScope::Listings);
    }

    /** The number on the search button while the visitor changes the filters. */
    public function count(Request $request): JsonResponse
    {
        $count = $this->listingSearch->count($request);

        return response()->json([
            'count' => $count,
            'label' => trans_choice('messages.search_show_count', $count, ['count' => number_format($count)]),
        ]);
    }

    public function imports(Request $request): View|RedirectResponse
    {
        return $this->results($request, SearchScope::Imports);
    }

    public function auctions(Request $request): View|RedirectResponse
    {
        return $this->results($request, SearchScope::Auctions);
    }

    /** Cars for parts, with a filter by part. */
    public function parts(Request $request): View|RedirectResponse
    {
        return $this->results($request, SearchScope::Parts);
    }

    private function results(Request $request, SearchScope $scope): View|RedirectResponse
    {
        if ($user = $request->user()) {
            $this->searchHistory->record($user, $request, $scope);
        }

        $data = $this->catalogViewData($request, $scope, extendedOpen: false);

        return match ($scope) {
            SearchScope::Listings => $this->listingResults($request, $data),
            SearchScope::Imports => $this->importResults($request, $data),
            SearchScope::Auctions => $this->auctionResults($request, $data),
            SearchScope::Parts => $this->partsResults($request, $data),
        };
    }

    /** @param  array<string, mixed>  $data */
    private function listingResults(Request $request, array $data): View|RedirectResponse
    {
        $listings = $this->listingSearch->search($request);

        if ($redirect = LastPage::redirect($listings)) {
            return $redirect;
        }

        $promoted = $this->listingSearch->pinnedPromotions($request);

        if ($request->integer('page', 1) <= 1) {
            app(ProductEvents::class)->record(
                ProductEvents::SEARCH,
                null,
                $request->user()?->id,
                app(ProductEvents::class)->source($request),
            );
        }

        $favoritedIds = auth()->check()
            ? auth()->user()->favorites()->pluck('listing_id')->all()
            : [];

        $searchSeo = app(SearchSeoBuilder::class)->fromRequest($request, $listings->total());

        $viewMode = $request->input('view', 'grid') === 'list' ? 'list' : 'grid';

        return view('search.index', array_merge($data, [
            'listings' => $listings,
            'promoted' => $promoted,
            'favoritedIds' => $favoritedIds,
            'searchSeo' => $searchSeo,
            'viewMode' => $viewMode,
            'widerSearches' => $listings->isEmpty() ? app(WiderSearch::class)->suggestions($request) : [],
        ]));
    }

    /** @param  array<string, mixed>  $data */
    private function partsResults(Request $request, array $data): View|RedirectResponse
    {
        $listings = $this->listingSearch->search($request, scope: SearchScope::Parts);

        if ($redirect = LastPage::redirect($listings)) {
            return $redirect;
        }

        return view('search.parts', array_merge($data, [
            'listings' => $listings,
            'part' => ListingSearchService::wantedPart($request),
            'modifications' => $this->listingSearch->partModifications($request),
            'dealer' => $request->filled('company_id') ? Company::query()->find($request->integer('company_id')) : null,
            'favoritedIds' => auth()->check() ? auth()->user()->favorites()->pluck('listing_id')->all() : [],
        ]));
    }

    /** @param  array<string, mixed>  $data */
    private function importResults(Request $request, array $data): View|RedirectResponse
    {
        $lots = $this->importSearch->search($request);

        if ($redirect = LastPage::redirect($lots)) {
            return $redirect;
        }

        $seoRequest = $request->duplicate()->merge(['scope' => SearchScope::Imports->value]);
        $searchSeo = app(SearchSeoBuilder::class)->fromRequest($seoRequest, $lots->total());
        $viewMode = $request->input('view', 'grid') === 'list' ? 'list' : 'grid';

        return view('search.imports', array_merge($data, [
            'lots' => $lots,
            'searchSeo' => $searchSeo,
            'viewMode' => $viewMode,
        ]));
    }

    /** @param  array<string, mixed>  $data */
    private function auctionResults(Request $request, array $data): View|RedirectResponse
    {
        $tenders = $this->auctionSearch->search($request);

        if ($redirect = LastPage::redirect($tenders)) {
            return $redirect;
        }

        return view('search.auctions', array_merge($data, [
            'tenders' => $tenders,
            'searchHeading' => __('messages.search_scope_auctions'),
            'searchDescription' => __('messages.search_auctions_description', ['count' => $tenders->total()]),
        ]));
    }

    /** @return array<string, mixed> */
    private function catalogViewData(Request $request, SearchScope $scope, bool $extendedOpen): array
    {
        return [
            'scope' => $scope,
            'brands' => CatalogCache::brands(),
            'brandCounts' => $this->catalogCounts->brandCounts($scope),
            'regionCounts' => $scope === SearchScope::Listings ? $this->catalogCounts->regionCounts() : [],
            'regions' => CatalogCache::regions(),
            'featureCategories' => CatalogCache::featureCategories(),
            'countries' => LocationCatalog::countriesForLocale(),
            'filters' => $this->filterHelper->normalizeFilters($request->all()),
            'extendedOpen' => $extendedOpen,
            'correctSearchUrl' => $this->filterHelper->formUrlFromRequest($request, $scope),
            'resultsRoute' => route($scope->resultsRouteName()),
        ];
    }

    public function cities(Region $region): JsonResponse
    {
        return response()->json([
            'cities' => $this->catalogCounts->citiesWithCounts($region),
        ]);
    }

    public function models(Request $request, VehicleBrand $brand): JsonResponse
    {
        $scope = SearchScope::fromRequest($request->input('scope'));

        return response()->json(
            $this->catalogCounts->brandModelsResponse($brand, $scope),
        );
    }

    public function modelTree(Request $request, VehicleBrand $brand): JsonResponse
    {
        $scope = SearchScope::fromRequest($request->input('scope'));
        $payload = $this->catalogCounts->brandModelsResponse($brand, $scope);

        return response()->json($payload['series']);
    }
}

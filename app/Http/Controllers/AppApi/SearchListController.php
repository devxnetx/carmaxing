<?php

namespace App\Http\Controllers\AppApi;

use App\Enums\SearchScope;
use App\Http\Controllers\Controller;
use App\Models\SavedSearch;
use App\Models\SearchHistory;
use App\Services\SavedSearches;
use App\Services\SearchFilterHelper;
use App\Support\AppApi\AppFeatures;
use App\Support\AppApi\PublicUrl;
use App\Support\SearchSeoBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The saved searches and the search history of the signed-in person. The website shows the same lists. */
class SearchListController extends Controller
{
    public function __construct(
        private SavedSearches $saved,
        private SearchFilterHelper $filterHelper,
    ) {}

    public function saved(Request $request): JsonResponse
    {
        $searches = $request->user()->savedSearches()->latest()->get();

        return response()->json([
            'data' => $searches->map(fn (SavedSearch $search) => $this->savedRow($search))->values()->all(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $search = $this->saved->save($request->user(), $request);

        if (! $search) {
            return response()->json(['message' => __('messages.saved_search_empty')], 422);
        }

        return response()->json([
            'data' => $this->savedRow($search),
            'message' => __('messages.saved_search_created'),
        ], 201);
    }

    public function toggleAlert(Request $request, int $id): JsonResponse
    {
        $search = $request->user()->savedSearches()->findOrFail($id);
        $this->saved->toggleAlert($search);

        return response()->json(['data' => $this->savedRow($search)]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $request->user()->savedSearches()->findOrFail($id)->delete();

        return response()->json(['message' => __('messages.saved_search_deleted')]);
    }

    public function history(Request $request): JsonResponse
    {
        $searches = $request->user()->searchHistories()->orderByDesc('searched_at')->get();

        return response()->json([
            'data' => $searches->map(fn (SearchHistory $search) => [
                'id' => $search->id,
                'label' => app(SearchSeoBuilder::class)->labelForFilters($search->filters ?? []),
                'searched_at' => $search->searched_at?->toIso8601String(),
                ...$this->target($search->filters ?? []),
            ])->values()->all(),
        ]);
    }

    public function destroyHistory(Request $request, int $id): JsonResponse
    {
        $request->user()->searchHistories()->findOrFail($id)->delete();

        return response()->json(['message' => __('messages.search_history_deleted')]);
    }

    public function clearHistory(Request $request): JsonResponse
    {
        $request->user()->searchHistories()->delete();

        return response()->json(['message' => __('messages.search_history_cleared')]);
    }

    /** @return array<string, mixed> */
    private function savedRow(SavedSearch $search): array
    {
        return [
            'id' => $search->id,
            'name' => $search->name,
            'alert_enabled' => (bool) $search->alert_enabled,
            'last_match_count' => $search->last_match_count,
            ...$this->target($search->filters ?? []),
        ];
    }

    /**
     * What a tap opens. The app sends "query" to /listings as it is, because the website has filters
     * that the app's own form doesn't. The app has no list of company auctions, so those open on the website.
     *
     * @param  array<string, mixed>  $filters
     * @return array{query: ?string, web_url: string}
     */
    private function target(array $filters): array
    {
        $scope = SearchScope::tryFrom((string) ($filters['scope'] ?? '')) ?? SearchScope::Listings;
        $webUrl = PublicUrl::page($this->filterHelper->searchUrlFromFilters($filters));
        unset($filters['scope']);

        return [
            'query' => match (true) {
                $scope === SearchScope::Listings => $this->query($filters),
                $scope === SearchScope::Parts && AppFeatures::knowsParts() => $this->query(['for_parts' => 1, ...$filters]),
                default => null,
            },
            'web_url' => $webUrl,
        ];
    }

    /** @param  array<string, mixed>  $filters */
    private function query(array $filters): string
    {
        return http_build_query($this->filterHelper->normalizeFilters($filters), '', '&', PHP_QUERY_RFC3986);
    }
}

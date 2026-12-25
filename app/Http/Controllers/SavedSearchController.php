<?php

namespace App\Http\Controllers;

use App\Enums\SearchScope;
use App\Models\SavedSearch;
use App\Services\SearchFilterHelper;
use App\Support\SearchSeoBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SavedSearchController extends Controller
{
    public function __construct(
        private SearchFilterHelper $filterHelper,
    ) {}

    public function index(): View
    {
        $searches = auth()->user()
            ->savedSearches()
            ->latest()
            ->get();

        return view('saved-searches.index', compact('searches'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:120'],
            'alert_enabled' => ['boolean'],
        ]);

        $filters = $this->filterHelper->filtersFromRequest($request);
        $filters['scope'] = SearchScope::fromRequest($request->input('scope'))->value;

        if (count($filters) === 1 && isset($filters['scope'])) {
            return back()->with('error', __('messages.saved_search_empty'));
        }

        auth()->user()->savedSearches()->create([
            'name' => $data['name'] ?: Str::limit(app(SearchSeoBuilder::class)->labelForFilters($filters), 110),
            'filters' => $filters,
            'alert_enabled' => $request->boolean('alert_enabled', true),
            'last_match_count' => 0,
        ]);

        return back()->with('success', __('messages.saved_search_created'));
    }

    public function destroy(SavedSearch $savedSearch): RedirectResponse
    {
        abort_unless($savedSearch->user_id === auth()->id(), 403);
        $savedSearch->delete();

        return back()->with('success', __('messages.saved_search_deleted'));
    }

    public function toggleAlert(SavedSearch $savedSearch): RedirectResponse
    {
        abort_unless($savedSearch->user_id === auth()->id(), 403);
        $savedSearch->update(['alert_enabled' => ! $savedSearch->alert_enabled]);

        return back()->with('success', __('messages.saved_search_updated'));
    }
}

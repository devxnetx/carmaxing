<?php

namespace App\Http\Controllers;

use App\Enums\SearchScope;
use App\Models\SavedSearch;
use App\Services\SavedSearchAlertService;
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
        private SavedSearchAlertService $alerts,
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

        $search = auth()->user()->savedSearches()->make([
            'name' => $data['name'] ?: Str::limit(app(SearchSeoBuilder::class)->labelForFilters($filters), 110),
            'filters' => $filters,
            'alert_enabled' => $request->boolean('alert_enabled', true),
        ]);
        $search->last_match_count = $this->alerts->matchCount($search);
        $search->save();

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
        $enabled = ! $savedSearch->alert_enabled;

        $savedSearch->update([
            'alert_enabled' => $enabled,
            // The time without alerts is not made up for in one big email.
            ...($enabled ? ['alerts_checked_at' => now()] : []),
        ]);

        return back()->with('success', __('messages.saved_search_updated'));
    }
}

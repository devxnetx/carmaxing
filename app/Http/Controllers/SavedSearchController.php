<?php

namespace App\Http\Controllers;

use App\Models\SavedSearch;
use App\Services\SavedSearches;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SavedSearchController extends Controller
{
    public function __construct(
        private SavedSearches $saved,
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
        if (! $this->saved->save($request->user(), $request)) {
            return back()->with('error', __('messages.saved_search_empty'));
        }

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
        $this->saved->toggleAlert($savedSearch);

        return back()->with('success', __('messages.saved_search_updated'));
    }
}

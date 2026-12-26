<?php

namespace App\Services;

use App\Enums\SearchScope;
use App\Models\SavedSearch;
use App\Models\User;
use App\Support\SearchSeoBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Saved searches, the same from the website and from the app. */
class SavedSearches
{
    public function __construct(
        private SearchFilterHelper $filterHelper,
        private SearchSeoBuilder $labels,
        private SavedSearchAlertService $alerts,
    ) {}

    /** Null when the search has no filters, because it would match every car. */
    public function save(User $user, Request $request): ?SavedSearch
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:120'],
            'alert_enabled' => ['boolean'],
        ]);

        $filters = $this->filterHelper->filtersFromRequest($request);

        if ($filters === []) {
            return null;
        }

        $filters['scope'] = SearchScope::fromRequest($request->input('scope'))->value;

        $search = $user->savedSearches()->make([
            'name' => ($data['name'] ?? null) ?: Str::limit($this->labels->labelForFilters($filters), 110),
            'filters' => $filters,
            'alert_enabled' => $request->boolean('alert_enabled', true),
        ]);
        $search->last_match_count = $this->alerts->matchCount($search);
        $search->save();

        return $search;
    }

    public function toggleAlert(SavedSearch $search): void
    {
        $this->setAlert($search, ! $search->alert_enabled);
    }

    public function setAlert(SavedSearch $search, bool $enabled): void
    {
        if ($search->alert_enabled === $enabled) {
            return;
        }

        $search->update([
            'alert_enabled' => $enabled,
            // The time without alerts is not made up for in one big email.
            ...($enabled ? ['alerts_checked_at' => now()] : []),
        ]);
    }
}

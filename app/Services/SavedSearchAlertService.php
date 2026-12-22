<?php

namespace App\Services;

use App\Enums\SearchScope;
use App\Mail\SavedSearchAlertMail;
use App\Models\Listing;
use App\Models\SavedSearch;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

class SavedSearchAlertService
{
    public function __construct(
        private ListingSearchService $listingSearch,
        private AuctionLotSearchService $importSearch,
    ) {}

    public function matchCount(SavedSearch $savedSearch): int
    {
        $filters = $savedSearch->filters ?? [];
        $scope = SearchScope::fromRequest($filters['scope'] ?? null);
        unset($filters['scope']);

        $request = Request::create(route($scope->resultsRouteName()), 'GET', $filters);

        return match ($scope) {
            SearchScope::Imports => $this->importSearch->count($request),
            default => $this->listingSearch->count($request),
        };
    }

    public function notifyDue(): int
    {
        $sent = 0;

        SavedSearch::query()
            ->where('alert_enabled', true)
            ->with('user')
            ->chunkById(50, function ($searches) use (&$sent) {
                foreach ($searches as $search) {
                    if (! $search->user?->email) {
                        continue;
                    }

                    $count = $this->matchCount($search);
                    $ending = $this->endingAuctions($search);
                    $hasNew = $count > $search->last_match_count;
                    $noteAuctions = $ending->isNotEmpty()
                        && ($search->auction_noted_on === null || ! $search->auction_noted_on->isToday());

                    if (! $hasNew && ! $noteAuctions) {
                        continue;
                    }

                    Mail::to($search->user->email)->send(new SavedSearchAlertMail(
                        $search,
                        max(0, $count - $search->last_match_count),
                        $count,
                        $noteAuctions ? $ending : collect(),
                    ));

                    $update = ['last_notified_at' => now()];

                    if ($hasNew) {
                        $update['last_match_count'] = $count;
                    }

                    if ($noteAuctions) {
                        $update['auction_noted_on'] = now()->toDateString();
                    }

                    $search->update($update);

                    $sent++;
                }
            });

        return $sent;
    }

    /** @return Collection<int, Listing> */
    public function endingAuctions(SavedSearch $savedSearch): Collection
    {
        $filters = $savedSearch->filters ?? [];
        $scope = SearchScope::fromRequest($filters['scope'] ?? null);

        if ($scope === SearchScope::Imports) {
            return collect();
        }

        unset($filters['scope']);
        $request = Request::create(route($scope->resultsRouteName()), 'GET', $filters);
        $query = Listing::query()
            ->inMarket()
            ->where('pricing_type', 'auction')
            ->whereNull('accepted_bid_id')
            ->where('auction_ends_at', '>', now())
            ->where('auction_ends_at', '<=', now()->addDay())
            ->with(['brand', 'model'])
            ->orderBy('auction_ends_at');
        $this->listingSearch->applyFilters($query, $request);

        return $query->limit(8)->get();
    }
}

<?php

namespace App\Services;

use App\Enums\SearchScope;
use App\Mail\SavedSearchAlertMail;
use App\Models\Listing;
use App\Models\SavedSearch;
use App\Models\Tender;
use App\Support\EmailCar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

class SavedSearchAlertService
{
    /** The email names this many new cars. The rest are behind the link to the search. */
    public const CARS_IN_MAIL = EmailCar::IN_LIST;

    /**
     * An ad gets its publish time a little before it is saved for others to see.
     * The newest minutes wait for the next check, so no car falls between two checks.
     */
    private const SETTLE_MINUTES = 5;

    public function __construct(
        private ListingSearchService $listingSearch,
        private AuctionLotSearchService $importSearch,
        private TenderSearchService $tenderSearch,
    ) {}

    public function matchCount(SavedSearch $savedSearch): int
    {
        return $this->matching($savedSearch)->count();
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

                    // One search that fails keeps its place and is tried again at the next check.
                    try {
                        $sent += $this->notify($search) ? 1 : 0;
                    } catch (\Throwable $exception) {
                        report($exception);
                    }
                }
            });

        return $sent;
    }

    private function notify(SavedSearch $search): bool
    {
        $since = $search->alerts_checked_at ?? $search->created_at;
        $until = now()->subMinutes(self::SETTLE_MINUTES)->startOfSecond();

        $newCount = 0;
        $newCars = collect();

        if ($until->gt($since)) {
            $new = $this->publishedBetween($search, $since, $until);
            $newCount = (clone $new)->count();
            $newCars = $newCount > 0
                ? $new->with(['brand', 'model.parent'])->limit(self::CARS_IN_MAIL)->get()
                : $newCars;
        }

        $count = $this->matchCount($search);
        $ending = $this->endingAuctions($search);
        $noteAuctions = $ending->isNotEmpty()
            && ($search->auction_noted_on === null || ! $search->auction_noted_on->isToday());
        $send = $newCount > 0 || $noteAuctions;

        if ($send) {
            Mail::to($search->user)->send(new SavedSearchAlertMail(
                $search,
                $newCount,
                $count,
                $noteAuctions ? $ending : collect(),
                $newCars,
            ));
        }

        $search->update([
            'last_match_count' => $count,
            'alerts_checked_at' => $until->gt($since) ? $until : $since,
            ...($send ? ['last_notified_at' => now()] : []),
            ...($noteAuctions ? ['auction_noted_on' => now()->toDateString()] : []),
        ]);

        return $send;
    }

    /** @return Collection<int, Listing|Tender> */
    public function endingAuctions(SavedSearch $savedSearch): Collection
    {
        $query = $this->matching($savedSearch);

        [$endsAt, $query] = match ($this->scope($savedSearch)) {
            SearchScope::Imports, SearchScope::Parts => [null, $query],
            SearchScope::Auctions => ['ends_at', $query],
            SearchScope::Listings => [
                'auction_ends_at',
                $query->where('pricing_type', 'auction')->whereNull('accepted_bid_id'),
            ],
        };

        if ($endsAt === null) {
            return collect();
        }

        return $query
            ->where($endsAt, '>', now())
            ->where($endsAt, '<=', now()->addDay())
            ->with(['brand', 'model.parent'])
            ->orderBy($endsAt)
            ->limit(8)
            ->get();
    }

    /**
     * Cars that went online for the first time in this period. A bump, a renewal
     * or a new price doesn't make an old car new.
     */
    private function publishedBetween(SavedSearch $savedSearch, Carbon $since, Carbon $until): Builder
    {
        $column = in_array($this->scope($savedSearch), [SearchScope::Listings, SearchScope::Parts], true) ? 'first_published_at' : 'created_at';

        return $this->matching($savedSearch)
            ->where($column, '>=', $since)
            ->where($column, '<', $until)
            ->orderByDesc($column)
            ->orderByDesc('id');
    }

    /** The same cars as on the results page of this search. */
    private function matching(SavedSearch $savedSearch): Builder
    {
        $scope = $this->scope($savedSearch);
        $filters = $savedSearch->filters ?? [];
        unset($filters['scope']);

        $request = Request::create(route($scope->resultsRouteName()), 'GET', $filters);

        return match ($scope) {
            SearchScope::Listings => $this->listingSearch->matching($request),
            SearchScope::Parts => $this->listingSearch->matching($request, SearchScope::Parts),
            SearchScope::Imports => $this->importSearch->matching($request),
            SearchScope::Auctions => $this->tenderSearch->matching($request),
        };
    }

    private function scope(SavedSearch $savedSearch): SearchScope
    {
        return SearchScope::fromRequest($savedSearch->filters['scope'] ?? null);
    }
}

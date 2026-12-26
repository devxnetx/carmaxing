<?php

namespace App\Http\Controllers\AppApi;

use App\Enums\ListingStatus;
use App\Enums\SearchScope;
use App\Http\Controllers\Controller;
use App\Mail\ListingInquiryMail;
use App\Models\Listing;
use App\Models\ListingBid;
use App\Models\ListingInquiry;
use App\Models\ListingReport;
use App\Services\ListingBidService;
use App\Services\ListingSearchService;
use App\Services\NewestListingsService;
use App\Services\ProductEvents;
use App\Services\SearchHistoryService;
use App\Services\WiderSearch;
use App\Support\ActingProfile;
use App\Support\AppApi\ListingPayload;
use App\Support\PhoneReveal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class ListingController extends Controller
{
    public function __construct(
        private ListingSearchService $search,
        private ListingBidService $bids,
        private NewestListingsService $newest,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if ($request->boolean('home')) {
            $promoted = $this->newest->homePromoted();
            $listings = $promoted->concat($this->newest->homeNewest($promoted));
            $ids = $listings->pluck('id')->all();
            $favorited = array_fill_keys($this->favoritedIds($ids), true);

            return response()->json([
                'data' => $listings
                    ->map(fn (Listing $listing) => ListingPayload::card($listing, isset($favorited[$listing->id])))
                    ->values(),
                // The paid ads come first. App versions that don't read this number show one list.
                'meta' => ['promoted_count' => $promoted->count()],
            ]);
        }

        $perPage = min(max($request->integer('per_page', 20), 1), 50);
        // Only versions that know the cars for parts ask for them.
        $scope = $request->boolean('for_parts') ? SearchScope::Parts : SearchScope::Listings;
        $page = $this->search->search($request, $perPage, $scope);
        $pinned = $scope === SearchScope::Parts ? collect() : $this->search->pinnedPromotions($request);

        if ($request->integer('page', 1) <= 1) {
            $viewer = auth('sanctum')->user();
            app(ProductEvents::class)->record(ProductEvents::SEARCH, null, $viewer?->id, 'app');

            if ($viewer) {
                app(SearchHistoryService::class)->record($viewer, $request, $scope);
            }
        }
        $pinned->each(fn (Listing $listing) => $listing->setAttribute('promotion_list_key', 'pin-'.$listing->id));
        $ids = $page->getCollection()->pluck('id')
            ->merge($pinned->pluck('id'))
            ->unique()
            ->all();
        $favorited = array_fill_keys($this->favoritedIds($ids), true);
        $payload = ListingPayload::page($page, array_keys($favorited));

        if ($pinned->isNotEmpty()) {
            $payload['data'] = [
                ...$pinned->map(fn (Listing $listing) => ListingPayload::card($listing, isset($favorited[$listing->id])))->all(),
                ...$payload['data'],
            ];
        }

        if ($scope === SearchScope::Parts) {
            $part = ListingSearchService::wantedPart($request);
            $payload['data'] = $page->getCollection()->values()
                ->map(fn (Listing $listing, int $index) => [...$payload['data'][$index], 'part' => $part ? ListingPayload::part($listing->parts->firstWhere('part', $part)) : null])
                ->all();
            $payload['meta']['modifications'] = $this->search->partModifications($request);
        } elseif ($page->total() === 0) {
            $payload['wider'] = array_map(
                fn (array $search) => ['key' => $search['key'], 'label' => $search['label'], 'count' => $search['count']],
                app(WiderSearch::class)->suggestions($request),
            );
        }

        return response()->json($payload);
    }

    public function show(string $id): JsonResponse
    {
        $listing = $this->publishedListing($id, [
            'brand',
            'model.parent',
            'region',
            'images',
            'user' => fn ($query) => $query->withCount([
                'listings as listings_count' => fn ($listings) => $listings->inMarket(),
            ]),
            'features.category',
            'parts',
            'priceChanges',
            'company' => fn ($query) => $query->withCount([
                'listings as listings_count' => fn ($listings) => $listings->inMarket(),
            ]),
        ]);

        $viewer = auth('sanctum')->user();
        if (! ActingProfile::managesListing($viewer, $listing)) {
            $listing->countUp('views_count');
            app(ProductEvents::class)->record(ProductEvents::LISTING_VIEW, $listing->id, $viewer?->id, 'app');
        }

        $favorited = $this->favoritedIds([$listing->id]) !== [];
        $data = ListingPayload::detail(
            $listing,
            $favorited,
            $this->relatedCards($listing, 'similar'),
            $listing->company_id ? $this->relatedCards($listing, 'dealer') : [],
        );
        $data['owned'] = ActingProfile::managesListing($viewer, $listing);
        $data = array_merge($data, ListingPayload::auctionState($listing, $viewer));
        if ($listing->isAuction()) {
            $data['price'] = $listing->currentPriceAmount();
            $data['leasing'] = null;
        }

        return response()->json([
            'data' => $data,
        ]);
    }

    public function auction(string $id): JsonResponse
    {
        abort_unless(ctype_digit($id), 404);

        $listing = Listing::query()->findOrFail((int) $id);
        abort_unless($listing->isAuction(), 404);

        $viewer = auth('sanctum')->user();
        $isOwner = ActingProfile::managesListing($viewer, $listing);
        abort_if($listing->sellerSuspended() && ! $viewer?->isAdmin(), 404);
        abort_unless(
            $listing->status === ListingStatus::Published || $listing->status->isInactive() || $isOwner,
            404,
        );

        return response()->json([
            'data' => ListingPayload::auctionPoll($listing, $viewer),
        ]);
    }

    public function bid(Request $request, string $id): JsonResponse
    {
        $listing = $this->publishedListing($id, []);
        $max = (int) config('auctions.max_bid', 4294967295);
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:'.$max],
            'confirm_high_bid' => ['sometimes', 'boolean'],
        ], [
            'amount.max' => __('messages.bid_too_high', ['amount' => number_format($max)]),
        ]);
        $bid = $this->bids->place($listing, $request->user(), (int) $data['amount'], $request->boolean('confirm_high_bid'));
        $listing->refresh();

        return response()->json([
            'message' => __('messages.bid_placed'),
            'bid_id' => $bid->id,
            'current_price' => $listing->currentPriceAmount(),
            'minimum_bid' => $listing->nextBidMinimum(),
            'ends_at' => $listing->auction_ends_at?->toIso8601String(),
        ]);
    }

    public function acceptBid(Request $request, string $id, string $bid): JsonResponse
    {
        abort_unless(ctype_digit($id) && ctype_digit($bid), 404);
        $listing = Listing::query()->findOrFail((int) $id);
        $model = ListingBid::query()->where('listing_id', $listing->id)->findOrFail((int) $bid);
        abort_unless(ActingProfile::managesListing($request->user(), $listing), 403);
        $this->bids->accept($listing, $model, ActingProfile::principal($request->user()));

        return response()->json([
            'message' => __('messages.bid_accepted'),
            'accepted_bid_id' => $model->id,
        ]);
    }

    public function phoneClick(string $id): JsonResponse
    {
        $listing = $this->publishedListing($id, ['company', 'user']);

        if (! $listing->acceptsContact()) {
            return $this->adExpired();
        }

        $answer = PhoneReveal::response($listing->contactPhone());
        $listing->countUp('phone_clicks_count');
        app(ProductEvents::class)->record(ProductEvents::PHONE, $listing->id, auth('sanctum')->id(), 'app');

        return $answer;
    }

    public function report(Request $request, string $id): JsonResponse
    {
        $listing = $this->publishedListing($id, []);
        $data = $request->validate([
            'reason' => ['required', 'in:scam,wrong_info,duplicate,other'],
            'details' => ['nullable', 'string', 'max:2000'],
        ]);

        $saved = ListingReport::fileOnce(
            $listing,
            auth('sanctum')->user()?->id,
            $request->ip(),
            $data['reason'],
            $data['details'] ?? null,
        );

        if (! $saved) {
            return response()->json(['message' => __('messages.report_already_sent')], 422);
        }

        return response()->json(['message' => __('messages.report_submitted')]);
    }

    public function contact(Request $request, string $id): JsonResponse
    {
        $listing = $this->publishedListing($id, ['company', 'user']);
        abort_if(ActingProfile::belongsToSeller($request->user(), $listing), 403);

        if (! $listing->acceptsContact()) {
            return $this->adExpired();
        }

        $data = $request->validate([
            'message' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        $sellerEmail = $listing->sellerEmail();
        if (! $sellerEmail) {
            return response()->json([
                'message' => __('messages.inquiry_no_seller_email'),
            ], 422);
        }

        Mail::to($sellerEmail)->locale($listing->user?->preferredLocale() ?? 'bg')->send(new ListingInquiryMail(
            $listing,
            $request->user(),
            $data['message'],
        ));

        ListingInquiry::query()->create([
            'listing_id' => $listing->id,
            'user_id' => $request->user()->id,
            'message' => $data['message'],
            'created_at' => now(),
        ]);
        $listing->countUp('inquiries_count');
        app(ProductEvents::class)->record(ProductEvents::MESSAGE, $listing->id, $request->user()->id, 'app');

        return response()->json(['message' => __('messages.inquiry_sent')]);
    }

    /** @param  list<int>  $ids */
    private function favoritedIds(array $ids): array
    {
        $user = auth('sanctum')->user();

        if (! $user || $ids === []) {
            return [];
        }

        return $user->favorites()
            ->whereIn('listing_id', $ids)
            ->pluck('listing_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function relatedCards(Listing $listing, string $kind): array
    {
        $query = Listing::query()
            ->inMarketLike($listing)
            ->where('id', '!=', $listing->id)
            ->with(['brand', 'model', 'images', 'region'])
            ->latest('published_at')
            ->limit(4);

        if ($kind === 'dealer') {
            $query->where('company_id', $listing->company_id);
        } else {
            $query->where('brand_id', $listing->brand_id);
        }

        $items = $query->get();
        ListingPayload::loadCardRelations($items);
        $favorited = array_fill_keys($this->favoritedIds($items->pluck('id')->all()), true);

        return $items
            ->map(fn (Listing $item) => ListingPayload::card($item, isset($favorited[$item->id])))
            ->values()
            ->all();
    }

    /** @param  array<int|string, mixed>  $with */
    private function adExpired(): JsonResponse
    {
        return response()->json([
            'message' => __('messages.ad_expired_notice'),
            'code' => 'ad_expired',
        ], 422);
    }

    private function publishedListing(string $id, array $with): Listing
    {
        abort_unless(ctype_digit($id), 404);

        $listing = Listing::query()
            ->published()
            ->knownToApp()
            ->with($with)
            ->findOrFail($id);

        abort_if($listing->sellerSuspended(), 404);

        return $listing;
    }
}

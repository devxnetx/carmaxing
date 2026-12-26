<?php

namespace App\Http\Controllers;

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\ListingImage;
use App\Services\AdFormHelp;
use App\Services\ListingPersistenceService;
use App\Services\ListingShowService;
use App\Services\PartsForSale;
use App\Services\ProductEvents;
use App\Services\RecentlyViewedService;
use App\Services\VehicleModifications;
use App\Services\VinDecoder;
use App\Services\VinDuplicate;
use App\Support\ActingProfile;
use App\Support\AppApi\ListingPayload;
use App\Support\CatalogCache;
use App\Support\LocationCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ListingController extends Controller
{
    public function __construct(
        private RecentlyViewedService $recentlyViewed,
        private ListingShowService $listingShow,
        private ListingPersistenceService $listingPersistence,
    ) {}

    public function redirectLegacy(Listing $listing): RedirectResponse
    {
        return redirect()->route('listings.show', $listing, 301);
    }

    public function show(Request $request, Listing $listing): View|RedirectResponse
    {
        $original = (string) $request->route()->originalParameter('listing');

        if ($original !== $listing->getRouteKey()) {
            return redirect()->route('listings.show', $listing, 301);
        }

        $isOwner = ActingProfile::managesListing(auth()->user(), $listing);
        $isPubliclyViewable = $listing->status === ListingStatus::Published
            || $listing->status->isInactive();

        abort_unless($isPubliclyViewable || $isOwner, 404);
        abort_if($listing->sellerSuspended() && ! auth()->user()?->isAdmin(), 404);

        if ($listing->status === ListingStatus::Published && ! $isOwner && ! $listing->sellerSuspended()) {
            $listing->countUp('views_count');
            $this->recentlyViewed->record($listing, $request);
            app(ProductEvents::class)->record(ProductEvents::LISTING_VIEW, $listing->id, $request->user()?->id, app(ProductEvents::class)->source($request));
        }

        $showData = $this->listingShow->cachedShowData($listing);
        $auctionBids = new Collection;
        if ($isOwner && $showData['listing']->isAuction()) {
            $auctionBids = $showData['listing']->bids()->with('user')->orderByDesc('amount')->orderByDesc('id')->get();
        }

        $isFavorited = auth()->check() && auth()->user()->hasFavorited($listing->id);
        $favoritedIds = auth()->check()
            ? auth()->user()->favorites()->pluck('listing_id')->all()
            : [];

        return view('listings.show', [
            ...$showData,
            'isFavorited' => $isFavorited,
            'favoritedIds' => $favoritedIds,
            'auctionBids' => $auctionBids,
        ]);
    }

    public function auctionState(Listing $listing): JsonResponse
    {
        $viewer = auth()->user();
        $isOwner = ActingProfile::managesListing($viewer, $listing);

        abort_unless($listing->isAuction(), 404);
        abort_if($listing->sellerSuspended() && ! $viewer?->isAdmin(), 404);
        abort_unless(
            $listing->status === ListingStatus::Published || $listing->status->isInactive() || $isOwner,
            404,
        );

        return response()->json(ListingPayload::auctionPoll($listing, $viewer));
    }

    public function create(AdFormHelp $help): View
    {
        $this->authorizeListing();

        $lastLocation = $help->lastLocation(auth()->user());

        return view('listings.form', [
            'listing' => new Listing($lastLocation ?? []),
            'cityFromLastAd' => filled($lastLocation['city'] ?? null),
            'brands' => CatalogCache::brands(),
            'regions' => CatalogCache::regions(),
            'countries' => LocationCatalog::countriesForLocale(),
            'featureCategories' => CatalogCache::featureCategories(),
            'vinMatch' => null,
        ]);
    }

    public function edit(Listing $listing): View
    {
        abort_unless(ActingProfile::managesListing(auth()->user(), $listing), 403);

        $listing->load(['features', 'images']);

        return view('listings.form', [
            'listing' => $listing,
            'brands' => CatalogCache::brands(),
            'regions' => CatalogCache::regions(),
            'countries' => LocationCatalog::countriesForLocale(),
            'featureCategories' => CatalogCache::featureCategories(),
            'vinMatch' => $this->publishedVinMatch($listing),
        ]);
    }

    /** What similar cars cost, for the price step of the form. */
    public function similarPrice(Request $request, AdFormHelp $help): JsonResponse
    {
        return response()->json(['data' => $help->similarPrice($request)]);
    }

    /** Reads the car from its VIN. The VIN is not in the address, so it stays out of logs. */
    public function vin(Request $request, VinDecoder $decoder): JsonResponse
    {
        return response()->json(['data' => $decoder->decode((string) $request->string('vin'))]);
    }

    public function modifications(Request $request, VehicleModifications $modifications): JsonResponse
    {
        return response()->json(['data' => $modifications->forForm($request)]);
    }

    public function store(Request $request)
    {
        $this->authorizeListing();

        if ($back = $this->vinBack($request, null, true)) {
            return $back;
        }

        $listing = $this->listingPersistence->persist(new Listing, $request, $request->user());
        $listing->publish();

        return redirect()->route('listings.show', $listing)
            ->with('success', __('messages.listing_published'))
            ->with('ad_draft_done', AdFormHelp::draftKey($request->user()));
    }

    public function update(Request $request, Listing $listing)
    {
        abort_unless(ActingProfile::managesListing(auth()->user(), $listing), 403);

        if ($back = $this->vinBack($request, $listing->id, $listing->status === ListingStatus::Published)) {
            return $back;
        }

        $this->listingPersistence->persist($listing, $request, $request->user());

        return redirect()->route('listings.show', $listing)->with('success', __('messages.listing_updated'));
    }

    public function originalPhoto(Listing $listing, ListingImage $image)
    {
        abort_unless(ActingProfile::managesListing(auth()->user(), $listing) || auth()->user()?->isAdmin(), 403);
        abort_unless((int) $image->listing_id === (int) $listing->id, 404);

        return $this->downloadOriginal($image);
    }

    /** The phone app opens this in a browser without a session. The signed address, made only for people who manage the ad, is the permission. */
    public function signedOriginalPhoto(ListingImage $image)
    {
        return $this->downloadOriginal($image);
    }

    private function downloadOriginal(ListingImage $image)
    {
        $disk = Storage::disk('originals');
        abort_unless($image->path_original && $disk->exists($image->path_original), 404);

        return $disk->download($image->path_original, 'original.webp');
    }

    public function archive(Request $request, Listing $listing)
    {
        abort_unless(ActingProfile::managesListing(auth()->user(), $listing), 403);
        $listing->archive($request->string('cancel_reason')->toString());

        return redirect()->route('dashboard')->with('success', __('messages.listing_archived'));
    }

    public function unarchive(Request $request, Listing $listing)
    {
        abort_unless(ActingProfile::managesListing(auth()->user(), $listing), 403);
        abort_unless($listing->status->isInactive(), 403);

        if ($listing->adExpired()) {
            return redirect()
                ->route('dashboard', ['tab' => 'archived'])
                ->with('error', __('messages.listing_expired'));
        }

        if ($held = app(VinDuplicate::class)->hold($request, $listing)) {
            return $held;
        }

        $listing->publish();

        return redirect()
            ->route('dashboard', ['tab' => 'archived'])
            ->with('success', __('messages.listing_unarchived'));
    }

    public function sold(Request $request, Listing $listing)
    {
        abort_unless(ActingProfile::managesListing(auth()->user(), $listing), 403);
        abort_unless(! $listing->status->isInactive(), 403);

        $listing->markSold($request->string('cancel_reason')->toString());

        return redirect()->route('dashboard')->with('success', __('messages.listing_sold'));
    }

    /** One part of a car for parts is sold, or is for sale again. */
    public function markPart(Request $request, Listing $listing, string $part, PartsForSale $parts): RedirectResponse
    {
        abort_unless(ActingProfile::managesListing($request->user(), $listing), 403);
        $parts->markSold($listing, $part, $request->boolean('sold'));

        return redirect()->to(route('listings.show', $listing).'#parts');
    }

    private function authorizeListing(): void
    {
        abort_unless(auth()->check(), 403);
    }

    private function vinBack(Request $request, ?int $exceptId, bool $publishing): ?RedirectResponse
    {
        $other = app(VinDuplicate::class)->unconfirmed($request, $exceptId, $publishing);

        if (! $other) {
            return null;
        }

        return back()->withInput()->with('vin_match', app(VinDuplicate::class)->flash($other));
    }

    /** @return array{id: int, url: string, title: string}|null */
    private function publishedVinMatch(Listing $listing): ?array
    {
        if ($listing->status !== ListingStatus::Published) {
            return null;
        }

        $other = app(VinDuplicate::class)->other($listing->vin, $listing->id);

        return $other ? app(VinDuplicate::class)->flash($other) : null;
    }
}

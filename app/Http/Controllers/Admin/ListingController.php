<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ListingStatus;
use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Services\ListingPersistenceService;
use App\Services\VinDuplicate;
use App\Support\CatalogCache;
use App\Support\LocationCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ListingController extends Controller
{
    public function __construct(
        private ListingPersistenceService $listingPersistence,
    ) {}

    public function index(Request $request): View
    {
        $query = Listing::query()
            ->with([
                'brand',
                'model.parent',
                'user',
                'company',
                'images' => fn ($q) => $q->orderByDesc('is_primary')->orderBy('sort_order'),
            ])
            ->latest('updated_at');

        if ($search = $request->string('q')->trim()->toString()) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%")
                    ->orWhere('ad_name', 'like', "%{$search}%")
                    ->orWhere('car_variant', 'like', "%{$search}%");
            });
        }

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        $listings = $query->paginate(20)->withQueryString();

        return view('admin.listings.index', compact('listings'));
    }

    public function edit(Listing $listing): View
    {
        $listing->load(['features', 'images', 'user', 'company', 'bids.user']);

        $other = $listing->status === ListingStatus::Published
            ? app(VinDuplicate::class)->other($listing->vin, $listing->id)
            : null;

        return view('admin.listings.edit', [
            'listing' => $listing,
            'brands' => CatalogCache::brands(),
            'regions' => CatalogCache::regions(),
            'countries' => LocationCatalog::countriesForLocale(),
            'featureCategories' => CatalogCache::featureCategories(),
            'vinMatch' => $other ? app(VinDuplicate::class)->flash($other) : null,
        ]);
    }

    public function update(Request $request, Listing $listing): RedirectResponse
    {
        $other = app(VinDuplicate::class)->unconfirmed(
            $request,
            $listing->id,
            $listing->status === ListingStatus::Published,
        );

        if ($other) {
            return back()->withInput()->with('vin_match', app(VinDuplicate::class)->flash($other));
        }

        $this->listingPersistence->persist($listing, $request);

        return redirect()
            ->route('admin.listings.edit', $listing)
            ->with('success', __('admin.listing_updated'));
    }

    public function archive(Request $request, Listing $listing): RedirectResponse
    {
        $listing->archive($request->string('cancel_reason')->toString());

        return back()->with('success', __('admin.listing_archived'));
    }

    public function publish(Request $request, Listing $listing): RedirectResponse
    {
        if ($held = app(VinDuplicate::class)->hold($request, $listing)) {
            return $held;
        }

        $listing->publish();

        return back()->with('success', __('admin.listing_published'));
    }

    public function updateStatus(Request $request, Listing $listing): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:'.implode(',', array_column(ListingStatus::cases(), 'value'))],
            'cancel_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $status = ListingStatus::from($data['status']);

        if ($status === ListingStatus::Published) {
            if ($held = app(VinDuplicate::class)->hold($request, $listing)) {
                return $held;
            }

            $listing->publish();

            return back()->with('success', __('admin.listing_status_updated'));
        }

        if ($status === ListingStatus::Sold) {
            $listing->markSold($data['cancel_reason'] ?? null);

            return back()->with('success', __('admin.listing_status_updated'));
        }

        if ($status === ListingStatus::Archived) {
            $listing->archive($data['cancel_reason'] ?? null);

            return back()->with('success', __('admin.listing_status_updated'));
        }

        $listing->update(['status' => $status]);

        return back()->with('success', __('admin.listing_status_updated'));
    }
}

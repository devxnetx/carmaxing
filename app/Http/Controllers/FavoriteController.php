<?php

namespace App\Http\Controllers;

use App\Models\FavoriteListing;
use App\Models\Listing;
use App\Services\ListingSearchService;
use App\Support\ActingProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FavoriteController extends Controller
{
    public function __construct(
        private ListingSearchService $searchService,
    ) {}

    public function index(Request $request): View
    {
        $listings = Listing::query()
            ->published()
            ->fromActiveSeller()
            ->whereIn('id', $request->user()->favorites()->pluck('listing_id'))
            ->with($this->searchService->gridEagerLoads())
            ->withCount('images')
            ->latest('published_at')
            ->paginate(12);

        return view('favorites.index', compact('listings'));
    }

    public function toggle(Request $request, Listing $listing): JsonResponse|RedirectResponse
    {
        if (! $request->user()) {
            return redirect()->guest(route('login'));
        }

        if (ActingProfile::belongsToSeller($request->user(), $listing)) {
            $message = __('messages.own_listing_action');

            return $request->expectsJson()
                ? response()->json(['message' => $message], 422)
                : back()->withErrors(['favorite' => $message]);
        }

        $existing = FavoriteListing::query()
            ->where('user_id', $request->user()->id)
            ->where('listing_id', $listing->id)
            ->first();

        if ($existing) {
            $existing->delete();
            $favorited = false;
        } else {
            FavoriteListing::query()->create([
                'user_id' => $request->user()->id,
                'listing_id' => $listing->id,
            ]);
            $favorited = true;
        }

        if ($request->expectsJson()) {
            return response()->json(['favorited' => $favorited]);
        }

        return back();
    }
}

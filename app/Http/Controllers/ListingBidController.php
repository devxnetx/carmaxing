<?php

namespace App\Http\Controllers;

use App\Models\Listing;
use App\Models\ListingBid;
use App\Services\ListingBidService;
use App\Support\ActingProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ListingBidController extends Controller
{
    public function __construct(private ListingBidService $bids) {}

    public function store(Request $request, Listing $listing): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1'],
        ]);

        $bid = $this->bids->place($listing, $request->user(), (int) $data['amount']);

        if ($request->expectsJson()) {
            $fresh = $listing->fresh();

            return response()->json([
                'bid_id' => $bid->id,
                'amount' => $bid->amount,
                'current_price' => $fresh->currentPriceAmount(),
                'ends_at' => $fresh->auction_ends_at?->toIso8601String(),
            ]);
        }

        return back()->with('success', __('messages.bid_placed'));
    }

    public function accept(Request $request, Listing $listing, ListingBid $bid): RedirectResponse|JsonResponse
    {
        abort_unless(ActingProfile::managesListing($request->user(), $listing), 403);
        $this->bids->accept($listing, $bid, ActingProfile::principal($request->user()));

        if ($request->expectsJson()) {
            return response()->json(['accepted_bid_id' => $bid->id]);
        }

        return back()->with('success', __('messages.bid_accepted'));
    }
}

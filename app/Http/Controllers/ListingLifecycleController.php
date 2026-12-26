<?php

namespace App\Http\Controllers;

use App\Models\Listing;
use App\Services\AuctionRestart;
use App\Services\ListingLifecycle;
use App\Services\Promotions\PromotionCheckoutException;
use App\Support\ActingProfile;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ListingLifecycleController extends Controller
{
    public function __construct(private ListingLifecycle $lifecycle) {}

    public function quietKeep(Listing $listing): View
    {
        $this->owned($listing);

        return view('listings.quiet-kept', ['listing' => $listing]);
    }

    public function showBump(Listing $listing): View
    {
        $this->owned($listing);

        return view('listings.confirm-action', [
            'title' => __('messages.bump_ad', ['price' => Money::euros($this->lifecycle->bumpPriceCents())]),
            'body' => __('messages.bump_confirm'),
            'button' => __('messages.bump_ad', ['price' => Money::euros($this->lifecycle->bumpPriceCents())]),
            'action' => route('listings.bump', $listing),
        ]);
    }

    public function bump(Request $request, Listing $listing): RedirectResponse
    {
        return $this->run($request, $listing, function () use ($request, $listing) {
            $this->lifecycle->bump(ActingProfile::principal($request->user()), $listing);
        }, 'bump_done');
    }

    public function showRenew(Listing $listing): View
    {
        $this->owned($listing);
        $free = ! $listing->free_renewal_used;

        return view('listings.confirm-action', [
            'title' => $free
                ? __('messages.renew_free')
                : __('messages.renew_paid', ['price' => Money::euros($this->lifecycle->renewalPriceCents())]),
            'body' => $free ? __('messages.renew_free_confirm') : __('messages.renew_paid_confirm'),
            'button' => $free
                ? __('messages.renew_free')
                : __('messages.renew_paid', ['price' => Money::euros($this->lifecycle->renewalPriceCents())]),
            'action' => route('listings.renew', $listing),
        ]);
    }

    public function renew(Request $request, Listing $listing): RedirectResponse
    {
        return $this->run($request, $listing, function () use ($request, $listing) {
            $this->lifecycle->renew(ActingProfile::principal($request->user()), $listing);
        }, 'renew_done');
    }

    public function showRestartAuction(Listing $listing): View
    {
        $this->owned($listing);

        return view('listings.confirm-action', [
            'title' => __('messages.auction_restart'),
            'body' => __('messages.auction_restart_confirm'),
            'button' => __('messages.auction_restart'),
            'action' => route('listings.auction-restart', $listing),
        ]);
    }

    public function restartAuction(Request $request, Listing $listing, AuctionRestart $auction): RedirectResponse
    {
        return $this->run($request, $listing, fn () => $auction->restart($listing), 'auction_restarted');
    }

    public function showSold(Listing $listing): View
    {
        $this->owned($listing);

        return view('listings.confirm-action', [
            'title' => __('messages.mark_sold'),
            'body' => __('messages.mark_sold_confirm'),
            'button' => __('messages.mark_sold'),
            'action' => route('listings.sold', $listing),
        ]);
    }

    private function owned(Listing $listing): void
    {
        abort_unless(ActingProfile::managesListing(auth()->user(), $listing), 403);
    }

    private function run(Request $request, Listing $listing, \Closure $action, string $success): RedirectResponse
    {
        $this->owned($listing);

        try {
            $action();
        } catch (PromotionCheckoutException $exception) {
            $redirect = $exception->translationKey === 'wallet_insufficient'
                ? redirect()->route('wallet.show')
                : back();

            return $redirect->with('error', __('messages.'.$exception->translationKey));
        }

        return redirect()->route('dashboard')->with('success', __('messages.'.$success));
    }
}

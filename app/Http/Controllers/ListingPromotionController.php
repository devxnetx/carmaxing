<?php

namespace App\Http\Controllers;

use App\Models\Listing;
use App\Models\ListingPromotion;
use App\Models\PromotionPlan;
use App\Services\Promotions\PromotionCheckout;
use App\Services\Promotions\PromotionCheckoutException;
use App\Services\Promotions\PromotionCheckoutGateway;
use App\Support\ActingProfile;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ListingPromotionController extends Controller
{
    public function __construct(
        private PromotionCheckout $checkout,
        private PromotionCheckoutGateway $gateway,
    ) {}

    public function store(Request $request, Listing $listing): RedirectResponse
    {
        $plan = PromotionPlan::query()->find($request->validate([
            'plan_id' => ['required', 'integer'],
        ])['plan_id']);

        if (! $plan) {
            return back()->with('error', __('messages.boost_plan_unavailable'));
        }

        if (! ActingProfile::managesListing($request->user(), $listing)) {
            return back()->with('error', __('messages.boost_forbidden'));
        }

        try {
            $this->checkout->start(ActingProfile::principal($request->user()), $listing, $plan);
        } catch (PromotionCheckoutException $exception) {
            $redirect = $exception->translationKey === 'wallet_insufficient'
                ? redirect()->route('wallet.show')
                : back();

            return $redirect->with('error', __('messages.'.$exception->translationKey));
        } catch (\Throwable) {
            return back()->with('error', __('messages.boost_failed'));
        }

        return redirect()->route('dashboard')->with('toast', __('messages.boost_started'));
    }

    public function success(Request $request): RedirectResponse|View
    {
        $sessionId = $request->string('session_id')->toString();

        if ($sessionId === '') {
            return $this->finish($request, 'failed', 'boost_unpaid');
        }

        try {
            $remote = $this->gateway->retrieve($sessionId);
        } catch (\Throwable) {
            return $this->finish($request, 'failed', 'boost_failed');
        }

        if (($remote['payment_status'] ?? '') !== 'paid') {
            return $this->finish($request, 'failed', 'boost_unpaid');
        }

        $this->checkout->activatePaidSession($sessionId, $remote['payment_intent'] ?? null);

        return $this->finish($request, 'paid', 'boost_started');
    }

    public function cancel(Request $request): RedirectResponse|View
    {
        $sessionId = $request->string('session_id')->toString();

        if ($sessionId !== '') {
            $this->checkout->cancelSession($sessionId);
        }

        return $this->finish($request, 'cancel', 'boost_canceled');
    }

    private function finish(Request $request, string $result, string $messageKey): RedirectResponse|View
    {
        $target = $this->checkout->appReturnUrl($request->query('app_return'));

        if ($target !== null) {
            $separator = str_contains($target, '?') ? '&' : '?';

            return redirect()->away($target.$separator.http_build_query(['result' => $result]));
        }

        if ($result === 'paid') {
            return redirect()->route('dashboard')->with('toast', __('messages.boost_started'));
        }

        return view('promotions.result', [
            'message' => __('messages.'.$messageKey),
            'listing' => $this->promotionListing($request->string('session_id')->toString()),
        ]);
    }

    private function promotionListing(string $sessionId): ?Listing
    {
        if ($sessionId === '') {
            return null;
        }

        return ListingPromotion::query()
            ->with('listing')
            ->where('stripe_checkout_session_id', $sessionId)
            ->first()
            ?->listing;
    }
}

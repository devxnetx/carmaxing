<?php

namespace App\Http\Controllers;

use App\Models\Listing;
use App\Models\PromotionPlan;
use App\Services\Promotions\PromotionCheckout;
use App\Services\Promotions\PromotionCheckoutException;
use App\Services\Promotions\PromotionCheckoutGateway;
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

        try {
            $url = $this->checkout->start($request->user(), $listing, $plan);
        } catch (PromotionCheckoutException $exception) {
            return back()->with('error', __('messages.'.$exception->translationKey));
        } catch (\Throwable) {
            return back()->with('error', __('messages.boost_failed'));
        }

        return redirect()->away($url);
    }

    public function success(Request $request): RedirectResponse
    {
        $sessionId = $request->string('session_id')->toString();

        if ($sessionId === '') {
            return redirect()->route('dashboard')->with('error', __('messages.boost_unpaid'));
        }

        try {
            $remote = $this->gateway->retrieve($sessionId);
        } catch (\Throwable) {
            return redirect()->route('dashboard')->with('error', __('messages.boost_failed'));
        }

        if (($remote['payment_status'] ?? '') !== 'paid') {
            return redirect()->route('dashboard')->with('error', __('messages.boost_unpaid'));
        }

        $this->checkout->activatePaidSession($sessionId, $remote['payment_intent'] ?? null);

        return redirect()->route('dashboard')->with('success', __('messages.boost_started'));
    }

    public function cancel(Request $request): RedirectResponse
    {
        $sessionId = $request->string('session_id')->toString();

        if ($sessionId !== '') {
            $this->checkout->cancelSession($sessionId);
        }

        return redirect()->route('dashboard')->with('error', __('messages.boost_canceled'));
    }
}

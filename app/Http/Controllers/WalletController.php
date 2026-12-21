<?php

namespace App\Http\Controllers;

use App\Models\BillingProfile;
use App\Models\CompanySetting;
use App\Models\WalletTopup;
use App\Services\Promotions\PromotionCheckout;
use App\Services\Promotions\PromotionCheckoutException;
use App\Services\Wallet\WalletTopupService;
use App\Support\Money;
use App\Support\WalletAmounts;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class WalletController extends Controller
{
    public function __construct(
        private WalletTopupService $topups,
        private PromotionCheckout $returns,
    ) {}

    public function show(Request $request): View
    {
        $amount = WalletAmounts::parse($request->query('amount'));
        $settings = CompanySetting::current();
        $quote = $amount ? $this->topups->quote($amount) : null;
        $profile = BillingProfile::query()->where('user_id', $request->user()->id)->first();

        return view('wallet.show', [
            'presets' => WalletAmounts::PRESETS,
            'amount' => $amount,
            'amountInput' => $request->query('amount'),
            'quote' => $quote,
            'quoteLabel' => $quote ? Money::quote($quote['net'], $quote['vat'], $quote['gross'], $quote['rate']) : null,
            'vatEnabled' => (bool) $settings->vat_enabled,
            'profile' => $profile,
            'minimum' => Money::euros(WalletAmounts::MIN_CENTS),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $cents = WalletAmounts::parse($request->input('amount'));

        if ($cents === null) {
            return redirect()->route('wallet.show')->with('error', __('messages.wallet_amount'));
        }

        try {
            $url = $this->topups->start($request->user(), $cents, $request->all(), null);
        } catch (PromotionCheckoutException $exception) {
            return redirect()
                ->route('wallet.show', ['amount' => $request->input('amount')])
                ->with('error', __('messages.'.$exception->translationKey))
                ->withInput();
        } catch (\Throwable) {
            return redirect()->route('wallet.show', ['amount' => $request->input('amount')])
                ->with('error', __('messages.boost_failed'));
        }

        return redirect()->away($url);
    }

    public function success(Request $request): RedirectResponse|View
    {
        $sessionId = $request->string('session_id')->toString();

        try {
            $topup = $sessionId !== '' ? $this->topups->confirm($sessionId) : null;
        } catch (\Throwable) {
            return $this->finish($request, 'failed', 'boost_failed');
        }

        if (! $topup || $topup->status !== WalletTopup::PAID) {
            return $this->finish($request, 'failed', 'boost_unpaid');
        }

        return $this->finish($request, 'paid', 'wallet_topped_up');
    }

    public function cancel(Request $request): RedirectResponse|View
    {
        $this->topups->cancel($request->string('session_id')->toString());

        return $this->finish($request, 'cancel', 'boost_canceled');
    }

    private function finish(Request $request, string $result, string $messageKey): RedirectResponse|View
    {
        $target = $this->returns->appReturnUrl($request->query('app_return'));

        if ($target !== null) {
            $separator = str_contains($target, '?') ? '&' : '?';

            return redirect()->away($target.$separator.http_build_query(['result' => $result]));
        }

        if ($result === 'paid') {
            return redirect()->route('dashboard')->with('toast', __('messages.wallet_topped_up'));
        }

        return view('wallet.result', [
            'message' => __('messages.'.$messageKey),
        ]);
    }
}

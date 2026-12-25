<?php

namespace App\Http\Controllers;

use App\Models\CompanySetting;
use App\Models\User;
use App\Models\WalletTopup;
use App\Services\Accounting\FiscalDocument;
use App\Services\Promotions\PromotionCheckout;
use App\Services\Promotions\PromotionCheckoutException;
use App\Services\Wallet\WalletTopupService;
use App\Support\ActingProfile;
use App\Support\Money;
use App\Support\WalletAmounts;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class WalletController extends Controller
{
    public function __construct(
        private WalletTopupService $topups,
        private PromotionCheckout $returns,
        private FiscalDocument $documents,
    ) {}

    public function show(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if (! ActingProfile::canUseWallet($user)) {
            return redirect()->route('dashboard')->with('error', __('messages.wallet_staff'));
        }

        $settings = CompanySetting::current();
        $presets = WalletAmounts::presets($user);
        $input = old('amount', $request->query('amount'));

        return view('wallet.show', [
            'private' => ! $user->isCompany(),
            'presets' => $presets,
            'amountInput' => is_scalar($input) && $input !== '' ? (string) $input : (string) ($presets[1] / 100),
            'rate' => $settings->rate(),
            'minimumCents' => WalletAmounts::minimum($user),
            'maximumCents' => WalletAmounts::MAX_CENTS,
            'minimum' => Money::euros(WalletAmounts::minimum($user)),
            'card' => $settings->accepts(WalletTopup::CARD),
            'bank' => $settings->accepts(WalletTopup::BANK_TRANSFER),
            'billing' => $this->topups->savedBilling($user),
            'proformas' => WalletTopup::query()
                ->where('user_id', $user->id)
                ->where('payment_method', WalletTopup::BANK_TRANSFER)
                ->where('status', WalletTopup::PENDING)
                ->latest('id')
                ->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! ActingProfile::canUseWallet($user)) {
            return redirect()->route('dashboard')->with('error', __('messages.wallet_staff'));
        }

        $cents = WalletAmounts::parse($request->input('amount'), $user);

        if ($cents === null) {
            return $this->failed($user, 'wallet_amount');
        }

        $billing = $request->only(['name', 'address']);
        $startNow = $request->boolean('start_now');

        try {
            if ($request->input('method') === WalletTopup::BANK_TRANSFER) {
                $topup = $this->topups->startBankTransfer($user, $cents, $billing, $startNow);

                return $topup->status === WalletTopup::PAID
                    ? redirect()->route('dashboard')->with('toast', __('messages.wallet_topped_up'))
                    : redirect()->route('wallet.proforma', $topup);
            }

            $url = $this->topups->start($user, $cents, null, $billing, $startNow);
        } catch (PromotionCheckoutException $exception) {
            if ($exception->translationKey === 'wallet_staff') {
                return redirect()->route('dashboard')->with('error', __('messages.wallet_staff'));
            }

            return $this->failed($user, $exception->translationKey);
        } catch (\Throwable $exception) {
            report($exception);

            return $this->failed($user, 'boost_failed');
        }

        return redirect()->away($url);
    }

    public function proforma(Request $request, WalletTopup $topup): View|RedirectResponse
    {
        $this->owned($request, $topup);

        if ($topup->status === WalletTopup::PAID) {
            return redirect()->route('payments.index')->with('toast', __('messages.wallet_topped_up'));
        }

        return view('wallet.proforma', ['topup' => $topup]);
    }

    public function proformaPdf(Request $request, WalletTopup $topup): Response
    {
        $user = $request->user();
        $allowed = ($user && ($user->id === $topup->user_id || $user->isAdmin())) || $request->hasValidSignature();
        abort_unless($allowed && $topup->proforma_number, 404);

        return response($this->documents->proformaPdf($topup), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$topup->proforma_number.'.pdf"',
        ]);
    }

    public function cancelProforma(Request $request, WalletTopup $topup): RedirectResponse
    {
        $this->owned($request, $topup);
        $this->topups->cancelTopup($topup);

        return redirect()->route('wallet.show')->with('success', __('messages.wallet_proforma_canceled'));
    }

    public function success(Request $request): RedirectResponse|View
    {
        $sessionId = $request->string('session_id')->toString();

        try {
            $topup = $sessionId !== '' ? $this->topups->confirm($sessionId) : null;
        } catch (\Throwable $exception) {
            report($exception);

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

    private function owned(Request $request, WalletTopup $topup): void
    {
        abort_unless($topup->proforma_number && (int) $topup->user_id === (int) $request->user()->id, 404);
    }

    private function failed(User $user, string $key): RedirectResponse
    {
        $route = $key === 'wallet_billing' && $user->isCompany() ? 'company.edit' : 'wallet.show';

        return redirect()->route($route)
            ->withInput()
            ->with('error', __('messages.'.$key, ['amount' => Money::euros(WalletAmounts::minimum($user))]));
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

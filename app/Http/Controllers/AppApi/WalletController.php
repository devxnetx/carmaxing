<?php

namespace App\Http\Controllers\AppApi;

use App\Http\Controllers\Controller;
use App\Models\CompanySetting;
use App\Models\Invoice;
use App\Models\User;
use App\Models\WalletTopup;
use App\Services\Promotions\PromotionCheckoutException;
use App\Services\Wallet\SpendingHistory;
use App\Services\Wallet\WalletRefundDesk;
use App\Services\Wallet\WalletTopupService;
use App\Support\ActingProfile;
use App\Support\AppApi\WalletPayload;
use App\Support\Money;
use App\Support\WalletAmounts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WalletController extends Controller
{
    public function __construct(
        private WalletTopupService $topups,
        private SpendingHistory $spendingHistory,
        private WalletRefundDesk $desk,
    ) {}

    /** Everything the top-up screen needs. Without an amount it answers for the first preset. */
    public function quote(Request $request): JsonResponse
    {
        $user = $request->user();
        $presets = WalletAmounts::presets($user);
        $cents = $request->filled('amount') || $request->filled('amount_cents') ? $this->cents($request) : $presets[0];

        if ($cents === null) {
            return $this->failed($user, 'wallet_amount', 422);
        }

        $settings = CompanySetting::current();
        $quote = $this->topups->quote($cents);

        return response()->json([
            'data' => [
                ...$quote,
                'net_cents' => $quote['net'],
                'vat_cents' => $quote['vat'],
                'gross_cents' => $quote['gross'],
                'minimum_cents' => WalletAmounts::minimum($user),
                'maximum_cents' => WalletAmounts::MAX_CENTS,
                'presets' => $presets,
                'methods' => array_values(array_filter(
                    [WalletTopup::CARD, WalletTopup::BANK_TRANSFER],
                    fn (string $method) => $settings->accepts($method),
                )),
                'billing' => $user->isCompany() ? null : $this->topups->savedBilling($user),
            ],
        ]);
    }

    public function checkout(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! ActingProfile::canUseWallet($user)) {
            return $this->failed($user, 'wallet_staff', 403);
        }

        $cents = $this->cents($request);

        if ($cents === null) {
            return $this->failed($user, 'wallet_amount', 422);
        }

        $billing = $request->only(['name', 'address']);
        $startNow = $request->boolean('start_now');

        try {
            if ($request->input('method') === WalletTopup::BANK_TRANSFER) {
                $topup = $this->topups->startBankTransfer($user, $cents, $billing, $startNow);

                return response()->json([
                    'paid' => $topup->status === WalletTopup::PAID,
                    'proforma' => WalletPayload::proforma($topup),
                ]);
            }

            $url = $this->topups->start($user, $cents, $request->input('return_url'), $billing, $startNow);
        } catch (PromotionCheckoutException $exception) {
            return $this->failed($user, $exception->translationKey, match ($exception->translationKey) {
                'boost_not_configured', 'wallet_seller_incomplete' => 503,
                'wallet_staff' => 403,
                default => 422,
            });
        } catch (\Throwable $exception) {
            report($exception);

            return $this->failed($user, 'boost_failed', 502);
        }

        return response()->json(['url' => $url]);
    }

    public function cancelProforma(Request $request, WalletTopup $topup): JsonResponse
    {
        abort_unless($topup->proforma_number && (int) $topup->user_id === (int) $request->user()->id, 404);
        $this->topups->cancelTopup($topup);

        return response()->json(['message' => __('messages.wallet_proforma_canceled')]);
    }

    public function withdraw(Request $request, Invoice $invoice): JsonResponse
    {
        abort_unless((int) $invoice->user_id === (int) $request->user()->id, 404);

        try {
            $this->desk->withdraw($invoice);
        } catch (PromotionCheckoutException $exception) {
            return $this->failed($request->user(), $exception->translationKey, 422);
        }

        return response()->json(['message' => __('messages.withdraw_done', ['email' => $invoice->customer_email])]);
    }

    public function spending(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->spendingHistory->forUser($request->user())->map(fn (array $row) => [
                'id' => $row['id'],
                'reason' => $row['reason'],
                'description' => $row['description'],
                'listing_title' => $row['listing_title'],
                'amount_label' => $row['amount_label'],
                'balance_label' => $row['balance_label'],
                'spent_at' => $row['spent_at']?->toIso8601String(),
                'detail' => $row['detail'],
            ])->values()->all(),
        ]);
    }

    private function failed(User $user, string $key, int $status): JsonResponse
    {
        return response()->json([
            'message' => __('messages.'.$key, ['amount' => Money::euros(WalletAmounts::minimum($user))]),
            'code' => $key,
        ], $status);
    }

    private function cents(Request $request): ?int
    {
        if ($request->filled('amount')) {
            return WalletAmounts::parse($request->input('amount'), $request->user());
        }

        if ($request->filled('amount_cents')) {
            return WalletAmounts::fromCents((int) $request->input('amount_cents'), $request->user());
        }

        return null;
    }
}

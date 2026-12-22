<?php

namespace App\Http\Controllers\AppApi;

use App\Http\Controllers\Controller;
use App\Services\Promotions\PromotionCheckoutException;
use App\Services\Wallet\SpendingHistory;
use App\Services\Wallet\WalletTopupService;
use App\Support\ActingProfile;
use App\Support\WalletAmounts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WalletController extends Controller
{
    public function __construct(
        private WalletTopupService $topups,
        private SpendingHistory $spendingHistory,
    ) {}

    public function quote(Request $request): JsonResponse
    {
        $cents = $this->cents($request);

        if ($cents === null) {
            return response()->json([
                'message' => __('messages.wallet_amount'),
                'code' => 'wallet_amount',
            ], 422);
        }

        $quote = $this->topups->quote($cents);

        return response()->json([
            'data' => [
                ...$quote,
                'minimum_cents' => WalletAmounts::MIN_CENTS,
                'presets' => WalletAmounts::PRESETS,
            ],
        ]);
    }

    public function checkout(Request $request): JsonResponse
    {
        if (! ActingProfile::canTopUp($request->user())) {
            return response()->json([
                'message' => __('messages.wallet_company_only'),
                'code' => 'wallet_company_only',
            ], 403);
        }

        $cents = $this->cents($request);

        if ($cents === null) {
            return response()->json([
                'message' => __('messages.wallet_amount'),
                'code' => 'wallet_amount',
            ], 422);
        }

        try {
            $url = $this->topups->start($request->user(), $cents, $request->input('return_url'));
        } catch (PromotionCheckoutException $exception) {
            $status = match ($exception->translationKey) {
                'boost_not_configured' => 503,
                'wallet_company_only' => 403,
                default => 422,
            };

            return response()->json([
                'message' => __('messages.'.$exception->translationKey),
                'code' => $exception->translationKey,
            ], $status);
        } catch (\Throwable) {
            return response()->json([
                'message' => __('messages.boost_failed'),
                'code' => 'boost_failed',
            ], 502);
        }

        return response()->json(['url' => $url]);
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

    private function cents(Request $request): ?int
    {
        if ($request->filled('amount')) {
            return WalletAmounts::parse($request->input('amount'));
        }

        if ($request->filled('amount_cents')) {
            return WalletAmounts::parse((int) $request->input('amount_cents'));
        }

        return null;
    }
}

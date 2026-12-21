<?php

namespace App\Http\Controllers\AppApi;

use App\Http\Controllers\Controller;
use App\Models\WalletTransaction;
use App\Services\Promotions\PromotionCheckoutException;
use App\Services\Wallet\WalletTopupService;
use App\Support\Money;
use App\Support\WalletAmounts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WalletController extends Controller
{
    public function __construct(private WalletTopupService $topups) {}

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
        $cents = $this->cents($request);

        if ($cents === null) {
            return response()->json([
                'message' => __('messages.wallet_amount'),
                'code' => 'wallet_amount',
            ], 422);
        }

        try {
            $url = $this->topups->start($request->user(), $cents, $request->all(), $request->input('return_url'));
        } catch (PromotionCheckoutException $exception) {
            $status = $exception->translationKey === 'boost_not_configured' ? 503 : 422;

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
        $rows = WalletTransaction::query()
            ->where('user_id', $request->user()->id)
            ->where('direction', WalletTransaction::DEBIT)
            ->whereIn('reason', [
                WalletTransaction::BOOST,
                WalletTransaction::BANNER,
                WalletTransaction::AUCTION_RENEWAL,
            ])
            ->with('listing')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'data' => $rows->map(fn (WalletTransaction $row) => [
                'id' => $row->id,
                'reason' => $row->reason,
                'description' => $row->description,
                'listing_title' => $row->listing?->title,
                'amount_label' => Money::euros((int) $row->amount_cents),
                'balance_label' => Money::euros((int) $row->balance_after_cents),
                'spent_at' => $row->created_at?->toIso8601String(),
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

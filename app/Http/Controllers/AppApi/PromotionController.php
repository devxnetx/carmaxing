<?php

namespace App\Http\Controllers\AppApi;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Listing;
use App\Models\PromotionPlan;
use App\Models\WalletTopup;
use App\Services\Promotions\PromotionCheckout;
use App\Services\Promotions\PromotionCheckoutException;
use App\Support\ActingProfile;
use App\Support\AppApi\WalletPayload;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PromotionController extends Controller
{
    public function __construct(
        private PromotionCheckout $checkout,
    ) {}

    public function history(Request $request): JsonResponse
    {
        $user = $request->user();
        $proformas = WalletTopup::query()
            ->where('user_id', $user->id)
            ->where('payment_method', WalletTopup::BANK_TRANSFER)
            ->where('status', WalletTopup::PENDING)
            ->latest('id')
            ->get()
            ->map(fn (WalletTopup $topup) => WalletPayload::proforma($topup));
        $invoices = Invoice::query()
            ->where('user_id', $user->id)
            ->where('is_sample', false)
            ->with(['creditNotes', 'refunds', 'user'])
            ->orderByDesc('issued_at')
            ->get()
            ->map(fn (Invoice $invoice) => WalletPayload::invoice($invoice));

        return response()->json([
            'data' => [...$proformas, ...$invoices],
        ]);
    }

    public function plans(): JsonResponse
    {
        $plans = PromotionPlan::query()
            ->where('is_active', true)
            ->orderByDesc('priority')
            ->orderBy('price_cents')
            ->get();

        return response()->json([
            'data' => $plans->map(fn (PromotionPlan $plan) => [
                'id' => $plan->id,
                'name' => $plan->name,
                'description' => $plan->description,
                'price_label' => $plan->priceLabel(),
                'duration_days' => $plan->duration_days,
                'border_color' => $plan->safeBorderColor(),
                'priority' => $plan->priority,
            ])->values()->all(),
        ]);
    }

    public function store(Request $request, string $id): JsonResponse
    {
        $listing = Listing::query()->whereKey($id)->firstOrFail();
        $data = $request->validate([
            'plan_id' => ['required', 'integer'],
        ]);
        $plan = PromotionPlan::query()->find($data['plan_id']);

        if (! $plan) {
            return response()->json(['message' => __('messages.boost_plan_unavailable'), 'code' => 'boost_plan_unavailable'], 422);
        }

        if (! ActingProfile::managesListing($request->user(), $listing)) {
            return response()->json([
                'message' => __('messages.boost_forbidden'),
                'code' => 'boost_forbidden',
            ], 403);
        }

        try {
            $this->checkout->start(ActingProfile::principal($request->user()), $listing, $plan);
        } catch (PromotionCheckoutException $exception) {
            $status = match ($exception->translationKey) {
                'boost_forbidden' => 403,
                'boost_not_configured' => 503,
                default => 422,
            };

            return response()->json([
                'message' => __('messages.'.$exception->translationKey),
                'code' => $exception->translationKey,
            ], $status);
        } catch (\Throwable) {
            return response()->json(['message' => __('messages.boost_failed'), 'code' => 'boost_failed'], 502);
        }

        $user = ActingProfile::principal($request->user())?->fresh() ?? $request->user()->fresh();

        return response()->json([
            'paid' => true,
            'balance_cents' => (int) $user->wallet_balance_cents,
            'balance_label' => Money::euros((int) $user->wallet_balance_cents),
        ]);
    }
}

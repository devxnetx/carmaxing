<?php

namespace App\Http\Controllers\AppApi;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Listing;
use App\Models\PromotionPlan;
use App\Services\Promotions\PromotionCheckout;
use App\Services\Promotions\PromotionCheckoutException;
use App\Services\Promotions\PromotionInvoice;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

class PromotionController extends Controller
{
    public function __construct(
        private PromotionCheckout $checkout,
        private PromotionInvoice $invoices,
    ) {}

    public function history(Request $request): JsonResponse
    {
        $user = $request->user();
        $topups = Invoice::query()
            ->where('user_id', $user->id)
            ->where('is_sample', false)
            ->orderByDesc('issued_at')
            ->get()
            ->map(fn (Invoice $invoice) => [
                'id' => 'invoice-'.$invoice->id,
                'kind' => 'topup',
                'plan_name' => __('messages.wallet_topup_title'),
                'listing_title' => null,
                'price_label' => Money::euros((int) $invoice->gross_cents),
                'paid_at' => $invoice->issued_at?->toIso8601String(),
                'ends_at' => null,
                'state' => 'topup',
                'invoice_number' => $invoice->number,
                'invoice_url' => URL::temporarySignedRoute('payments.topups.invoice', now()->addHour(), $invoice),
            ]);
        $boosts = $this->invoices->history($user)->map(fn ($promotion) => [
            'id' => $promotion->id,
            'kind' => 'boost',
            'plan_name' => $promotion->plan_name,
            'listing_title' => $promotion->listing?->title,
            'price_label' => $promotion->priceLabel(),
            'paid_at' => $promotion->starts_at?->toIso8601String(),
            'ends_at' => $promotion->ends_at?->toIso8601String(),
            'state' => $promotion->paymentState(),
            'invoice_number' => $promotion->invoice_number,
            'invoice_url' => $promotion->invoice_number
                ? URL::temporarySignedRoute('payments.invoice', now()->addHour(), $promotion)
                : null,
        ]);

        return response()->json([
            'data' => $topups->concat($boosts)->values()->all(),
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

        try {
            $this->checkout->start($request->user(), $listing, $plan);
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

        $user = $request->user()->fresh();

        return response()->json([
            'paid' => true,
            'balance_cents' => (int) $user->wallet_balance_cents,
            'balance_label' => Money::euros((int) $user->wallet_balance_cents),
        ]);
    }
}

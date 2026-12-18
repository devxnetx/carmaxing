<?php

namespace App\Http\Controllers\AppApi;

use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\PromotionPlan;
use App\Services\Promotions\PromotionCheckout;
use App\Services\Promotions\PromotionCheckoutException;
use App\Services\Promotions\PromotionInvoice;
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
        return response()->json([
            'data' => $this->invoices->history($request->user())->map(fn ($promotion) => [
                'id' => $promotion->id,
                'plan_name' => $promotion->plan_name,
                'listing_title' => $promotion->listing?->title,
                'price_label' => $promotion->priceLabel(),
                'paid_at' => $promotion->starts_at?->toIso8601String(),
                'ends_at' => $promotion->ends_at?->toIso8601String(),
                'state' => $promotion->paymentState(),
                'invoice_number' => $promotion->invoice_number,
                'invoice_url' => URL::temporarySignedRoute('payments.invoice', now()->addHour(), $promotion),
            ])->values()->all(),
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
            'return_url' => ['nullable', 'string', 'max:500'],
        ]);
        $plan = PromotionPlan::query()->find($data['plan_id']);

        if (! $plan) {
            return response()->json(['message' => __('messages.boost_plan_unavailable')], 422);
        }

        try {
            $url = $this->checkout->start($request->user(), $listing, $plan, $data['return_url'] ?? null);
        } catch (PromotionCheckoutException $exception) {
            $status = match ($exception->translationKey) {
                'boost_forbidden' => 403,
                'boost_not_configured' => 503,
                default => 422,
            };

            return response()->json(['message' => __('messages.'.$exception->translationKey)], $status);
        } catch (\Throwable) {
            return response()->json(['message' => __('messages.boost_failed')], 502);
        }

        return response()->json(['url' => $url]);
    }
}

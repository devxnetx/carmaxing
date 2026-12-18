<?php

namespace App\Http\Controllers\AppApi;

use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\PromotionPlan;
use App\Services\Promotions\PromotionCheckout;
use App\Services\Promotions\PromotionCheckoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PromotionController extends Controller
{
    public function __construct(private PromotionCheckout $checkout) {}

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
        $plan = PromotionPlan::query()->find($request->validate([
            'plan_id' => ['required', 'integer'],
        ])['plan_id']);

        if (! $plan) {
            return response()->json(['message' => __('messages.boost_plan_unavailable')], 422);
        }

        try {
            $url = $this->checkout->start($request->user(), $listing, $plan);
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

<?php

namespace App\Http\Controllers\AppApi;

use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Services\AuctionRestart;
use App\Services\ListingLifecycle;
use App\Services\Promotions\PromotionCheckoutException;
use App\Support\ActingProfile;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ListingCommercialController extends Controller
{
    public function __construct(private ListingLifecycle $lifecycle) {}

    public function bump(Request $request, string $id): JsonResponse
    {
        return $this->run($request, $id, fn (Listing $listing) => $this->lifecycle->bump(ActingProfile::principal($request->user()), $listing));
    }

    public function renew(Request $request, string $id): JsonResponse
    {
        return $this->run($request, $id, fn (Listing $listing) => $this->lifecycle->renew(ActingProfile::principal($request->user()), $listing));
    }

    public function restartAuction(Request $request, string $id, AuctionRestart $auction): JsonResponse
    {
        return $this->run($request, $id, fn (Listing $listing) => $auction->restart($listing));
    }

    private function run(Request $request, string $id, \Closure $action): JsonResponse
    {
        $listing = Listing::query()->findOrFail($id);
        abort_unless(ActingProfile::managesListing($request->user(), $listing), 404);

        try {
            $action($listing);
        } catch (PromotionCheckoutException $exception) {
            $status = match ($exception->translationKey) {
                'boost_forbidden' => 403,
                default => 422,
            };

            return response()->json([
                'message' => __('messages.'.$exception->translationKey),
                'code' => $exception->translationKey,
            ], $status);
        }

        $listing->refresh();
        $user = ActingProfile::principal($request->user())?->fresh() ?? $request->user()->fresh();

        return response()->json([
            'data' => [
                'id' => $listing->id,
                'status' => $listing->status->value,
                'published_at' => $listing->published_at?->toIso8601String(),
                'expires_at' => $listing->expires_at?->toIso8601String(),
                'free_renewal_used' => (bool) $listing->free_renewal_used,
            ],
            'balance_cents' => (int) $user->wallet_balance_cents,
            'balance_label' => Money::euros((int) $user->wallet_balance_cents),
        ]);
    }
}

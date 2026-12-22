<?php

namespace App\Http\Controllers;

use App\Models\PromotionPlan;
use App\Services\ListingAnalyticsService;
use App\Services\ListingLifecycle;
use App\Support\Money;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private ListingAnalyticsService $analytics,
    ) {}

    public function index(): View
    {
        $user = auth()->user();
        $tab = request()->query('tab', 'active');
        if (! in_array($tab, ['active', 'archived'], true)) {
            $tab = 'active';
        }

        $listingStats = $this->analytics->statsForUser($user, $tab);
        $totals = [
            'views' => $listingStats->sum(fn ($row) => $row['stats']['views']),
            'favorites' => $listingStats->sum(fn ($row) => $row['stats']['favorites']),
            'inquiries' => $listingStats->sum(fn ($row) => $row['stats']['inquiries']),
            'phone_clicks' => $listingStats->sum(fn ($row) => $row['stats']['phone_clicks']),
        ];

        $promotionPlans = collect();
        $openBoost = null;
        if ($user->isCompany()) {
            $promotionPlans = PromotionPlan::query()
                ->where('is_active', true)
                ->orderByDesc('priority')
                ->orderBy('price_cents')
                ->get();

            $boostId = (int) request()->query('boost', 0);
            if ($boostId > 0) {
                $candidate = $user->listings()->whereKey($boostId)->first();
                if ($candidate && $candidate->status->isPublic() && ! $candidate->activePromotion()->exists()) {
                    $openBoost = $candidate;
                }
            }
        }

        $lifecycle = app(ListingLifecycle::class);
        $bumpPrice = Money::euros($lifecycle->bumpPriceCents());
        $renewalPrice = Money::euros($lifecycle->renewalPriceCents());

        return view('dashboard.index', compact('listingStats', 'totals', 'user', 'tab', 'promotionPlans', 'openBoost', 'bumpPrice', 'renewalPrice'));
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Listing;
use App\Models\PromotionPlan;
use App\Services\ListingAnalyticsService;
use App\Services\ListingLifecycle;
use App\Support\ActingProfile;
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

        $acting = ActingProfile::company($user);
        $principal = ActingProfile::principal($user) ?? $user;
        $listingStats = $acting
            ? $this->analytics->statsForUser($principal, $tab, $acting->id)
            : $this->analytics->statsForUser($user, $tab, personalOnly: $user->isCompany());

        $desktopFilter = request()->query('filter');
        if (! in_array($desktopFilter, ['active', 'sold', 'auction', 'negotiable'], true)) {
            $desktopFilter = null;
        }

        $desktopStats = $listingStats;
        if ($desktopFilter !== null) {
            $desktopStats = $acting
                ? $this->analytics->statsForUser($principal, 'active', $acting->id, desktopFilter: $desktopFilter)
                : $this->analytics->statsForUser($user, 'active', personalOnly: $user->isCompany(), desktopFilter: $desktopFilter);
        }

        $totals = [
            'views' => $desktopStats->sum(fn ($row) => $row['stats']['views']),
            'favorites' => $desktopStats->sum(fn ($row) => $row['stats']['favorites']),
            'inquiries' => $desktopStats->sum(fn ($row) => $row['stats']['inquiries']),
            'phone_clicks' => $desktopStats->sum(fn ($row) => $row['stats']['phone_clicks']),
        ];

        $promotionPlans = collect();
        $openBoost = null;
        if (ActingProfile::canSpend($user)) {
            $promotionPlans = PromotionPlan::query()
                ->where('is_active', true)
                ->orderByDesc('priority')
                ->orderBy('price_cents')
                ->get();

            $boostId = (int) request()->query('boost', 0);
            if ($boostId > 0) {
                $candidate = $acting
                    ? Listing::query()->where('user_id', $acting->user_id)->where('company_id', $acting->id)->whereKey($boostId)->first()
                    : $user->listings()->whereKey($boostId)->first();
                if ($candidate && $candidate->status->isPublic() && ! $candidate->adExpired() && ! $candidate->activePromotion()->exists()) {
                    $openBoost = $candidate;
                }
            }
        }

        $lifecycle = app(ListingLifecycle::class);
        $bumpPrice = Money::euros($lifecycle->bumpPriceCents());
        $renewalPrice = Money::euros($lifecycle->renewalPriceCents());

        return view('dashboard.index', compact('listingStats', 'desktopStats', 'desktopFilter', 'totals', 'user', 'tab', 'promotionPlans', 'openBoost', 'bumpPrice', 'renewalPrice'));
    }
}

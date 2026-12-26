<?php

namespace App\Services\Ads;

use App\Models\AdCampaign;
use App\Support\AdSpot;
use App\Support\AdVisitor;
use App\Support\Device;
use Illuminate\Support\Facades\DB;

class AdCampaignSelector
{
    /** @var array<string, AdCampaign|null> */
    private array $resolved = [];

    private ?int $requestId = null;

    public function show(AdSpot $spot): ?AdCampaign
    {
        $requestId = spl_object_id(request());

        if ($this->requestId !== $requestId) {
            $this->resolved = [];
            $this->requestId = $requestId;
        }

        $mobile = Device::isMobile();
        $key = $spot->value.'|'.(int) $mobile;

        if (array_key_exists($key, $this->resolved)) {
            return $this->resolved[$key];
        }

        if ($mobile && ! $spot->hasMobile()) {
            return $this->resolved[$key] = null;
        }

        return $this->resolved[$key] = $this->pick($spot, $mobile);
    }

    private function pick(AdSpot $spot, bool $mobile): ?AdCampaign
    {
        $now = now();
        $candidates = AdCampaign::query()
            ->where('spot', $spot->value)
            ->where('status', AdCampaign::ACTIVE)
            ->where('is_paused', false)
            ->whereDoesntHave('user', fn ($buyer) => $buyer
                ->whereNotNull('suspended_at')
                ->orWhereHas('company', fn ($company) => $company->whereNotNull('suspended_at')))
            ->when($mobile, fn ($query) => $query->whereNotNull('mobile_image_path')->where('mobile_image_path', '!=', ''))
            ->where(function ($query) use ($now) {
                $query->where(function ($affiliate) use ($now) {
                    $affiliate->where('tracking_type', AdCampaign::AFFILIATE)
                        ->where('starts_at', '<=', $now)
                        ->where('ends_at', '>', $now);
                })->orWhere(function ($impressions) use ($now) {
                    $impressions->where('tracking_type', AdCampaign::IMPRESSIONS)
                        ->whereColumn('impressions_served', '<', 'impression_limit')
                        ->where(function ($window) use ($now) {
                            $window->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
                        })
                        ->where(function ($window) use ($now) {
                            $window->whereNull('ends_at')->orWhere('ends_at', '>', $now);
                        });
                });
            })
            ->orderByRaw("case when tracking_type = 'impressions' then 0 else 1 end")
            ->orderByDesc('priority')
            ->orderBy('impressions_served')
            ->orderBy('id')
            ->get();

        $visitor = app(AdVisitor::class);
        $countView = $visitor->shouldCount($spot->value, 'view');

        foreach ($candidates as $campaign) {
            if (! $campaign->isImpression() || ! $countView) {
                return $campaign;
            }

            $updated = AdCampaign::query()
                ->whereKey($campaign->id)
                ->whereColumn('impressions_served', '<', 'impression_limit')
                ->update(['impressions_served' => DB::raw('impressions_served + 1')]);

            if ($updated === 1) {
                $visitor->remember($spot->value, 'view');
                $campaign->impressions_served++;

                return $campaign;
            }
        }

        return null;
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdCampaign;
use App\Services\Ads\AdCampaignCheckoutException;
use App\Services\Ads\AdCampaignReview;
use App\Support\AdSpot;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdCampaignController extends Controller
{
    public function index(): View
    {
        return view('admin.campaigns.index', [
            'campaigns' => AdCampaign::query()->with('user.company')->orderByDesc('id')->paginate(20)->withQueryString(),
        ]);
    }

    public function create(): View
    {
        return view('admin.campaigns.form', [
            'campaign' => new AdCampaign(['provider' => 'profitshare', 'priority' => 1, 'tracking_type' => AdCampaign::AFFILIATE]),
            'spots' => AdSpot::options(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $spot = AdSpot::tryFrom((string) $data['spot']);
        $desktop = $request->file('desktop_image')->store('campaigns', 'public');
        $mobile = $spot?->hasMobile() ? $request->file('mobile_image')?->store('campaigns', 'public') : null;

        AdCampaign::query()->create([
            ...$this->attributes($data),
            'desktop_image_path' => $desktop,
            'mobile_image_path' => $mobile,
            'status' => AdCampaign::ACTIVE,
            'price_cents' => null,
        ]);

        return redirect()->route('admin.campaigns.index')->with('success', __('ads.saved'));
    }

    public function edit(AdCampaign $campaign): View
    {
        return view('admin.campaigns.form', [
            'campaign' => $campaign,
            'spots' => AdSpot::options(),
        ]);
    }

    public function update(Request $request, AdCampaign $campaign): RedirectResponse
    {
        $data = $this->validated($request, $campaign);
        $attributes = $this->attributes($data);

        if ($request->hasFile('desktop_image')) {
            Storage::disk('public')->delete($campaign->desktop_image_path);
            $attributes['desktop_image_path'] = $request->file('desktop_image')->store('campaigns', 'public');
        }

        $spot = AdSpot::tryFrom((string) $data['spot']);

        if ($spot && ! $spot->hasMobile()) {
            if ($campaign->mobile_image_path) {
                Storage::disk('public')->delete($campaign->mobile_image_path);
            }
            $attributes['mobile_image_path'] = null;
        } elseif ($request->hasFile('mobile_image')) {
            Storage::disk('public')->delete($campaign->mobile_image_path);
            $attributes['mobile_image_path'] = $request->file('mobile_image')->store('campaigns', 'public');
        }

        $removedMobile = $spot
            && ! $spot->hasMobile()
            && $campaign->mobile_image_path
            && $campaign->spot?->hasMobile();
        $imageChanged = $request->hasFile('desktop_image')
            || $request->hasFile('mobile_image')
            || $removedMobile;
        $linkChanged = ($attributes['link'] ?? null) !== $campaign->link;
        $paid = (int) $campaign->price_cents > 0
            && in_array($campaign->status, [AdCampaign::ACTIVE, AdCampaign::REVIEW], true);

        if ($paid && ($imageChanged || $linkChanged)) {
            $attributes['status'] = AdCampaign::REVIEW;
            $attributes['reviewed_at'] = null;
            $attributes['reviewed_by'] = null;
            $attributes['refusal_reason'] = null;
        }

        $campaign->update($attributes);

        return redirect()->route('admin.campaigns.index')->with('success', __('ads.saved'));
    }

    public function approve(Request $request, AdCampaign $campaign, AdCampaignReview $review): RedirectResponse
    {
        try {
            $review->approve($campaign, $request->user());
        } catch (AdCampaignCheckoutException) {
            return back()->with('error', __('ads.campaign_forbidden'));
        }

        return back()->with('success', __('ads.approved'));
    }

    public function refuse(Request $request, AdCampaign $campaign, AdCampaignReview $review): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $review->refuse($campaign, $request->user(), $data['reason']);
        } catch (AdCampaignCheckoutException) {
            return back()->with('error', __('ads.campaign_forbidden'));
        }

        return back()->with('success', __('ads.refused', ['amount' => Money::euros($campaign->refresh()->unusedCents())]));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?AdCampaign $campaign = null): array
    {
        $spot = AdSpot::tryFrom((string) $request->input('spot'));

        return $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'provider' => ['required', 'string', 'max:80'],
            'spot' => ['required', Rule::enum(AdSpot::class)],
            'tracking_type' => ['required', Rule::in([AdCampaign::AFFILIATE, AdCampaign::IMPRESSIONS])],
            'link' => ['required', 'url', 'max:500'],
            'priority' => ['required', 'integer', 'min:1', 'max:1000'],
            'starts_at' => ['nullable', 'date_format:Y-m-d H:i', 'required_if:tracking_type,'.AdCampaign::AFFILIATE],
            'ends_at' => ['nullable', 'date_format:Y-m-d H:i', 'required_if:tracking_type,'.AdCampaign::AFFILIATE, 'after:starts_at'],
            'impression_limit' => ['nullable', 'integer', 'min:1', 'max:10000000', 'required_if:tracking_type,'.AdCampaign::IMPRESSIONS],
            'desktop_image' => array_filter([
                $campaign?->desktop_image_path ? 'nullable' : 'required',
                'image',
                'max:4096',
                $spot ? Rule::dimensions()->width($spot->desktopWidth())->height($spot->desktopHeight()) : null,
            ]),
            'mobile_image' => $spot && ! $spot->hasMobile()
                ? ['prohibited']
                : array_filter([
                    'nullable',
                    'image',
                    'max:4096',
                    $spot ? Rule::dimensions()->width($spot->mobileWidth())->height($spot->mobileHeight()) : null,
                ]),
        ], [
            'mobile_image.prohibited' => __('ads.mobile_not_used'),
        ]);
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        $impressions = $data['tracking_type'] === AdCampaign::IMPRESSIONS;

        return [
            'name' => $data['name'],
            'provider' => $data['provider'],
            'spot' => $data['spot'],
            'tracking_type' => $data['tracking_type'],
            'link' => $data['link'],
            'priority' => (int) $data['priority'],
            'is_paused' => request()->boolean('is_paused'),
            'starts_at' => $this->utc($data['starts_at'] ?? null),
            'ends_at' => $this->utc($data['ends_at'] ?? null),
            'impression_limit' => $impressions ? (int) $data['impression_limit'] : null,
        ];
    }

    /** The form is filled in with Bulgarian time. The database keeps UTC. */
    private function utc(?string $local): ?Carbon
    {
        return $local ? Carbon::createFromFormat('Y-m-d H:i', $local, 'Europe/Sofia')->startOfMinute()->utc() : null;
    }
}

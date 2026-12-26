<?php

namespace App\Http\Controllers;

use App\Models\AdCampaign;
use App\Models\CompanySetting;
use App\Models\User;
use App\Services\Ads\AdCampaignCheckout;
use App\Services\Ads\AdCampaignCheckoutException;
use App\Services\Ads\AdCampaignCheckoutGateway;
use App\Services\Ads\AdCampaignInvoice;
use App\Services\Ads\AdPricing;
use App\Services\Promotions\PromotionCheckoutException;
use App\Support\ActingProfile;
use App\Support\AdSpot;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class AdCampaignController extends Controller
{
    public function __construct(
        private AdCampaignCheckout $checkout,
        private AdCampaignCheckoutGateway $gateway,
        private AdPricing $pricing,
        private AdCampaignInvoice $invoices,
    ) {}

    public function index(): View
    {
        $user = $this->company();

        return view('campaigns.index', [
            'campaigns' => AdCampaign::query()->where('user_id', $user->id)->orderByDesc('id')->paginate(20),
        ]);
    }

    public function create(): View
    {
        $this->company();

        return view('campaigns.create', [
            'spots' => AdSpot::options(),
            'quotes' => $this->pricing->quotes(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->company();
        $spot = AdSpot::tryFrom((string) $request->input('spot'));
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'spot' => ['required', Rule::enum(AdSpot::class)],
            'link' => ['required', 'url', 'max:500'],
            'impressions' => ['required', 'integer', Rule::in(AdPricing::PACKS)],
            'desktop_image' => array_filter([
                'required',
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
            'spot.required' => __('ads.spot_required'),
            'link.url' => __('ads.link_invalid'),
            'impressions.required' => __('ads.impressions_required'),
            'impressions.in' => __('ads.impressions_required'),
            'desktop_image.required' => __('ads.desktop_required'),
            'desktop_image.image' => __('ads.image_type'),
            'desktop_image.max' => __('ads.image_type'),
            'desktop_image.dimensions' => __('ads.desktop_dimensions', ['size' => $spot?->desktopSizeLabel() ?? '']),
            'mobile_image.image' => __('ads.image_type'),
            'mobile_image.max' => __('ads.image_type'),
            'mobile_image.dimensions' => __('ads.mobile_dimensions', ['size' => $spot?->mobileSizeLabel() ?? '300×250']),
            'mobile_image.prohibited' => __('ads.mobile_not_used'),
        ]);

        try {
            $price = $this->checkout->priceFor((int) $data['impressions']);
        } catch (AdCampaignCheckoutException $exception) {
            return back()->withInput()->with('error', __('ads.'.$exception->translationKey));
        }

        if ($price < 50) {
            return back()->withInput()->with('error', __('ads.campaign_price_too_low'));
        }

        AdCampaign::query()
            ->where('user_id', $user->id)
            ->where('status', AdCampaign::PENDING)
            ->get()
            ->each(fn (AdCampaign $pending) => $this->checkout->deleteCampaign($pending));

        $desktop = $request->file('desktop_image')->store('campaigns', 'public');
        $mobile = $spot?->hasMobile() ? $request->file('mobile_image')?->store('campaigns', 'public') : null;

        $campaign = AdCampaign::query()->create([
            'user_id' => $user->id,
            'name' => $data['name'],
            'provider' => $user->company?->name ?: $user->name,
            'spot' => $data['spot'],
            'tracking_type' => AdCampaign::IMPRESSIONS,
            'link' => $data['link'],
            'desktop_image_path' => $desktop,
            'mobile_image_path' => $mobile,
            'impression_limit' => (int) $data['impressions'],
            'priority' => 1,
            'price_cents' => $price,
            'currency' => 'EUR',
            'status' => AdCampaign::PENDING,
        ]);

        try {
            $this->checkout->start($user, $campaign);
        } catch (AdCampaignCheckoutException $exception) {
            return redirect()->route('campaigns.create')->with('error', __('ads.'.$exception->translationKey));
        } catch (PromotionCheckoutException $exception) {
            return redirect()->route('campaigns.create')->with('error', __('messages.'.$exception->translationKey));
        } catch (\Throwable) {
            return redirect()->route('campaigns.create')->with('error', __('ads.campaign_failed'));
        }

        return redirect()->route('campaigns.index')->with('toast', __('ads.campaign_in_review'));
    }

    public function edit(AdCampaign $campaign): View
    {
        $this->ownedCreative($campaign);

        return view('campaigns.edit', ['campaign' => $campaign]);
    }

    public function update(Request $request, AdCampaign $campaign): RedirectResponse
    {
        $this->ownedCreative($campaign);
        $spot = $campaign->spot;
        $data = $request->validate([
            'link' => ['required', 'url', 'max:500'],
            'desktop_image' => array_filter([
                'nullable',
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
            'link.url' => __('ads.link_invalid'),
            'desktop_image.image' => __('ads.image_type'),
            'desktop_image.max' => __('ads.image_type'),
            'desktop_image.dimensions' => __('ads.desktop_dimensions', ['size' => $spot?->desktopSizeLabel() ?? '']),
            'mobile_image.image' => __('ads.image_type'),
            'mobile_image.max' => __('ads.image_type'),
            'mobile_image.dimensions' => __('ads.mobile_dimensions', ['size' => $spot?->mobileSizeLabel() ?? '300×250']),
            'mobile_image.prohibited' => __('ads.mobile_not_used'),
        ]);

        $attributes = ['link' => $data['link']];
        $imageChanged = false;

        if ($request->hasFile('desktop_image')) {
            Storage::disk('public')->delete($campaign->desktop_image_path);
            $attributes['desktop_image_path'] = $request->file('desktop_image')->store('campaigns', 'public');
            $imageChanged = true;
        }

        if ($spot?->hasMobile() && $request->hasFile('mobile_image')) {
            Storage::disk('public')->delete($campaign->mobile_image_path);
            $attributes['mobile_image_path'] = $request->file('mobile_image')->store('campaigns', 'public');
            $imageChanged = true;
        }

        $changed = $imageChanged || $data['link'] !== $campaign->link;

        if ($changed) {
            $attributes['status'] = AdCampaign::REVIEW;
            $attributes['reviewed_at'] = null;
            $attributes['reviewed_by'] = null;
            $attributes['refusal_reason'] = null;
        }

        $campaign->update($attributes);

        return redirect()->route('campaigns.index')->with(
            'toast',
            $changed ? __('ads.campaign_back_to_review') : __('ads.creative_saved'),
        );
    }

    public function pause(AdCampaign $campaign): RedirectResponse
    {
        $user = $this->company();
        abort_unless($campaign->user_id === $user->id && $campaign->status === AdCampaign::ACTIVE, 404);

        $campaign->update(['is_paused' => ! $campaign->is_paused]);

        return back()->with('success', $campaign->is_paused ? __('ads.paused') : __('ads.resumed'));
    }

    public function success(Request $request): RedirectResponse|View
    {
        return $this->finish($request, true);
    }

    public function cancel(Request $request): RedirectResponse|View
    {
        return $this->finish($request, false);
    }

    public function invoice(Request $request, AdCampaign $campaign): Response
    {
        $user = $request->user();
        $allowed = ($user && ($user->id === $campaign->user_id || $user->isAdmin()))
            || $request->hasValidSignature();

        abort_unless($allowed && $campaign->isPaid() && ($campaign->invoice_number || $campaign->stripe_payment_intent_id), 404);

        $this->invoices->issue($campaign);
        $campaign->refresh()->load('user.company');

        return Pdf::loadView('payments.campaign-invoice', [
            'campaign' => $campaign,
            'seller' => CompanySetting::current()->seller(),
        ])->setPaper('a4')->download('invoice-'.$campaign->invoice_number.'.pdf');
    }

    private function finish(Request $request, bool $paid): RedirectResponse|View
    {
        $sessionId = $request->string('session_id')->toString();

        if ($sessionId === '') {
            return $this->failed('campaign_unpaid');
        }

        if (! $paid) {
            $this->checkout->cancelSession($sessionId);

            return $this->failed('campaign_canceled');
        }

        try {
            $remote = $this->gateway->retrieve($sessionId);
        } catch (\Throwable) {
            return $this->failed('campaign_failed');
        }

        if (($remote['payment_status'] ?? '') !== 'paid') {
            return $this->failed('campaign_unpaid');
        }

        $this->checkout->activatePaidSession($sessionId, $remote['payment_intent'] ?? null);

        return redirect()->route('campaigns.index')->with('toast', __('ads.campaign_started'));
    }

    private function failed(string $key): View
    {
        return view('campaigns.result', [
            'message' => __('ads.'.$key),
        ]);
    }

    private function company(): User
    {
        $user = auth()->user();
        abort_unless($user && ActingProfile::canTopUp($user), 403);

        return $user;
    }

    private function ownedCreative(AdCampaign $campaign): void
    {
        $user = $this->company();

        abort_unless(
            $campaign->user_id === $user->id
            && in_array($campaign->status, [AdCampaign::REVIEW, AdCampaign::ACTIVE], true)
            && ! $campaign->isUsedUp(),
            404,
        );
    }
}

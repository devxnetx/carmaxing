<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Enums\ListingStatus;
use App\Models\AdCampaign;
use App\Models\Company;
use App\Models\Listing;
use App\Models\Region;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use App\Services\Ads\AdCampaignCheckoutGateway;
use App\Services\Ads\AdPricing;
use App\Support\AdSpot;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdCampaignTest extends TestCase
{
    use RefreshDatabase;

    public function test_impression_packs_discount_as_the_pack_grows(): void
    {
        app(AdPricing::class)->set(1000, 5);

        $pricing = app(AdPricing::class);

        $this->assertSame(0, $pricing->discountPercent(10000));
        $this->assertSame(10000, $pricing->priceCents(10000));
        $this->assertSame(5, $pricing->discountPercent(20000));
        $this->assertSame(19000, $pricing->priceCents(20000));
        $this->assertSame(20, $pricing->discountPercent(50000));
        $this->assertSame(40000, $pricing->priceCents(50000));
    }

    public function test_paid_impressions_beat_affiliate_and_mobile_skips_a_desktop_only_banner(): void
    {
        Storage::fake('public');
        $this->campaign([
            'name' => 'Affiliate',
            'tracking_type' => AdCampaign::AFFILIATE,
            'link' => 'https://profitshare.bg/l/affiliate',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
            'impression_limit' => null,
        ]);
        $paid = $this->campaign([
            'name' => 'Paid',
            'tracking_type' => AdCampaign::IMPRESSIONS,
            'link' => 'https://profitshare.bg/l/paid',
            'impression_limit' => 1,
            'priority' => 1,
        ]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('https://profitshare.bg/l/paid', false)
            ->assertDontSee('https://profitshare.bg/l/affiliate', false);

        $this->assertSame(1, $paid->refresh()->impressions_served);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('https://profitshare.bg/l/affiliate', false)
            ->assertDontSee('https://profitshare.bg/l/paid', false);

        $this->get(route('home'), ['HTTP_USER_AGENT' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X)'])
            ->assertOk()
            ->assertDontSee('https://profitshare.bg/l/affiliate', false)
            ->assertDontSee('text-3xl font-bold tracking-tight', false);
    }

    public function test_company_buys_an_impression_campaign_from_the_wallet(): void
    {
        Storage::fake('public');
        app(AdPricing::class)->set(1000, 5);

        $company = User::factory()->create([
            'account_type' => AccountType::Company,
            'onboarding_completed_at' => now(),
            'wallet_balance_cents' => 100000,
        ]);
        Company::query()->create([
            'user_id' => $company->id,
            'name' => 'Няква Фирма',
            'slug' => 'niakva-firma-ads',
        ]);

        $this->actingAs($company)
            ->post(route('campaigns.store'), [
                'name' => 'Фирмен банер',
                'spot' => AdSpot::HomeBelowSearch->value,
                'link' => 'https://profitshare.bg/l/4042825',
                'impressions' => 20000,
                'desktop_image' => UploadedFile::fake()->image('desk.jpg', 728, 90),
                'mobile_image' => UploadedFile::fake()->image('phone.jpg', 300, 250),
            ])
            ->assertRedirect(route('campaigns.index'))
            ->assertSessionHas('toast', __('ads.campaign_started'));

        $campaign = AdCampaign::query()->first();
        $this->assertSame(19000, $campaign->price_cents);
        $this->assertSame(AdCampaign::ACTIVE, $campaign->status);
        $this->assertNull($campaign->invoice_number);
        $this->assertNull($campaign->stripe_payment_intent_id);
        $this->assertSame('Няква Фирма', $campaign->provider);
        $this->assertSame(81000, $company->fresh()->wallet_balance_cents);

        $this->actingAs($company)
            ->get(route('home'), ['HTTP_USER_AGENT' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X)'])
            ->assertOk()
            ->assertSee('https://profitshare.bg/l/4042825', false);

        $this->actingAs($company)
            ->get(route('campaigns.invoice', $campaign))
            ->assertNotFound();

        $this->actingAs($company)
            ->get(route('spending.index'))
            ->assertOk()
            ->assertSee('Фирмен банер');

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)
            ->get(route('admin.campaigns.index'))
            ->assertOk()
            ->assertSee('Фирмен банер')
            ->assertSee('Няква Фирма');

        $private = User::factory()->create(['onboarding_completed_at' => now()]);
        $this->actingAs($private)->get(route('campaigns.index'))->assertForbidden();
    }

    public function test_a_wrong_banner_size_is_explained_on_the_form(): void
    {
        Storage::fake('public');
        app(AdPricing::class)->set(1000, 5);
        $company = User::factory()->create([
            'account_type' => AccountType::Company,
            'onboarding_completed_at' => now(),
        ]);

        $this->followingRedirects()
            ->actingAs($company)
            ->from(route('campaigns.create'))
            ->post(route('campaigns.store'), [
                'name' => 'Фирмен банер',
                'spot' => AdSpot::HomeAboveSearch->value,
                'link' => 'https://profitshare.bg/l/4042825',
                'impressions' => 10000,
                'desktop_image' => UploadedFile::fake()->image('desk.jpg', 300, 250),
            ])
            ->assertSee(__('ads.desktop_dimensions', ['size' => '970×250']));
    }

    public function test_a_banner_between_cars_uses_the_listing_spot(): void
    {
        Storage::fake('public');
        $owner = User::factory()->create(['onboarding_completed_at' => now()]);
        $brand = VehicleBrand::query()->create(['name' => 'BMW', 'slug' => 'bmw-ads']);
        $model = VehicleModel::query()->create([
            'brand_id' => $brand->id,
            'name' => '3 Series',
            'slug' => '3-series-ads',
        ]);

        foreach (range(1, 4) as $i) {
            Listing::query()->create([
                'user_id' => $owner->id,
                'brand_id' => $brand->id,
                'model_id' => $model->id,
                'title' => 'Ad listing '.$i,
                'slug' => 'ad-listing-'.$i,
                'status' => ListingStatus::Published,
                'price' => 10000,
                'currency' => 'EUR',
                'year' => 2020,
                'published_at' => now()->subMinutes($i),
            ]);
        }

        $this->campaign([
            'spot' => AdSpot::BetweenListingCards->value,
            'link' => 'https://profitshare.bg/l/between',
            'desktop_image_path' => 'campaigns/between.jpg',
        ]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('https://profitshare.bg/l/between', false);
    }

    public function test_the_listing_sidebar_spot_is_buyable_and_desktop_only(): void
    {
        Storage::fake('public');
        $this->seed(CatalogSeeder::class);
        app(AdPricing::class)->set(1000, 5);

        $company = User::factory()->create([
            'account_type' => AccountType::Company,
            'onboarding_completed_at' => now(),
            'wallet_balance_cents' => 100000,
        ]);
        Company::query()->create([
            'user_id' => $company->id,
            'name' => 'Странична Фирма',
            'slug' => 'stranichna-firma',
        ]);

        $option = __('ads.spot_listing_sidebar').' (300×250)';

        $this->actingAs($company)
            ->get(route('campaigns.create'))
            ->assertOk()
            ->assertSee($option, false);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.campaigns.create'))
            ->assertOk()
            ->assertSee(__('ads.spot_listing_sidebar'))
            ->assertSee(__('ads.size_hint_desktop', ['desktop' => ':desktop']), false);

        $this->followingRedirects()
            ->actingAs($company)
            ->from(route('campaigns.create'))
            ->post(route('campaigns.store'), [
                'name' => 'До цената',
                'spot' => AdSpot::ListingSidebar->value,
                'link' => 'https://profitshare.bg/l/sidebar',
                'impressions' => 10000,
                'desktop_image' => UploadedFile::fake()->image('side.jpg', 728, 90),
            ])
            ->assertSee(__('ads.desktop_dimensions', ['size' => '300×250']));

        $this->actingAs($company)
            ->post(route('campaigns.store'), [
                'name' => 'До цената',
                'spot' => AdSpot::ListingSidebar->value,
                'link' => 'https://profitshare.bg/l/sidebar',
                'impressions' => 10000,
                'desktop_image' => UploadedFile::fake()->image('side.jpg', 300, 250),
            ])
            ->assertRedirect(route('campaigns.index'));

        $campaign = AdCampaign::query()->where('spot', AdSpot::ListingSidebar->value)->first();
        $this->assertNotNull($campaign);
        $this->assertNull($campaign->mobile_image_path);
        $this->assertSame(10000, $campaign->price_cents);
        $this->assertSame(AdCampaign::ACTIVE, $campaign->status);

        $listing = Listing::query()->create([
            'user_id' => User::factory()->create()->id,
            'brand_id' => (int) VehicleBrand::query()->value('id'),
            'model_id' => (int) VehicleModel::query()->value('id'),
            'region_id' => (int) Region::query()->value('id'),
            'city' => 'Sofia',
            'title' => 'Sidebar listing',
            'slug' => 'sidebar-listing',
            'status' => ListingStatus::Published,
            'price' => 10000,
            'currency' => 'EUR',
            'year' => 2020,
            'published_at' => now(),
        ]);

        $phone = ['HTTP_USER_AGENT' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X)'];

        $this->get(route('listings.show', $listing), $phone)
            ->assertOk()
            ->assertDontSee('https://profitshare.bg/l/sidebar', false);

        $this->assertSame(0, $campaign->refresh()->impressions_served);

        $this->get(route('listings.show', $listing))
            ->assertOk()
            ->assertSee('https://profitshare.bg/l/sidebar', false)
            ->assertSee('ad-desktop-only', false)
            ->assertSee(__('ads.sponsored'));

        $this->assertSame(1, $campaign->refresh()->impressions_served);
    }

    public function test_side_rails_reserve_desktop_space_and_count_an_impression_only_when_requested(): void
    {
        $campaign = $this->campaign([
            'name' => 'Page rails',
            'spot' => AdSpot::PageRails->value,
            'link' => 'https://profitshare.bg/l/rails',
            'desktop_image_path' => 'campaigns/rail.jpg',
        ]);
        $phone = ['HTTP_USER_AGENT' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X)'];

        $home = $this->get(route('home'))
            ->assertOk()
            ->assertSee('site-rail-left', false)
            ->assertSee('site-rail-right', false)
            ->assertSee(route('ads.rail'), false)
            ->assertDontSee('https://profitshare.bg/l/rails', false);

        $this->assertSame(1, substr_count($home->getContent(), 'data-rail-url="'));
        $this->assertSame(0, $campaign->refresh()->impressions_served);

        $this->get(route('ads.rail'))
            ->assertOk()
            ->assertSee('https://profitshare.bg/l/rails', false)
            ->assertDontSee('data-adsense-slot', false);

        $this->assertSame(1, $campaign->refresh()->impressions_served);

        $this->get(route('home'), $phone)
            ->assertOk()
            ->assertDontSee(route('ads.rail'), false);

        $this->get(route('ads.rail'), $phone)->assertNoContent();
        $this->assertSame(1, $campaign->refresh()->impressions_served);
    }

    public function test_adsense_fills_an_empty_spot_until_a_campaign_is_booked(): void
    {
        config([
            'services.adsense.client' => 'ca-pub-123',
            'services.adsense.slots.728x90' => '72890',
            'services.adsense.slots.160x600' => '160600',
            'cookies.categories.marketing.enabled' => true,
        ]);
        $consent = json_encode([
            'v' => config('cookies.consent_version'),
            'necessary' => true,
            'functional' => false,
            'analytics' => false,
            'marketing' => true,
            'ts' => time(),
        ]);

        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('data-adsense-slot=', false);

        $this->withCookie((string) config('cookies.consent_cookie'), $consent)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('data-adsense-slot="72890"', false)
            ->assertDontSee('<ins class="adsbygoogle"', false);

        $this->withCookie((string) config('cookies.consent_cookie'), $consent)
            ->get(route('ads.rail'))
            ->assertOk()
            ->assertSee('data-adsense-slot="160600"', false)
            ->assertDontSee('src="https://pagead2.googlesyndication.com', false);

        $this->campaign([
            'spot' => AdSpot::HomeBelowSearch->value,
            'link' => 'https://profitshare.bg/l/below',
            'desktop_image_path' => 'campaigns/below.jpg',
        ]);

        $this->withCookie((string) config('cookies.consent_cookie'), $consent)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('https://profitshare.bg/l/below', false)
            ->assertDontSee('data-adsense-slot="72890"', false);
    }

    public function test_a_side_rail_banner_must_be_160_by_600(): void
    {
        Storage::fake('public');
        $company = User::factory()->create([
            'account_type' => AccountType::Company,
            'onboarding_completed_at' => now(),
        ]);
        Company::query()->create([
            'user_id' => $company->id,
            'name' => 'Релса',
            'slug' => 'relsa',
        ]);

        $this->actingAs($company)
            ->get(route('campaigns.create'))
            ->assertOk()
            ->assertSee(__('ads.spot_page_rails').' (160×600)', false)
            ->assertDontSee('rail_left', false)
            ->assertDontSee('rail_right', false);

        $this->actingAs($company)
            ->from(route('campaigns.create'))
            ->post(route('campaigns.store'), [
                'name' => 'Тясна',
                'spot' => AdSpot::PageRails->value,
                'link' => 'https://profitshare.bg/l/rail',
                'impressions' => 10000,
                'desktop_image' => UploadedFile::fake()->image('rail.jpg', 300, 250),
            ])
            ->assertRedirect(route('campaigns.create'))
            ->assertSessionHasErrors('desktop_image');
    }

    public function test_an_in_flight_stripe_campaign_still_activates(): void
    {
        Storage::fake('public');
        $this->app->instance(AdCampaignCheckoutGateway::class, new class implements AdCampaignCheckoutGateway
        {
            public function createSession(AdCampaign $campaign, string $successUrl, string $cancelUrl): array
            {
                return ['id' => 'cs_legacy_ad', 'url' => 'https://checkout.test/legacy'];
            }

            public function retrieve(string $sessionId): array
            {
                return ['id' => $sessionId, 'payment_status' => 'paid', 'payment_intent' => 'pi_legacy_ad'];
            }
        });

        $company = User::factory()->create([
            'account_type' => AccountType::Company,
            'onboarding_completed_at' => now(),
        ]);
        AdCampaign::query()->create([
            'user_id' => $company->id,
            'name' => 'Стар банер',
            'provider' => 'Няква Фирма',
            'spot' => AdSpot::HomeBelowSearch->value,
            'tracking_type' => AdCampaign::IMPRESSIONS,
            'link' => 'https://example.com/legacy',
            'desktop_image_path' => 'campaigns/legacy.jpg',
            'impression_limit' => 1000,
            'price_cents' => 1000,
            'currency' => 'EUR',
            'status' => AdCampaign::PENDING,
            'stripe_checkout_session_id' => 'cs_legacy_ad',
        ]);

        $this->actingAs($company)
            ->get(route('campaigns.checkout.success', ['session_id' => 'cs_legacy_ad']))
            ->assertRedirect(route('campaigns.index'));

        $campaign = AdCampaign::query()->first();
        $this->assertSame(AdCampaign::ACTIVE, $campaign->status);
        $this->assertSame('pi_legacy_ad', $campaign->stripe_payment_intent_id);
        $this->assertNotNull($campaign->invoice_number);

        $this->actingAs($company)
            ->get(route('payments.index'))
            ->assertOk()
            ->assertDontSee('Стар банер');

        $this->actingAs($company)
            ->get(route('spending.index'))
            ->assertOk()
            ->assertSee('Стар банер');
    }

    /** @param array<string, mixed> $overrides */
    private function campaign(array $overrides = []): AdCampaign
    {
        return AdCampaign::query()->create(array_merge([
            'name' => 'Banner',
            'provider' => 'profitshare',
            'spot' => AdSpot::HomeAboveSearch->value,
            'tracking_type' => AdCampaign::IMPRESSIONS,
            'link' => 'https://profitshare.bg/l/1',
            'desktop_image_path' => 'campaigns/desk.jpg',
            'mobile_image_path' => null,
            'impression_limit' => 1000,
            'priority' => 1,
            'status' => AdCampaign::ACTIVE,
            'is_paused' => false,
        ], $overrides));
    }
}

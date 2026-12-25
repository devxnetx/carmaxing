<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Enums\ListingStatus;
use App\Mail\ListingExpiryMail;
use App\Models\AdCampaign;
use App\Models\Invoice;
use App\Models\Listing;
use App\Models\ListingPromotion;
use App\Models\ProductEvent;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use App\Models\WalletTransaction;
use App\Services\ListingLifecycle;
use App\Services\ListingSearchService;
use App\Support\AdSpot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class Sprint2MarketplaceTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function test_searches_views_and_calls_show_on_the_funnel_and_the_seller_chart(): void
    {
        [$owner, $listing] = $this->pair('Funnel');

        $this->get(route('search'))->assertOk();
        $this->get(route('listings.show', $listing))->assertOk();
        $this->post(route('listings.phone-click', $listing))->assertNoContent();

        $this->assertSame(1, ProductEvent::query()->where('name', 'search')->count());
        $this->assertSame(1, ProductEvent::query()->where('name', 'listing_view')->count());
        $this->assertSame(1, ProductEvent::query()->where('name', 'phone')->count());

        $this->actingAs($owner)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(__('messages.stats_last_days', ['seven' => 1, 'thirty' => 1]), false)
            ->assertSee(__('messages.stats_last_days', ['seven' => 0, 'thirty' => 0]), false);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)
            ->get(route('admin.funnel'))
            ->assertOk()
            ->assertSee(__('admin.funnel_search_to_view', ['rate' => 100]), false)
            ->assertSee(__('admin.funnel_hint'), false)
            ->assertSee(__('admin.nav_funnel'), false);
    }

    #[Test]
    public function test_banner_clicks_redirect_and_skip_the_buyer(): void
    {
        $buyer = User::factory()->create(['account_type' => AccountType::Company]);
        $campaign = AdCampaign::query()->create([
            'user_id' => $buyer->id,
            'name' => 'Click pack',
            'provider' => 'House',
            'spot' => AdSpot::HomeBelowSearch,
            'tracking_type' => AdCampaign::IMPRESSIONS,
            'link' => 'https://example.com/banner',
            'desktop_image_path' => 'campaigns/click.jpg',
            'impression_limit' => 10000,
            'impressions_served' => 10,
            'status' => AdCampaign::ACTIVE,
        ]);

        $this->get(route('ads.click', $campaign))->assertRedirect('https://example.com/banner');
        $this->assertSame(1, $campaign->refresh()->clicks);

        $this->actingAs($buyer)
            ->get(route('ads.click', $campaign))
            ->assertRedirect('https://example.com/banner');
        $this->assertSame(1, $campaign->refresh()->clicks);

        $this->actingAs($buyer)
            ->get(route('campaigns.index'))
            ->assertOk()
            ->assertSee(__('ads.clicks_exclude_owner'), false)
            ->assertSee('10%', false);
    }

    #[Test]
    public function test_the_first_visit_source_is_kept_on_the_user_and_the_first_car(): void
    {
        $email = 'utm-seller@example.com';
        $this->seedCode($email, '654321');

        $this->get('/?utm_source=facebook&utm_medium=cpc&utm_campaign=spring')
            ->assertSessionHas('acquisition.source', 'facebook');
        $this->get('/?utm_source=google')
            ->assertSessionHas('acquisition.source', 'facebook');

        $this->withSession([
            'login.email' => $email,
            'acquisition' => ['source' => 'facebook', 'medium' => 'cpc', 'campaign' => 'spring'],
        ])->post('/login/code', ['code' => '654321'])->assertRedirect();

        $user = User::query()->where('email', $email)->first();
        $this->assertSame('facebook', $user->utm_source);
        $this->assertSame('cpc', $user->utm_medium);
        $this->assertSame('spring', $user->utm_campaign);
        $this->assertSame(1, ProductEvent::query()->where('name', 'account_created')->count());

        $first = $this->draft($user, 'First');
        $first->publish();
        $second = $this->draft($user, 'Second');
        $second->publish();

        $this->assertSame('facebook', $first->fresh()->acquisition_source);
        $this->assertNull($second->fresh()->acquisition_source);

        $this->get(route('listings.show', $first->fresh()))
            ->assertOk()
            ->assertDontSee('utm_source', false)
            ->assertDontSee('cpc', false);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)
            ->get(route('admin.users.show', $user))
            ->assertOk()
            ->assertSee('facebook / cpc / spring', false);
    }

    #[Test]
    public function test_a_company_pays_for_a_bump_without_moving_the_end_date(): void
    {
        $owner = User::factory()->create([
            'account_type' => AccountType::Company,
            'wallet_balance_cents' => 1000,
        ]);
        $newer = $this->published($owner, 'Newer', now()->subDay());
        $bumped = $this->published($owner, 'Bumped', now()->subDays(3));
        $expires = now()->addMonths(3)->startOfSecond();
        $bumped->forceFill(['expires_at' => $expires])->save();
        ListingPromotion::query()->create([
            'listing_id' => $bumped->id,
            'user_id' => $owner->id,
            'plan_name' => 'Gold',
            'price_cents' => 500,
            'currency' => 'EUR',
            'duration_days' => 7,
            'border_color' => '#111111',
            'priority' => 1,
            'status' => ListingPromotion::ACTIVE,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDays(6),
        ]);

        $this->actingAs($owner)
            ->post(route('listings.bump', $bumped))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('success');

        $bumped->refresh();
        $this->assertTrue($bumped->published_at->greaterThan($newer->published_at));
        $this->assertSame($bumped->id, app(ListingSearchService::class)->search(Request::create('/search'))->first()->id);
        $this->assertSame($expires->getTimestamp(), $bumped->expires_at->getTimestamp());
        $this->assertSame(900, $owner->fresh()->wallet_balance_cents);
        $this->assertSame(0, Invoice::query()->count());
        $this->assertDatabaseHas('wallet_transactions', [
            'user_id' => $owner->id,
            'reason' => WalletTransaction::BUMP,
            'amount_cents' => 100,
        ]);

        $this->actingAs($owner)
            ->get(route('spending.index'))
            ->assertOk()
            ->assertSee('Bumped');

        $owner->forceFill(['wallet_balance_cents' => 0])->save();
        $this->actingAs($owner)
            ->post(route('listings.bump', $newer))
            ->assertRedirect(route('wallet.show'));
        $this->assertSame(0, $owner->fresh()->wallet_balance_cents);

        $private = User::factory()->create(['account_type' => AccountType::Private]);
        $privateCar = $this->published($private, 'Private', now());
        $this->actingAs($private)
            ->post(route('listings.bump', $privateCar))
            ->assertRedirect(route('wallet.show'))
            ->assertSessionHas('error', __('messages.wallet_insufficient'));

        $private->forceFill(['wallet_balance_cents' => 100])->save();
        $this->actingAs($private)->post(route('listings.bump', $privateCar))->assertRedirect(route('dashboard'));
        $this->assertSame(0, $private->fresh()->wallet_balance_cents);
    }

    #[Test]
    public function test_an_ad_lasts_six_months_with_one_free_renewal_then_a_payment(): void
    {
        $owner = User::factory()->create([
            'account_type' => AccountType::Company,
            'wallet_balance_cents' => 2000,
        ]);
        $listing = $this->draft($owner, 'Clock');
        $listing->publish();
        $listing->refresh();

        $this->assertTrue($listing->expires_at->between(now()->addMonths(6)->subMinute(), now()->addMonths(6)->addMinute()));
        $this->assertFalse($listing->free_renewal_used);

        $end = now()->addDay()->startOfSecond();
        $listing->forceFill(['expires_at' => $end, 'expiry_warning_sent_at' => null])->save();

        Mail::fake();
        $this->artisan('listings:warn-expiry')->assertOk();
        Mail::assertSent(ListingExpiryMail::class, 1);
        $this->artisan('listings:warn-expiry')->assertOk();
        Mail::assertSent(ListingExpiryMail::class, 1);

        $this->actingAs($owner)->post(route('listings.renew', $listing))->assertRedirect(route('dashboard'));
        $listing->refresh();
        $this->assertTrue($listing->free_renewal_used);
        $this->assertSame($end->copy()->addMonths(6)->getTimestamp(), $listing->expires_at->getTimestamp());
        $this->assertSame(2000, $owner->fresh()->wallet_balance_cents);

        $this->actingAs($owner)->post(route('listings.renew', $listing))->assertRedirect(route('dashboard'));
        $listing->refresh();
        $this->assertSame(1500, $owner->fresh()->wallet_balance_cents);
        $this->assertSame(0, Invoice::query()->count());
        $this->assertDatabaseHas('wallet_transactions', [
            'reason' => WalletTransaction::LISTING_RENEWAL,
            'amount_cents' => 500,
        ]);

        $private = User::factory()->create();
        $ended = $this->published($private, 'Ended', now()->subDays(3));
        $ended->forceFill([
            'expires_at' => now()->subDay(),
            'free_renewal_used' => true,
            'status' => ListingStatus::Archived,
            'archived_at' => now(),
        ])->save();

        $this->actingAs($private)
            ->post(route('listings.unarchive', $ended))
            ->assertSessionHas('error', __('messages.listing_expired'));
        $this->assertSame(ListingStatus::Archived, $ended->fresh()->status);

        $this->actingAs($private)
            ->post(route('listings.renew', $ended))
            ->assertSessionHas('error', __('messages.wallet_insufficient'));

        $hidden = $this->published($private, 'Hidden', now());
        $hidden->forceFill(['expires_at' => now()->subHour()])->save();
        $auction = $this->published($private, 'StillBidding', now()->subDays(10));
        $auction->forceFill([
            'pricing_type' => 'auction',
            'auction_start_price' => 1000,
            'auction_ends_at' => now()->addDays(3),
            'expires_at' => now()->subDay(),
            'published_at' => now()->subDays(10),
        ])->save();

        $this->get(route('search'))->assertOk();
        $ids = app(ListingSearchService::class)->search(Request::create('/search'))->pluck('id');
        $this->assertTrue($ids->contains($auction->id));
        $this->assertFalse($ids->contains($hidden->id));

        $legacy = $this->published($private, 'Legacy', now()->subYear());
        $legacy->forceFill(['expires_at' => null])->save();
        $before = $legacy->published_at->getTimestamp();
        app(ListingLifecycle::class)->grantExistingPublishedAds();
        $legacy->refresh();
        $this->assertTrue($legacy->expires_at->greaterThan(now()->addMonths(5)));
        $this->assertSame($before, $legacy->published_at->getTimestamp());
        $kept = $legacy->expires_at->getTimestamp();
        app(ListingLifecycle::class)->grantExistingPublishedAds();
        $this->assertSame($kept, $legacy->fresh()->expires_at->getTimestamp());
    }

    #[Test]
    public function test_the_app_lists_recent_counts_and_a_paid_bump(): void
    {
        $owner = User::factory()->create([
            'account_type' => AccountType::Company,
            'wallet_balance_cents' => 1000,
        ]);
        $listing = $this->published($owner, 'AppCar', now()->subDays(4));
        $listing->forceFill(['expires_at' => now()->addMonths(2)])->save();

        Sanctum::actingAs($owner);
        $this->getJson('/api/app/my/listings')
            ->assertOk()
            ->assertJsonPath('data.0.views_7', 0)
            ->assertJsonPath('data.0.views_30', 0)
            ->assertJsonPath('data.0.phone_7', 0)
            ->assertJsonPath('data.0.messages_7', 0)
            ->assertJsonPath('data.0.can_bump', true)
            ->assertJsonPath('data.0.can_renew_free', true);

        $this->postJson('/api/app/my/listings/'.$listing->id.'/bump')
            ->assertOk()
            ->assertJsonPath('balance_cents', 900);

        $this->assertSame(100, WalletTransaction::query()->where('reason', WalletTransaction::BUMP)->value('amount_cents'));
        $this->assertTrue($listing->fresh()->published_at->greaterThan(now()->subMinute()));
        $this->assertTrue($listing->fresh()->expires_at->greaterThan(now()->addMonths(1)));
    }

    #[Test]
    public function test_admin_can_change_the_bump_and_renewal_prices(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->put(route('admin.listing-prices.update'), ['bump' => '2.50', 'renewal' => '8'])
            ->assertRedirect(route('admin.listing-prices.edit'));

        $life = app(ListingLifecycle::class);
        $this->assertSame(250, $life->bumpPriceCents());
        $this->assertSame(800, $life->renewalPriceCents());
    }

    /** @return array{0: User, 1: Listing} */
    private function pair(string $name): array
    {
        $owner = User::factory()->create();

        return [$owner, $this->published($owner, $name, now())];
    }

    private function published(User $owner, string $name, $publishedAt): Listing
    {
        return $this->make($owner, $name, [
            'status' => ListingStatus::Published,
            'published_at' => $publishedAt,
        ]);
    }

    private function draft(User $owner, string $name): Listing
    {
        return $this->make($owner, $name, [
            'status' => ListingStatus::Draft,
            'published_at' => null,
        ]);
    }

    /** @param  array<string, mixed>  $extra */
    private function make(User $owner, string $name, array $extra): Listing
    {
        $brand = VehicleBrand::query()->create([
            'name' => $name,
            'slug' => str($name)->lower().'-'.str()->lower(str()->random(4)),
        ]);
        $model = VehicleModel::query()->create([
            'brand_id' => $brand->id,
            'name' => $name,
            'slug' => str($name)->lower().'-model-'.str()->lower(str()->random(4)),
        ]);

        return Listing::query()->create([
            'user_id' => $owner->id,
            'brand_id' => $brand->id,
            'model_id' => $model->id,
            'title' => $name,
            'slug' => str($name)->lower().'-'.str()->lower(str()->random(6)),
            'price' => 9000,
            'currency' => 'EUR',
            'year' => 2020,
            ...$extra,
        ]);
    }

    private function seedCode(string $email, string $code): void
    {
        Cache::put('email-login:'.hash('sha256', $email), [
            'hash' => hash('sha256', $code),
            'attempts' => 0,
            'expires' => now()->addMinutes(10)->getTimestamp(),
        ], now()->addMinutes(10));
    }
}

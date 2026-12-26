<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Enums\ListingStatus;
use App\Models\Company;
use App\Models\FavoriteListing;
use App\Models\Listing;
use App\Models\ListingPriceChange;
use App\Models\ListingPromotion;
use App\Models\PromotionPlan;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use App\Services\ListingChat;
use App\Services\NewListingsDigestService;
use App\Services\PriceDigestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Socialite\Facades\Socialite;
use Tests\TestCase;

class MarketplaceFixesTest extends TestCase
{
    use RefreshDatabase;

    private VehicleBrand $brand;

    private VehicleModel $model;

    protected function setUp(): void
    {
        parent::setUp();
        $this->brand = VehicleBrand::query()->create(['name' => 'Fixbrand', 'slug' => 'fixbrand']);
        $this->model = VehicleModel::query()->create(['brand_id' => $this->brand->id, 'name' => 'Fixmodel', 'slug' => 'fixmodel']);
    }

    public function test_trying_to_log_in_does_not_use_up_the_contact_form(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $last = $this->post(route('login.store'), []);
        }

        $last->assertStatus(429);
        $this->assertNotSame(429, $this->post(route('pages.contact.store'), [])->getStatusCode());
        $this->assertNotSame(429, $this->post(route('login.code'), [])->getStatusCode());

        for ($i = 0; $i < 6; $i++) {
            $last = $this->postJson('/api/app/login', []);
        }

        $last->assertStatus(429);
        $this->postJson('/api/app/login/email', [])->assertStatus(422);
    }

    public function test_a_dealer_can_ask_another_seller_about_a_car(): void
    {
        [$dealer] = $this->dealer('Buying dealer');
        $seller = User::factory()->create(['onboarding_completed_at' => now()]);
        $car = $this->car($seller);

        $id = $this->actingAs($dealer, 'sanctum')
            ->postJson('/api/app/listings/'.$car->id.'/messages', ['prompt' => 'interest'])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($seller, 'sanctum')
            ->postJson('/api/app/conversations/'.$id, ['body' => 'Still for sale.'])
            ->assertOk();

        $this->actingAs($dealer, 'sanctum')
            ->getJson('/api/app/conversations')
            ->assertOk()
            ->assertJsonPath('unread', 1)
            ->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('data.0.name', $seller->name);

        $this->actingAs($dealer)->get('/messages/'.$id)->assertOk()->assertSee('Still for sale.');
        $this->assertSame(0, app(ListingChat::class)->unreadCount($dealer));
    }

    public function test_cars_without_a_mileage_come_after_the_known_ones(): void
    {
        $seller = User::factory()->create();
        $unknown = $this->car($seller, ['mileage' => null]);
        $high = $this->car($seller, ['mileage' => 200000]);
        $low = $this->car($seller, ['mileage' => 1000]);
        $twin = $this->car($seller, ['mileage' => 1000]);

        $ids = $this->getJson('/api/app/listings?sort=mileage_asc')->assertOk()->json('data.*.id');

        $this->assertSame([$twin->id, $low->id, $high->id, $unknown->id], $ids);
    }

    public function test_a_boost_is_not_sold_for_an_expired_ad(): void
    {
        $owner = User::factory()->create(['onboarding_completed_at' => now(), 'wallet_balance_cents' => 5000]);
        $car = $this->car($owner, ['expires_at' => now()->subDay()]);
        $plan = PromotionPlan::query()->create([
            'name' => 'Gold', 'price_cents' => 900, 'currency' => 'EUR', 'duration_days' => 7,
            'border_color' => '#D4AF37', 'priority' => 1, 'is_active' => true,
        ]);

        $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertDontSee(route('listings.promote', $car), false);
        $this->actingAs($owner)->post(route('listings.promote', $car), ['promotion_plan_id' => $plan->id, 'plan_id' => $plan->id]);
        $this->assertSame(0, ListingPromotion::query()->count());
        $this->assertSame(5000, (int) $owner->fresh()->wallet_balance_cents);

        $car->forceFill(['expires_at' => now()->addMonth()])->save();
        $this->actingAs($owner)->get(route('dashboard'))->assertSee(route('listings.promote', $car), false);
    }

    public function test_a_second_auction_sends_its_own_emails(): void
    {
        $owner = User::factory()->create(['onboarding_completed_at' => now()]);
        $car = $this->car($owner, [
            'auction_ending_notified_at' => now()->subMonth(),
            'auction_closed_notified_at' => now()->subMonth(),
        ]);

        $this->actingAs($owner)->put(route('listings.update', $car), [
            ...$this->requiredAdFacts(),
            'brand_id' => $this->brand->id,
            'model_id' => $this->model->id,
            'price' => 9000,
            'year' => 2020,
            'currency' => 'EUR',
            'pricing_type' => 'auction',
            'location_type' => 'abroad',
            'country_code' => 'DE',
            'condition' => 'used',
        ])->assertSessionHasNoErrors();

        $car->refresh();
        $this->assertTrue($car->auction_ends_at->isFuture());
        $this->assertNull($car->auction_ending_notified_at);
        $this->assertNull($car->auction_closed_notified_at);
    }

    public function test_a_visitor_can_change_the_language_back_after_accepting_cookies(): void
    {
        $this->withSession(['locale' => 'en'])
            ->withCookie(config('cookies.consent_cookie'), $this->allCookies())
            ->get(route('locale.switch', 'bg'))
            ->assertSessionHas('locale', 'bg')
            ->assertCookie('locale', 'bg');
    }

    public function test_the_digests_name_only_new_cars_that_are_for_sale(): void
    {
        $seller = User::factory()->create();
        $yesterday = now('Europe/Sofia')->subDay()->setTime(12, 0)->utc();
        $new = $this->car($seller, ['published_at' => $yesterday, 'first_published_at' => $yesterday]);
        $bumped = $this->car($seller, ['published_at' => $yesterday, 'first_published_at' => now()->subMonths(2)]);
        $sold = $this->car($seller, ['status' => ListingStatus::Sold]);

        foreach ([$new, $sold] as $car) {
            ListingPriceChange::query()->create(['listing_id' => $car->id, 'old_price' => 11000, 'new_price' => 10000])
                ->forceFill(['created_at' => $yesterday])->save();
        }

        $this->assertSame([$new->id], app(NewListingsDigestService::class)->listingsForDay()->pluck('id')->all());
        $this->assertSame([$new->id], app(PriceDigestService::class)->changesForDay()->pluck('listing_id')->all());
    }

    public function test_closing_the_google_window_returns_to_the_login_page(): void
    {
        Socialite::shouldReceive('driver->user')->andThrow(new \RuntimeException('no code'));

        $this->get(route('auth.callback', 'google').'?error=access_denied')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
    }

    public function test_favorites_leave_out_the_cars_of_suspended_sellers(): void
    {
        [$owner, $company] = $this->dealer('Suspended dealer');
        $car = $this->car($owner, ['company_id' => $company->id, 'title' => 'Hidden car']);
        $company->forceFill(['suspended_at' => now()])->save();
        $buyer = User::factory()->create(['onboarding_completed_at' => now()]);
        FavoriteListing::query()->create(['user_id' => $buyer->id, 'listing_id' => $car->id]);

        $this->actingAs($buyer, 'sanctum')->getJson('/api/app/favorites')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($buyer)->get(route('favorites.index'))->assertOk()->assertDontSee($car->slug, false);
    }

    public function test_the_duplicate_vin_box_is_sent_with_the_ad_form(): void
    {
        $owner = User::factory()->create(['onboarding_completed_at' => now()]);
        $car = $this->car($owner);

        $html = $this->actingAs($owner)
            ->withSession(['vin_match' => ['url' => 'https://example.test/car', 'title' => 'Same VIN']])
            ->get(route('listings.edit', $car))
            ->assertOk()
            ->getContent();

        $page = new \DOMDocument;
        @$page->loadHTML($html);
        $path = new \DOMXPath($page);
        $box = $path->query('//input[@name="confirm_duplicate_vin"]')->item(0);

        $this->assertNotNull($box);
        $form = $box->getAttribute('form');
        $this->assertNotSame('', $form);
        $this->assertSame(1, $path->query('//form[@id="'.$form.'"][.//input[@name="vin"]]')->length);
    }

    public function test_an_expired_ad_stays_readable_but_takes_no_new_contact(): void
    {
        Mail::fake();
        $seller = User::factory()->create(['onboarding_completed_at' => now(), 'phone' => '+359888111222']);
        [$old, $new] = User::factory()->count(2)->create(['onboarding_completed_at' => now()])->all();
        $car = $this->car($seller);
        $api = '/api/app/listings/'.$car->id;
        FavoriteListing::query()->create(['user_id' => $new->id, 'listing_id' => $car->id]);
        $chat = $this->actingAs($old, 'sanctum')->postJson($api.'/messages', ['body' => 'Hello'])->assertCreated()->json('data.id');
        $this->actingAs($new, 'sanctum')->getJson($api)->assertJsonPath('data.expired', false)->assertJsonPath('data.seller.has_phone', true);

        $car->update(['expires_at' => now()->subDay()]);

        $this->actingAs($new)->get(route('listings.show', $car))->assertOk()
            ->assertSee(__('messages.ad_expired_notice'))
            ->assertSee('noindex')
            ->assertDontSee(route('listings.messages.start', $car))
            ->assertDontSee(route('listings.phone-click', $car));
        $this->actingAs($new)->get('/favorites')->assertOk()->assertSee(__('messages.ad_expired_label'));
        $this->actingAs($new)->post(route('listings.messages.start', $car), ['body' => 'Hello'])->assertSessionHasErrors('body');
        $this->actingAs($new)->post(route('listings.phone-click', $car))->assertNotFound();
        $this->actingAs($new)->post(route('listings.contact', $car), ['message' => 'Is it still for sale?'])->assertSessionHasErrors('message');

        $this->actingAs($new, 'sanctum')->getJson($api)->assertOk()
            ->assertJsonPath('data.expired', true)
            ->assertJsonPath('data.seller.has_phone', false);
        $this->actingAs($new, 'sanctum')->getJson('/api/app/favorites')->assertJsonPath('data.0.expired', true);
        $this->actingAs($new, 'sanctum')->postJson($api.'/messages', ['body' => 'Hello'])->assertStatus(422);
        $this->actingAs($new, 'sanctum')->postJson($api.'/phone')->assertStatus(422)->assertJsonPath('code', 'ad_expired');
        $this->actingAs($new, 'sanctum')->postJson($api.'/contact', ['message' => 'Is it still for sale?'])->assertStatus(422);
        Mail::assertNothingSent();

        // Someone who already wrote can go on.
        $this->actingAs($old)->get(route('listings.show', $car))->assertOk()->assertSee(route('messages.show', $chat));
        $this->actingAs($old, 'sanctum')->postJson('/api/app/conversations/'.$chat, ['body' => 'Still there?'])->assertOk();
        $this->actingAs($old, 'sanctum')->postJson($api.'/messages', ['body' => 'Hello again'])->assertCreated();
        $this->actingAs($seller)->get(route('listings.show', $car))->assertSee(__('messages.listing_expired'));
    }

    private function allCookies(): string
    {
        return json_encode(['v' => config('cookies.consent_version'), 'ts' => now()->toIso8601String(), 'functional' => true, 'analytics' => true, 'marketing' => true]);
    }

    /** @return array{0: User, 1: Company} */
    private function dealer(string $name): array
    {
        $owner = User::factory()->create(['account_type' => AccountType::Company, 'onboarding_completed_at' => now()]);
        $company = Company::query()->create(['user_id' => $owner->id, 'name' => $name, 'slug' => str($name)->slug()]);

        return [$owner, $company];
    }

    private function car(User $owner, array $values = []): Listing
    {
        $listing = new Listing;
        $listing->forceFill([
            'user_id' => $owner->id,
            'brand_id' => $this->brand->id,
            'model_id' => $this->model->id,
            'title' => 'Fix car',
            'slug' => 'fix-'.str()->lower(str()->random(8)),
            'status' => ListingStatus::Published,
            'price' => 10000,
            'pricing_type' => 'fixed',
            'currency' => 'EUR',
            'year' => 2020,
            'mileage' => 50000,
            'published_at' => now()->subHour(),
            'expires_at' => now()->addMonths(3),
            ...$values,
        ])->save();

        return $listing;
    }
}

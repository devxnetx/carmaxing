<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Enums\ListingStatus;
use App\Enums\SearchScope;
use App\Enums\TenderBidStatus;
use App\Enums\TenderStatus;
use App\Mail\TenderBidLeadsMail;
use App\Models\AdCampaign;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Listing;
use App\Models\Region;
use App\Models\Tender;
use App\Models\TenderBid;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use App\Services\AccountDeletion;
use App\Services\Ads\AdCampaignSelector;
use App\Services\AuctionNotifier;
use App\Services\CatalogCountService;
use App\Services\ListingBidService;
use App\Services\ListingChat;
use App\Services\ListingLifecycle;
use App\Services\PlatformSettings;
use App\Services\SearchFilterHelper;
use App\Services\Tenders\TenderBidService;
use App\Services\TenderSearchService;
use App\Support\ActingProfile;
use App\Support\AdSpot;
use App\Support\WalletAmounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

/** The faults from the code audit of 26 December 2026, tickets CAR-170 to CAR-196. */
class AuditFixesTest extends TestCase
{
    use RefreshDatabase;

    private VehicleBrand $brand;

    private VehicleModel $model;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->brand = VehicleBrand::query()->create(['name' => 'Fixbrand', 'slug' => 'fixbrand']);
        $this->model = VehicleModel::query()->create(['brand_id' => $this->brand->id, 'name' => 'Fixmodel', 'slug' => 'fixmodel', 'type' => 'model']);
    }

    public function test_the_cars_in_the_sitemap_open(): void
    {
        $car = $this->car(User::factory()->create());

        $this->get('/sitemap.xml')->assertOk()->assertSee('<loc>'.route('listings.show', $car).'</loc>', false);
        $this->get(route('listings.show', $car))->assertOk();
    }

    public function test_the_next_pages_of_a_brand_and_a_model_show_the_other_cars(): void
    {
        $seller = User::factory()->create();
        $cars = collect(range(0, 24))->map(fn (int $i) => $this->car($seller, ['published_at' => now()->subMinutes($i)]));

        foreach ([route('catalog.brand', 'fixbrand'), route('catalog.model', ['fixbrand', 'fixmodel'])] as $page) {
            $this->get($page)->assertOk()->assertSee($cars->first()->slug)->assertDontSee($cars->last()->slug);
            $this->get($page.'?page=2')->assertOk()
                ->assertSee($cars->last()->slug)
                ->assertDontSee($cars->first()->slug)
                ->assertSee('rel="canonical" href="'.$page.'?page=2"', false);
            $this->get($page.'?page=9')->assertRedirect($page.'?page=2');
        }
    }

    public function test_refusing_a_changed_banner_returns_only_the_unused_views(): void
    {
        $dealer = $this->dealer();
        $admin = User::factory()->admin()->create();
        $banner = fn (int $served) => AdCampaign::query()->create([
            'user_id' => $dealer->id, 'name' => 'Банер', 'provider' => 'Фирма', 'spot' => AdSpot::HomeBelowSearch->value,
            'tracking_type' => AdCampaign::IMPRESSIONS, 'link' => 'https://example.com/old', 'desktop_image_path' => 'a.jpg', 'mobile_image_path' => 'b.jpg',
            'impression_limit' => 1000, 'impressions_served' => $served, 'priority' => 1, 'price_cents' => 1000, 'currency' => 'EUR', 'status' => AdCampaign::ACTIVE,
        ]);
        $change = fn (AdCampaign $campaign) => $this->actingAs($dealer)->put(route('campaigns.update', $campaign), ['link' => 'https://example.com/new']);

        $running = $banner(750);
        $change($running)->assertRedirect(route('campaigns.index'));
        $this->actingAs($admin)->post(route('admin.campaigns.refuse', $running), ['reason' => 'Не'])->assertSessionHas('success');
        $this->assertSame(250, $dealer->fresh()->wallet_balance_cents);

        $finished = $banner(1000);
        $change($finished)->assertNotFound();
        $this->actingAs($dealer)->get(route('campaigns.index'))->assertOk()->assertDontSee(route('campaigns.edit', $finished));

        // An admin can still change a finished banner, and refusing it afterwards costs nothing.
        $finished->update(['status' => AdCampaign::REVIEW]);
        $this->actingAs($admin)->post(route('admin.campaigns.refuse', $finished), ['reason' => 'Не'])->assertSessionHas('success');
        $this->assertSame(AdCampaign::REFUSED, $finished->fresh()->status);
        $this->assertSame(250, $dealer->fresh()->wallet_balance_cents);
    }

    public function test_a_suspended_owner_or_company_blocks_the_staff_but_everyone_can_leave(): void
    {
        $owner = $this->dealer();
        $company = $owner->company;
        $staff = User::factory()->create(['onboarding_completed_at' => now()]);
        CompanyMember::query()->create(['company_id' => $company->id, 'user_id' => $staff->id, 'email' => $staff->email, 'status' => CompanyMember::ACCEPTED]);
        $car = $this->car($owner, ['company_id' => $company->id]);

        // Only the owner's account is suspended, not the company row.
        $owner->forceFill(['suspended_at' => now()])->save();
        $acting = [ActingProfile::SESSION_KEY => (string) $company->id];
        $this->actingAs($staff)->withSession($acting)->from('/')->post(route('listings.archive', $car))->assertSessionHasErrors('suspended');
        $this->assertSame(ListingStatus::Published, $car->fresh()->status);
        $this->withHeader(ActingProfile::HEADER, (string) $company->id);
        $this->actingAs($staff, 'sanctum')->postJson("/api/app/my/listings/{$car->id}/archive")->assertForbidden();
        $this->postJson('/api/app/profile/switch', ['profile' => 'personal'])->assertSuccessful();
        $this->withoutHeader(ActingProfile::HEADER);

        $owner->forceFill(['suspended_at' => null])->save();
        $company->forceFill(['suspended_at' => now()])->save();
        $this->actingAs($staff)->withSession($acting)->post(route('profile.switch'), ['profile' => 'personal'])->assertSessionHasNoErrors();
        $this->assertSame('personal', session(ActingProfile::SESSION_KEY));
        $this->actingAs($owner->fresh())->withSession([])->post(route('account.delete.code'))->assertSessionDoesntHaveErrors('suspended');
        $this->post(route('logout'))->assertSessionHasNoErrors();
        // Signing out goes back to the other account that is signed in on this browser.
        $this->assertNotSame($owner->id, auth('web')->id());
    }

    public function test_a_stopped_auction_sends_one_mail_and_a_suspended_seller_gets_none(): void
    {
        $auction = ['pricing_type' => 'auction', 'auction_start_price' => 1000, 'price' => 1000, 'auction_ends_at' => now()->addMinutes(40)];
        $stopped = $this->car(User::factory()->create(), $auction);
        $bidder = User::factory()->create();
        $stopped->bids()->create(['user_id' => $bidder->id, 'amount' => 1100]);
        $suspended = $this->car(User::factory()->create(), [...$auction, 'expires_at' => now()->addDays(3)]);
        $suspended->user->forceFill(['suspended_at' => now()])->save();

        $stopped->stopOpenAuction('Спряна');
        Mail::assertSentCount(1);

        $notifier = app(AuctionNotifier::class);
        $this->assertSame(0, $notifier->notifyEndingSoon());
        $this->travel(2)->hours();
        $this->assertSame(0, $notifier->notifyClosed());
        $this->assertSame(0, app(ListingLifecycle::class)->warnExpiring());
        Mail::assertSentCount(1);

        // The notices wait for the seller to come back.
        $suspended->user->forceFill(['suspended_at' => null])->save();
        $this->assertSame(1, $notifier->notifyClosed());
        $this->assertSame(1, app(ListingLifecycle::class)->warnExpiring());
    }

    public function test_nothing_of_a_suspended_dealer_stays_reachable(): void
    {
        app(PlatformSettings::class)->setTendersEnabled(true);
        $dealer = $this->dealer();
        $buyer = User::factory()->create(['onboarding_completed_at' => now()]);
        $car = $this->car($dealer, ['pricing_type' => 'auction', 'auction_start_price' => 1000, 'price' => 1000, 'auction_ends_at' => now()->addDay(), 'company_id' => $dealer->company->id]);
        $tender = $this->tender($dealer, ['bid_count' => 1]);
        AdCampaign::query()->create([
            'user_id' => $dealer->id, 'name' => 'Банер', 'provider' => 'Фирма', 'spot' => AdSpot::HomeBelowSearch->value,
            'tracking_type' => AdCampaign::IMPRESSIONS, 'link' => 'https://example.com', 'desktop_image_path' => 'a.jpg', 'mobile_image_path' => 'b.jpg',
            'impression_limit' => 1000, 'impressions_served' => 0, 'priority' => 1, 'price_cents' => 1000, 'currency' => 'EUR', 'status' => AdCampaign::ACTIVE,
        ]);
        $this->assertNotNull(app(AdCampaignSelector::class)->show(AdSpot::HomeBelowSearch));
        $this->getJson(route('listings.auction-state', $car))->assertOk();
        $this->getJson("/api/app/listings/{$car->id}/auction")->assertOk();
        $this->getJson(route('tenders.state', $tender))->assertOk();

        foreach ([$dealer->company, $dealer] as $suspended) {
            $suspended->forceFill(['suspended_at' => now()])->save();
            Cache::flush();

            $this->app->forgetInstance(AdCampaignSelector::class);
            $this->assertNull($this->app->make(AdCampaignSelector::class)->show(AdSpot::HomeBelowSearch));
            $this->getJson(route('listings.auction-state', $car))->assertNotFound();
            $this->getJson("/api/app/listings/{$car->id}/auction")->assertNotFound();
            $this->getJson(route('tenders.state', $tender))->assertNotFound();
            $this->assertSame([], app(CatalogCountService::class)->brandCounts(SearchScope::Auctions));
            $this->assertSame([], app(CatalogCountService::class)->modelCounts(SearchScope::Auctions));
            $this->get('/')->assertOk()->assertDontSee($tender->slug);

            $this->actingAs($buyer)->post(route('listings.contact', $car), ['message' => 'Здравейте, свободна ли е?'])->assertNotFound();
            $this->assertThrows(fn () => app(ListingChat::class)->start($buyer, $car->fresh(), 'Здравейте'), NotFoundHttpException::class);
            $this->assertThrows(fn () => app(ListingBidService::class)->place($car->fresh(), $buyer, 1200), ValidationException::class);
            auth()->logout();

            $suspended->forceFill(['suspended_at' => null])->save();
        }
    }

    public function test_the_next_bidder_leads_when_the_leader_deletes_the_account(): void
    {
        $dealer = $this->dealer();
        [$first, $second, $leader] = User::factory()->count(3)->create()->all();
        $bids = fn (Tender $tender) => collect([[$first, 1000], [$second, 1100], [$leader, 1200]])->map(fn (array $bid) => TenderBid::query()->create([
            'tender_id' => $tender->id, 'user_id' => $bid[0]->id, 'amount' => $bid[1],
            'status' => $bid[0]->is($leader) ? TenderBidStatus::Active : TenderBidStatus::Outbid,
        ]));
        $open = $this->tender($dealer, ['bid_count' => 3, 'current_high_bid_amount' => 1200]);
        $ended = $this->tender($dealer, ['bid_count' => 3, 'current_high_bid_amount' => 1200, 'status' => TenderStatus::Ended, 'ends_at' => now()->subHour()]);
        $bids($open);
        $bids($ended);

        app(AccountDeletion::class)->delete($leader);

        foreach ([$open->fresh(), $ended->fresh()] as $tender) {
            $this->assertSame(2, (int) $tender->bid_count);
            $this->assertSame(1100, (int) $tender->current_high_bid_amount);
            $this->assertSame($second->id, $tender->bids()->where('status', TenderBidStatus::Active)->sole()->user_id);
        }

        // Only the auction that still runs sends the "you lead" mail.
        Mail::assertSent(TenderBidLeadsMail::class, 1);
        Mail::assertSent(TenderBidLeadsMail::class, fn (TenderBidLeadsMail $mail) => $mail->hasTo($second->email));

        app(AccountDeletion::class)->delete($first);
        $this->assertSame(1, (int) $open->fresh()->bid_count);
        $this->assertSame(1100, (int) $open->fresh()->current_high_bid_amount);
    }

    public function test_cancelled_auctions_are_not_past_auctions_and_one_auction_has_one_winner(): void
    {
        app(PlatformSettings::class)->setTendersEnabled(true);
        $dealer = $this->dealer();
        $past = ['ends_at' => now()->subHour()];
        $ended = $this->tender($dealer, [...$past, 'status' => TenderStatus::Ended]);
        $cancelled = $this->tender($dealer, [...$past, 'status' => TenderStatus::Cancelled]);
        $this->assertSame([$ended->id], app(TenderSearchService::class)->search(Request::create('/', 'GET', ['tender_period' => 'past']))->pluck('id')->all());

        $bid = TenderBid::query()->create(['tender_id' => $ended->id, 'user_id' => User::factory()->create()->id, 'amount' => 1100, 'status' => TenderBidStatus::Active]);
        $this->actingAs($dealer);
        // The second click still holds the auction as it was before the first one.
        [$staleAuction, $staleBid] = [$ended->fresh(), $bid->fresh()];
        app(TenderBidService::class)->award($ended->fresh(), $bid->fresh());
        $this->assertThrows(fn () => app(TenderBidService::class)->award($staleAuction, $staleBid), ValidationException::class);
        $this->assertSame(TenderStatus::Awarded, $ended->fresh()->status);
        $this->assertSame(TenderStatus::Cancelled, $cancelled->fresh()->status);
    }

    public function test_the_history_reopens_the_same_kind_of_search(): void
    {
        app(PlatformSettings::class)->setTendersEnabled(true);
        $person = User::factory()->create(['onboarding_completed_at' => now()]);
        $this->actingAs($person)->get(route('search', ['year_from' => 2015]))->assertOk();
        $this->get(route('search.auctions', ['year_from' => 2015]))->assertOk();
        $this->get(route('search.auctions', ['year_from' => 2015]))->assertOk();

        $urls = $person->searchHistories()->orderBy('id')->get()->map(fn ($entry) => app(SearchFilterHelper::class)->searchUrlFromFilters($entry->filters))->all();
        $this->assertSame([route('search', ['year_from' => 2015]), route('search.auctions', ['year_from' => 2015])], $urls);

        $rows = $this->actingAs($person, 'sanctum')->getJson('/api/app/search-history')->assertOk()->json('data');
        $this->assertEqualsCanonicalizing(['year_from=2015', null], array_column($rows, 'query'));
    }

    public function test_the_auctions_tab_counts_only_running_auctions(): void
    {
        $seller = User::factory()->create();
        $auction = ['pricing_type' => 'auction', 'auction_start_price' => 1000, 'price' => 1000];
        $this->car($seller, [...$auction, 'auction_ends_at' => now()->addDay()]);
        $this->car($seller, [...$auction, 'auction_ends_at' => now()->subDay()]);
        $sold = $this->car($seller, [...$auction, 'auction_ends_at' => now()->addDay()]);
        $bid = $sold->bids()->create(['user_id' => User::factory()->create()->id, 'amount' => 1100]);
        $sold->forceFill(['accepted_bid_id' => $bid->id])->save();

        $this->assertSame(1, app(CatalogCountService::class)->publishedAuctionCount());
    }

    public function test_an_amount_is_always_euros_and_cents_have_their_own_field(): void
    {
        $dealer = $this->dealer();
        $this->assertSame([5000, 5000, 4990, 4990, null], array_map(fn ($amount) => WalletAmounts::parse($amount, $dealer), [50, '50', '49,90', 49.9, ['50']]));

        $quote = fn (string $query) => $this->actingAs($dealer, 'sanctum')->getJson('/api/app/wallet/quote?'.$query)->assertOk()->json();
        $this->assertEquals($quote('amount=50'), $quote('amount_cents=5000'));
        $this->assertEquals($quote('amount_cents=500000'), $this->json('GET', '/api/app/wallet/quote', ['amount' => 5000])->assertOk()->json());
    }

    public function test_a_series_and_a_model_together_find_both(): void
    {
        $seller = User::factory()->create();
        $make = fn (string $slug, string $type, ?int $parent = null) => VehicleModel::query()->create(['brand_id' => $this->brand->id, 'name' => $slug, 'slug' => $slug, 'type' => $type, 'parent_id' => $parent]);
        $series = $make('s1', 'series');
        $other = $make('s2', 'series');
        $inSeries = $this->car($seller, ['model_id' => $make('s1a', 'model', $series->id)->id]);
        $inOther = $this->car($seller, ['model_id' => $make('s2a', 'model', $other->id)->id]);
        $single = $this->car($seller);
        $this->car($seller, ['model_id' => $make('alone', 'model')->id]);

        $found = fn (array $query) => collect($this->getJson('/api/app/listings?'.http_build_query($query))->assertOk()->json('data'))->pluck('id')->sort()->values()->all();
        $this->assertSame([$inSeries->id, $single->id], $found(['series_ids' => [$series->id], 'model_ids' => [$this->model->id]]));
        $this->assertSame([$inSeries->id, $inOther->id], $found(['series_ids' => [$series->id, $other->id]]));
        $this->assertSame([$single->id], $found(['model_id' => $this->model->id]));

        // A list inside a list is skipped, not read as the number 1.
        $this->assertCount(4, $found(['model_ids' => [[7]], 'brand_ids' => [[7]]]));
        $this->get(route('search', ['model_ids' => [[7]], 'series_ids' => [$series->id, $other->id]]))->assertOk();
    }

    public function test_a_list_in_the_address_where_a_word_belongs_breaks_nothing(): void
    {
        app(PlatformSettings::class)->setTendersEnabled(true);
        $this->withoutMiddleware(ThrottleRequests::class);
        $dealer = $this->dealer();
        $this->car($dealer);
        $filters = ['q', 'city', 'region_id', 'brand_id', 'model_id', 'brand_ids', 'series_ids', 'features', 'year_from', 'price_to', 'mileage_from', 'engine_power_to', 'fuel_type', 'transmission', 'drivetrain', 'body_type', 'euro_standard', 'doors', 'seats', 'pricing_type', 'location_type', 'country_code', 'include_unpriced', 'price_negotiable', 'has_vin', 'sort', 'view', 'page', 'scope', 'tender_period'];
        $pages = [
            '/' => $filters,
            route('search') => $filters,
            route('search.auctions') => $filters,
            route('search.imports') => ['q', 'sort', 'view'],
            route('search.form') => $filters,
            route('dealers.index') => ['city', 'q', 'region_id', 'view'],
            route('company.show', $dealer->company) => ['sort', 'view', 'ad_number', 'page'],
            '/api/app/listings' => $filters,
            '/api/app/dealers' => ['city', 'q'],
            '/api/app/compare' => ['ids'],
            '/api/app/catalog/counts' => ['place', 'region_id'],
        ];

        $broken = [];

        foreach ($pages as $page => $keys) {
            foreach ($keys as $key) {
                $answer = $this->get($page.'?'.$key.'[]=x&'.$key.'[][]=y');

                if ($answer->getStatusCode() >= 500) {
                    $broken[] = $page.' '.$key.': '.$answer->exception?->getMessage().' '.$answer->exception?->getPrevious()?->getFile().' '.$answer->exception?->getFile().':'.$answer->exception?->getLine();
                }
            }
        }

        $this->assertSame([], $broken);

        $this->actingAs($dealer)->post(route('listings.store'), ['vin' => ['x'], 'action' => 'publish'])->assertRedirect();
        $this->actingAs($dealer, 'sanctum')->postJson('/api/app/my/listings', ['vin' => ['x'], 'action' => 'publish'])->assertUnprocessable();
    }

    // helpers

    /** @param  array<string, mixed>  $extra */
    private function car(User $seller, array $extra = []): Listing
    {
        return Listing::query()->create([
            'user_id' => $seller->id,
            'brand_id' => $this->brand->id,
            'model_id' => $this->model->id,
            'region_id' => Region::query()->firstOrCreate(['slug' => 'sofia'], ['name_bg' => 'София', 'name_en' => 'Sofia', 'sort_order' => 1])->id,
            'title' => 'Audit car',
            'slug' => 'audit-'.str()->lower(str()->random(10)),
            'status' => ListingStatus::Published,
            'price' => 12000,
            'year' => 2018,
            'published_at' => now(),
            'expires_at' => now()->addMonths(6),
            ...$extra,
        ]);
    }

    /** @param  array<string, mixed>  $extra */
    private function tender(User $dealer, array $extra = []): Tender
    {
        return Tender::query()->create([
            'user_id' => $dealer->id,
            'company_id' => $dealer->company->id,
            'brand_id' => $this->brand->id,
            'model_id' => $this->model->id,
            'region_id' => Region::query()->firstOrCreate(['slug' => 'sofia'], ['name_bg' => 'София', 'name_en' => 'Sofia', 'sort_order' => 1])->id,
            'year' => 2018,
            'city' => 'София',
            'duration_days' => 7,
            'status' => TenderStatus::Active,
            'starting_price' => 1000,
            'bid_increment' => 100,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDay(),
            ...$extra,
        ]);
    }

    private function dealer(int $balance = 0): User
    {
        $user = User::factory()->create([
            'account_type' => AccountType::Company,
            'onboarding_completed_at' => now(),
            'wallet_balance_cents' => $balance,
        ]);
        Company::query()->create(['user_id' => $user->id, 'name' => 'Къща '.$user->id, 'slug' => 'kashta-'.$user->id]);

        return $user->fresh();
    }
}

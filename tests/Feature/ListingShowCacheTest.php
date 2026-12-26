<?php

namespace Tests\Feature;

use App\Enums\ListingStatus;
use App\Models\Company;
use App\Models\Listing;
use App\Models\ListingPriceChange;
use App\Models\Region;
use App\Models\Role;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use App\Services\ListingChat;
use App\Services\ListingShowService;
use App\Services\MobileBg\MobileBgAdData;
use App\Services\MobileBg\MobileBgImporter;
use App\Support\PhoneNumber;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use Tests\TestCase;

class ListingShowCacheTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogSeeder::class);
        Cache::flush();
    }

    #[Test]
    public function test_logged_in_header_keeps_the_account_icon(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('header-account', false)
            ->assertSee('header-login', false)
            ->assertSee(__('messages.login'), false)
            ->assertDontSee(route('messages.index'), false);

        $this->actingAs(User::factory()->create())
            ->get(route('home'))
            ->assertOk()
            ->assertSee('header-account', false)
            ->assertSee('account-drawer', false)
            ->assertSee(__('messages.my_account'), false)
            ->assertDontSee('absolute right-0 z-50 mt-2 w-64', false)
            ->assertSee('avatar-initials', false)
            ->assertDontSee('dealer-logo h-9', false)
            ->assertSee(route('messages.index'), false)
            ->assertSee(route('favorites.index'), false)
            ->assertSee(route('compare.index'), false)
            ->assertDontSee('href="'.route('messages.index').'" class="flex items-center gap-2 px-4 py-2.5', false)
            ->assertDontSee('href="'.route('favorites.index').'" class="flex items-center gap-2 px-4 py-2.5', false)
            ->assertDontSee('href="'.route('compare.index').'" class="flex items-center gap-2 px-4 py-2.5', false)
            ->assertDontSee('header-login', false);
    }

    #[Test]
    public function test_listing_show_cache_is_invalidated_when_listing_is_updated(): void
    {
        $listing = $this->createListing(ListingStatus::Published, price: 10000);

        $this->assertSame(
            url('/avtomobil/'.$listing->slug.'-'.$listing->id),
            route('listings.show', $listing),
        );

        $this->get(route('listings.show', $listing))
            ->assertOk()
            ->assertSee('10,000')
            ->assertSee(__('messages.seller_message'))
            ->assertSee(__('messages.profile_nav'))
            ->assertSee(__('messages.new_listing'))
            ->assertSee('phone-nav-create', false)
            ->assertSee('listing-seller-bar', false)
            ->assertSee('position: fixed', false)
            ->assertSeeInOrder(['listing-seller-btn call', 'listing-seller-btn message'], false)
            ->assertSee('listing-mobile-only', false)
            ->assertSee('listing-gallery-slot', false)
            ->assertSee('order:2', false)
            ->assertSee('order:4', false)
            ->assertSee('order:6', false);
        $this->get('/listings/'.$listing->slug)->assertRedirect(route('listings.show', $listing));

        $listing->update(['price' => 15000]);

        $this->get(route('listings.show', $listing))->assertOk()->assertSee('15,000');
    }

    #[Test]
    public function test_listing_show_cache_is_invalidated_when_price_change_is_recorded(): void
    {
        $listing = $this->createListing(ListingStatus::Published, price: 12000);

        app(ListingShowService::class)->cachedShowData($listing);

        ListingPriceChange::query()->create([
            'listing_id' => $listing->id,
            'old_price' => 12000,
            'new_price' => 11500,
            'created_at' => now(),
        ]);

        $this->assertFalse(Cache::has('listing:show:'.$listing->id.':'.app()->getLocale()));
    }

    #[Test]
    public function test_user_panel_update_purges_listing_show_cache(): void
    {
        $owner = User::factory()->create();
        $listing = $this->createListing(ListingStatus::Published, $owner, price: 10000);

        $this->get(route('listings.show', $listing))->assertOk()->assertSee('10,000');

        $this->actingAs($owner)
            ->put(route('listings.update', $listing), $this->listingUpdatePayload($listing, 18500))
            ->assertRedirect(route('listings.show', $listing));

        $this->get(route('listings.show', $listing))->assertOk()->assertSee('18,500');
    }

    #[Test]
    public function test_admin_panel_update_purges_listing_show_cache(): void
    {
        Role::query()->firstOrCreate(['slug' => Role::ADMIN], ['name' => 'Administrator']);

        $admin = User::factory()->admin()->create();
        $listing = $this->createListing(ListingStatus::Published, price: 10000);

        $this->get(route('listings.show', $listing))->assertOk()->assertSee('10,000');

        $this->actingAs($admin)
            ->put(route('admin.listings.update', $listing), $this->listingUpdatePayload($listing, 22000))
            ->assertRedirect(route('admin.listings.edit', $listing));

        $this->get(route('listings.show', $listing))->assertOk()->assertSee('22,000');
    }

    #[Test]
    public function test_mobile_bg_import_purges_listing_show_cache(): void
    {
        $owner = User::factory()->create();
        $company = Company::query()->create([
            'user_id' => $owner->id,
            'name' => 'Import Dealer',
            'slug' => 'import-dealer',
            'region_id' => (int) Region::query()->value('id'),
            'city' => 'Sofia',
        ]);

        $brand = VehicleBrand::query()->firstOrFail();
        $model = $brand->models()->firstOrFail();

        $listing = Listing::query()->create([
            'user_id' => $owner->id,
            'company_id' => $company->id,
            'external_id' => 'mb-12345',
            'brand_id' => $brand->id,
            'model_id' => $model->id,
            'region_id' => $company->region_id,
            'city' => 'Sofia',
            'title' => 'Imported listing',
            'slug' => 'imported-listing-'.Str::lower(Str::random(8)),
            'status' => ListingStatus::Published,
            'price' => 14000,
            'year' => 2019,
            'published_at' => now(),
            'description' => 'Old import description',
        ]);

        $this->get(route('listings.show', $listing))->assertOk()->assertSee('Old import description');

        $ad = new MobileBgAdData(
            externalId: 'mb-12345',
            url: 'https://import-dealer.mobile.bg/obiava-12345',
            brandName: $brand->name,
            modelName: $model->name,
            price: 13500,
            year: 2019,
            description: 'Fresh mobile.bg description',
        );

        $method = new ReflectionMethod(MobileBgImporter::class, 'upsertListing');
        $method->setAccessible(true);
        $method->invoke(app(MobileBgImporter::class), $company, $ad, false);

        $this->get(route('listings.show', $listing))->assertOk()
            ->assertSee('Fresh mobile.bg description')
            ->assertSee('13,500');
    }

    #[Test]
    public function test_draft_listing_show_is_not_cached(): void
    {
        $owner = User::factory()->create();
        $listing = $this->createListing(ListingStatus::Draft, $owner, price: 8000);

        $this->actingAs($owner)
            ->get(route('listings.show', $listing))
            ->assertOk()
            ->assertSee('8,000');

        $this->assertFalse(Cache::has('listing:show:'.$listing->id.':'.app()->getLocale()));
    }

    /**
     * @return array<string, mixed>
     */
    private function listingUpdatePayload(Listing $listing, int $price): array
    {
        return [
            'brand_id' => $listing->brand_id,
            'model_id' => $listing->model_id,
            'price' => $price,
            'currency' => 'EUR',
            'year' => $listing->year,
            'location_type' => 'bg',
            'region_id' => $listing->region_id,
            'city' => $listing->city ?? 'Sofia',
            'description' => $listing->description,
        ];
    }

    #[Test]
    public function test_a_long_description_starts_collapsed(): void
    {
        $listing = $this->createListing(ListingStatus::Published);
        $sentence = 'Автомобилът е в отлично състояние. ';
        $listing->update([
            'description' => '<p>'.str_repeat($sentence, 40).'</p>',
        ]);

        $this->get(route('listings.show', $listing))
            ->assertOk()
            ->assertSee($sentence, false)
            ->assertSee(__('messages.read_more'), false)
            ->assertSee(__('messages.show_less'), false)
            ->assertSee('listing-description is-clamped', false);
    }

    #[Test]
    public function test_the_seller_phone_comes_only_after_a_click_and_message_needs_a_login(): void
    {
        $seller = User::factory()->create(['phone' => '+359888111222']);
        $listing = $this->createListing(ListingStatus::Published, $seller);
        $formatted = PhoneNumber::formatForDisplay('+359888111222');

        $this->get(route('listings.show', $listing))
            ->assertOk()
            ->assertSee('listing-seller-card', false)
            ->assertSee(__('messages.private_seller'), false)
            ->assertSee(number_format(1).' '.__('messages.listing_one'), false)
            ->assertDontSee(__('messages.visit_profile'), false)
            ->assertSee(__('messages.seller_message'))
            ->assertSee(__('messages.phone_call_hint'))
            ->assertSee(route('login', ['redirect' => route('listings.show', $listing)]), false)
            ->assertDontSee($formatted, false)
            ->assertDontSee('888111222', false);

        $this->actingAs(User::factory()->create())
            ->get(route('listings.show', $listing))
            ->assertOk()
            ->assertDontSee($formatted, false)
            ->assertDontSee('888111222', false)
            ->assertSee(ListingChat::prompts()['interest'], false)
            ->assertSee(ListingChat::prompts()['available'], false)
            ->assertSee(ListingChat::prompts()['price'], false);
    }

    #[Test]
    public function test_message_and_call_sit_under_the_price_and_above_the_seller_card(): void
    {
        $owner = User::factory()->create(['phone' => '+359888333444']);
        $company = Company::query()->create([
            'user_id' => $owner->id,
            'name' => 'Дилър Тест',
            'slug' => 'dilar-test',
            'region_id' => (int) Region::query()->value('id'),
            'city' => 'Sofia',
            'phone' => '+359888333444',
        ]);
        $listing = $this->createListing(ListingStatus::Published, $owner);
        $listing->update(['company_id' => $company->id]);

        $this->get(route('listings.show', $listing))
            ->assertOk()
            ->assertSee('Дилър Тест', false)
            ->assertSee(__('messages.visit_profile'), false)
            ->assertSee(route('company.show', $company), false)
            ->assertSee(number_format(1).' '.__('messages.listing_one'), false)
            ->assertSeeInOrder([
                'listing-buy-actions',
                __('messages.seller_message'),
                __('messages.phone_call_hint'),
                'listing-seller-card',
                __('messages.visit_profile'),
            ], false)
            ->assertDontSee(PhoneNumber::formatForDisplay('+359888333444'), false)
            ->assertDontSee('888333444', false);
    }

    private function createListing(ListingStatus $status, ?User $user = null, int $price = 10000): Listing
    {
        $user ??= User::factory()->create();
        $model = VehicleModel::query()->whereNotNull('brand_id')->firstOrFail();

        return Listing::query()->create([
            'user_id' => $user->id,
            'brand_id' => $model->brand_id,
            'model_id' => $model->id,
            'region_id' => (int) Region::query()->value('id'),
            'city' => 'Sofia',
            'title' => 'Test listing '.Str::random(4),
            'slug' => 'test-listing-'.Str::lower(Str::random(8)),
            'status' => $status,
            'price' => $price,
            'year' => 2020,
            'published_at' => $status === ListingStatus::Published ? now() : now()->subMonth(),
            'archived_at' => $status->isInactive() ? now() : null,
        ]);
    }
}

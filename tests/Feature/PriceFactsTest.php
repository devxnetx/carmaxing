<?php

namespace Tests\Feature;

use App\Enums\ListingStatus;
use App\Models\Company;
use App\Models\Listing;
use App\Models\ListingPriceChange;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Models\VehicleFeature;
use App\Models\VehicleModel;
use App\Services\MarketValueService;
use App\Support\Money;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PriceFactsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogSeeder::class);
        $this->withHeader('Accept-Language', 'bg');
    }

    #[Test]
    public function test_a_cheaper_car_shows_the_old_price_on_the_card_and_the_car_page(): void
    {
        $car = $this->car(['price' => 11500]);
        $this->change($car, 13000, 12000, 3);
        $this->change($car, 12000, 11500, 1);
        $was = __('messages.price_was', ['old' => '12,000', 'new' => '11,500']);

        $this->get(route('search'))->assertOk()->assertSee('price-change is-down', false)->assertSee($was);
        $this->get(route('listings.show', $car))
            ->assertOk()
            ->assertSee(__('messages.price_before', ['old' => '12,000']))
            ->assertSee(__('messages.price_history_title'))
            ->assertSee('13,000');

        $this->getJson('/api/app/listings')->assertJsonPath('data.0.price_change', ['old_price' => 12000, 'new_price' => 11500]);
        $this->getJson('/api/app/listings/'.$car->id)->assertJsonCount(2, 'data.price_history');
    }

    #[Test]
    public function test_a_dearer_car_shows_an_arrow_up_and_an_unchanged_one_shows_none(): void
    {
        $this->car();
        $this->get(route('search'))->assertOk()->assertDontSee('price-change is-', false);

        $car = $this->car(['price' => 11500]);
        $this->change($car, 11000, 11500, 1);
        $this->get(route('search'))->assertOk()->assertSee('price-change is-up', false);
    }

    #[Test]
    public function test_the_car_page_shows_each_fact_once(): void
    {
        $car = $this->car([
            'year' => 2017, 'mileage' => 123456, 'fuel_type' => 'diesel', 'transmission' => 'automatic', 'engine_power_hp' => 187,
            'engine_displacement_cc' => 1995, 'euro_standard' => 'euro6', 'color_exterior' => 'Тъмнозелен', 'drivetrain' => 'awd',
            'body_type' => 'wagon', 'doors' => 5,
        ]);

        $page = $this->get(route('listings.show', $car))->assertOk()->getContent();

        preg_match_all('~<dt>(.*?)</dt>~', $page, $labels);
        $this->assertSame([], array_diff_assoc($labels[1], array_unique($labels[1])));
        foreach (['year', 'mileage', 'color', 'euro_standard', 'drivetrain', 'body_type', 'doors'] as $label) {
            $this->assertContains(__('messages.'.$label), $labels[1]);
        }
        $this->assertNotContains(__('messages.location'), $labels[1]);
    }

    #[Test]
    public function test_an_auction_shows_no_price_history(): void
    {
        $car = $this->car(['price' => 9000, 'pricing_type' => 'auction', 'auction_start_price' => 9000, 'auction_ends_at' => now()->addDays(3)]);
        $this->change($car, 12000, 9000, 1);

        $this->get(route('search'))->assertOk()->assertDontSee('price-change is-', false);
        $this->get(route('listings.show', $car))
            ->assertOk()
            ->assertDontSee(__('messages.price_history_title'))
            ->assertDontSee('12,000');
        $this->getJson('/api/app/listings/'.$car->id)
            ->assertJsonPath('data.price_history', [])
            ->assertJsonPath('data.price_change', null);
    }

    #[Test]
    public function test_vat_is_shown_only_when_the_seller_has_said_so(): void
    {
        $car = $this->car();
        $this->get(route('search'))->assertOk()->assertDontSee(__('messages.price_vat_included'));
        $this->getJson('/api/app/listings')->assertJsonPath('data.0.price_includes_vat', false);

        $car->features()->attach(VehicleFeature::query()->where('slug', VehicleFeature::WITH_VAT)->value('id'));
        $this->get(route('search'))->assertOk()->assertSee(__('messages.price_vat_short'));
        $this->get(route('listings.show', $car))->assertOk()->assertSee(__('messages.price_vat_included'));
        $this->getJson('/api/app/listings')->assertJsonPath('data.0.price_includes_vat', true);
    }

    #[Test]
    public function test_the_card_and_the_car_page_say_dealer_or_private_seller(): void
    {
        $private = $this->car();
        $this->get(route('search'))->assertOk()->assertSee(__('messages.private_seller'));
        $this->getJson('/api/app/listings')->assertJsonPath('data.0.seller.type', 'private');
        $this->get(route('listings.show', $private))->assertOk()->assertDontSee(__('messages.dealer_seller').' ·');

        $owner = User::factory()->create();
        $company = Company::query()->create(['user_id' => $owner->id, 'name' => 'Sofia Motors', 'slug' => 'sofia-motors']);
        $car = $this->car(['user_id' => $owner->id, 'company_id' => $company->id, 'published_at' => now()->addSecond()]);

        $this->get(route('search'))->assertOk()->assertSee(__('messages.dealer_seller').' · Sofia Motors');
        $this->get(route('listings.show', $car))->assertOk()->assertSee(__('messages.dealer_seller').' ·');
        $this->getJson('/api/app/listings')
            ->assertJsonPath('data.0.seller', ['type' => 'company', 'id' => $company->id, 'name' => 'Sofia Motors', 'is_verified' => false]);
        $this->getJson('/api/app/listings/'.$car->id)->assertJsonStructure(['data' => ['seller' => ['type', 'is_verified', 'phone', 'listings_count']]]);
    }

    #[Test]
    public function test_only_changes_between_two_fixed_prices_are_recorded(): void
    {
        $car = $this->car(['price' => 9000, 'pricing_type' => 'auction', 'auction_start_price' => 9000]);
        $before = ListingPriceChange::priceBefore($car);
        $car->update(['pricing_type' => 'fixed', 'price' => 12000]);
        ListingPriceChange::record($car, $before);
        $this->assertSame(0, $car->priceChanges()->count());

        $before = ListingPriceChange::priceBefore($car);
        $car->update(['price' => 11000]);
        ListingPriceChange::record($car, $before);
        $this->assertSame([[12000, 11000]], $car->priceChanges()->get()->map(fn ($change) => [$change->old_price, $change->new_price])->all());
    }

    #[Test]
    public function test_old_prices_in_other_currencies_become_euro(): void
    {
        $leva = $this->car(['price' => 19558, 'currency' => 'BGN']);
        $this->change($leva, 39117, 19558, 1);
        $dollars = $this->car(['price' => 21408, 'currency' => 'USD', 'pricing_type' => 'auction', 'auction_start_price' => 10704]);
        $unknown = $this->car(['price' => 9000, 'currency' => 'CHF']);
        $euro = $this->car(['price' => 15000]);
        $touched = $leva->fresh()->updated_at;

        (require database_path('migrations/2026_12_26_140000_keep_ad_prices_in_euro.php'))->up();

        $this->assertSame(10000, $leva->refresh()->price);
        $this->assertEquals($touched, $leva->updated_at);
        $this->assertSame([20000, 10000], [$leva->priceChanges()->first()->old_price, $leva->priceChanges()->first()->new_price]);
        $this->assertSame([20000, 10000], [$dollars->refresh()->price, $dollars->auction_start_price]);
        $this->assertTrue($unknown->refresh()->price_on_request);
        $this->assertSame(15000, $euro->refresh()->price);
        $this->assertSame(0, Listing::query()->where('currency', '!=', 'EUR')->count());
        $this->getJson('/api/app/listings?sort=price_asc')->assertJsonPath('data.0.id', $leva->id)->assertJsonPath('data.1.id', $euro->id);
    }

    #[Test]
    public function test_auctions_and_cars_without_a_price_stay_out_of_the_estimate(): void
    {
        foreach ([10000, 11000, 12000] as $price) {
            $this->car(['price' => $price]);
        }
        $this->car(['price' => 100, 'pricing_type' => 'auction', 'auction_ends_at' => now()->addDay()]);
        $this->car(['price' => 500, 'pricing_type' => 'negotiable']);

        $estimate = app(MarketValueService::class)->estimate($this->car(['price' => 9000]));

        $this->assertSame(['average' => 11000, 'delta' => 2000, 'sample_size' => 3], $estimate);
    }

    #[Test]
    public function test_an_imported_price_is_kept_in_euro(): void
    {
        $this->assertSame(10000, Money::wholeEuros(19558, 'BGN'));
        $this->assertSame(10000, Money::wholeEuros(10000, 'EUR'));
        $this->assertNull(Money::wholeEuros(10000, 'USD'));
    }

    private function change(Listing $car, int $old, int $new, int $daysAgo): void
    {
        ListingPriceChange::query()->create([
            'listing_id' => $car->id, 'old_price' => $old, 'new_price' => $new, 'created_at' => now()->subDays($daysAgo),
        ]);
    }

    /** @param  array<string, mixed>  $data */
    private function car(array $data = []): Listing
    {
        $brand = VehicleBrand::query()->firstOrFail();

        return Listing::query()->create([
            'user_id' => User::factory()->create()->id, 'brand_id' => $brand->id,
            'model_id' => VehicleModel::query()->where('brand_id', $brand->id)->where('type', 'model')->firstOrFail()->id,
            'price' => 10000, 'currency' => 'EUR', 'year' => 2020, 'mileage' => 90000,
            'status' => ListingStatus::Published, 'published_at' => now(), 'expires_at' => now()->addMonth(), ...$data,
        ]);
    }
}

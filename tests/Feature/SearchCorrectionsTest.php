<?php

namespace Tests\Feature;

use App\Enums\ListingStatus;
use App\Models\Company;
use App\Models\Listing;
use App\Models\Region;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Models\VehicleFeature;
use App\Models\VehicleModel;
use App\Support\SearchSeoBuilder;
use App\Support\VehicleFeatures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SearchCorrectionsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function test_a_page_past_the_end_opens_the_last_page_with_the_same_filters(): void
    {
        foreach (range(1, 25) as $index) {
            $this->listing('Car '.$index);
        }

        $this->get(route('search', ['fuel_type' => ['diesel'], 'page' => 99]))
            ->assertRedirect(route('search', ['fuel_type' => ['diesel'], 'page' => 2]));
        $this->get(route('listings.newest', ['page' => 99]))
            ->assertRedirect(route('listings.newest', ['page' => 2]));
        $this->get(route('search', ['year_from' => 2030, 'page' => 3]))
            ->assertRedirect(route('search', ['year_from' => 2030, 'page' => 1]));
        $this->get(route('search', ['year_from' => 2030]))->assertOk();
    }

    #[Test]
    public function test_reversed_limits_find_the_same_cars(): void
    {
        $this->listing('Inside');

        foreach ([
            ['year_from' => 2020, 'year_to' => 2015],
            ['price_from' => 20000, 'price_to' => 5000],
        ] as $filters) {
            $this->getJson(route('search.count', $filters))->assertOk()->assertJsonPath('count', 1);
            $this->getJson('/api/app/listings?'.http_build_query($filters))->assertOk()->assertJsonPath('meta.total', 1);
        }

        $this->get(route('search.form', ['price_from' => 20000, 'price_to' => 5000]))
            ->assertOk()
            ->assertSee('5,000 – 20,000', false);
    }

    #[Test]
    public function test_history_names_a_search_by_its_filters_in_the_visitors_language(): void
    {
        $user = User::factory()->create(['locale' => 'bg']);

        $this->actingAs($user)->get(route('search', ['fuel_type' => ['diesel'], 'location_type' => 'bg']))->assertOk();
        $this->assertSame('Дизел', $user->searchHistories()->sole()->label);

        // An entry from before the names listed every filter.
        $user->searchHistories()->update(['label' => 'Търсене']);
        $this->get(route('search-history.index'))->assertOk()->assertSee('Дизел');

        $labels = app(SearchSeoBuilder::class);
        $this->assertSame('2015–2020 · до 100,000 км', $labels->labelForFilters([
            'year_from' => 2020, 'year_to' => 2015, 'mileage_to' => 100000,
        ]));
        $this->assertSame('в България', $labels->labelForFilters(['location_type' => 'bg']));

        app()->setLocale('en');
        $this->assertSame('Diesel', $labels->labelForFilters(['fuel_type' => ['diesel']]));
    }

    #[Test]
    public function test_feature_names_are_corrected_and_ads_keep_their_features(): void
    {
        VehicleFeatures::sync();
        $damaged = VehicleFeature::query()->where('slug', 'damaged')->sole();
        $tyres = VehicleFeature::query()->where('slug', 'traction-control')->sole();
        $damaged->update(['name_bg' => 'Бавария', 'name_en' => 'Damaged / import']);
        $tyres->update(['name_en' => 'Traction control']);
        $listing = $this->listing('Old ad');
        $listing->features()->sync([$damaged->id, $tyres->id]);

        (require database_path('migrations/2026_12_26_110000_correct_vehicle_features.php'))->up();

        $this->assertSame([$tyres->id], $listing->features()->pluck('vehicle_features.id')->all());
        $this->assertSame('Tyre pressure monitoring', $tyres->refresh()->name_en);
        $this->assertSame('documents', $damaged->refresh()->category->slug);
        $this->assertSame(79, DB::table('vehicle_features')->count());
    }

    #[Test]
    public function test_an_auction_card_says_what_the_countdown_is_for_and_prices_are_in_euro_only(): void
    {
        $this->listing('Auction car', [
            'pricing_type' => 'auction',
            'auction_ends_at' => now()->addDays(2)->addHours(3)->addMinutes(5),
        ]);

        $this->withHeader('Accept-Language', 'bg')
            ->get(route('search'))
            ->assertOk()
            ->assertSeeInOrder(['Търгът приключва след', '2 дни 3 ч'])
            ->assertSee('10,000 €')
            ->assertDontSee('лв');
    }

    #[Test]
    public function test_cars_without_a_price_come_last_and_a_price_limit_leaves_them_out(): void
    {
        $cheap = $this->listing('Cheap', ['price' => 3000]);
        $dear = $this->listing('Dear', ['price' => 30000, 'price_negotiable' => true]);
        $none = $this->listing('No price', ['price' => 0, 'price_on_request' => true, 'price_negotiable' => true, 'pricing_type' => 'negotiable']);
        $old = $this->listing('Old no price', ['price' => 0, 'price_on_request' => true, 'published_at' => now()->subDay()]);

        $ids = fn (array $filters) => collect($this->getJson('/api/app/listings?'.http_build_query($filters))->assertOk()->json('data'))->pluck('id')->all();

        $this->assertSame([$cheap->id, $dear->id, $none->id, $old->id], $ids(['sort' => 'price_asc']));
        $this->assertSame([$dear->id, $cheap->id, $none->id, $old->id], $ids(['sort' => 'price_desc']));

        $this->assertSame([$cheap->id], $ids(['price_to' => 10000]));
        $this->assertSame([$cheap->id], $ids(['price_from' => 1, 'price_to' => 10000]));
        $this->assertSame([$dear->id], $ids(['price_from' => 10000]));
        $this->assertSame([$cheap->id, $none->id, $old->id], $ids(['price_to' => 10000, 'include_unpriced' => 1, 'sort' => 'price_asc']));

        $this->assertSame([$none->id, $old->id], $ids(['pricing_type' => 'negotiable', 'price_to' => 10000]));
        $this->assertSame([$dear->id], $ids(['price_negotiable' => 1]));

        $this->get(route('search.form', ['price_to' => 10000, 'include_unpriced' => 1]))
            ->assertOk()
            ->assertSee(__('messages.search_include_unpriced'));
    }

    #[Test]
    public function test_an_empty_search_offers_wider_searches_that_have_cars(): void
    {
        [$sofia, $varna] = collect(['Sofia', 'Varna'])->map(fn ($name) => Region::query()->create(['name_bg' => $name, 'name_en' => $name, 'slug' => strtolower($name)]))->all();
        $this->listing('Varna diesel', ['region_id' => $varna->id, 'city' => 'Varna', 'country_code' => 'BG']);
        $this->listing('Sofia petrol', ['region_id' => $sofia->id, 'city' => 'Sofia', 'country_code' => 'BG', 'fuel_type' => 'petrol']);

        $filters = ['location_type' => 'bg', 'region_id' => $sofia->id, 'city' => 'Sofia', 'fuel_type' => ['diesel'], 'price_to' => 20000];

        $this->getJson('/api/app/listings?'.http_build_query($filters))
            ->assertOk()
            ->assertJsonPath('wider.*.key', ['place', 'fuel'])
            ->assertJsonPath('wider.0.count', 1);

        $this->get(route('search', $filters))
            ->assertOk()
            ->assertSee(__('messages.wider_place').' (1)')
            ->assertSee(e(route('search', ['location_type' => 'bg', 'fuel_type' => ['diesel'], 'price_to' => 20000])), false)
            ->assertSee(__('messages.wider_fuel').' (1)')
            ->assertDontSee(__('messages.wider_price'));

        $this->get(route('search', ['price_to' => 100]))->assertSee(__('messages.wider_price').' (2)');
        $this->getJson('/api/app/listings?fuel_type[]=diesel')->assertJsonMissingPath('wider');
    }

    #[Test]
    public function test_a_dealer_page_sorts_cars_without_a_price_last(): void
    {
        $company = Company::query()->create(['user_id' => User::factory()->create()->id, 'name' => 'Dealer', 'slug' => 'dealer']);
        $none = $this->listing('No price', ['company_id' => $company->id, 'price' => 0, 'price_on_request' => true]);
        $cheap = $this->listing('Cheap', ['company_id' => $company->id, 'price' => 3000]);

        $data = $this->getJson("/api/app/companies/{$company->id}?sort=price_asc")->assertOk()->json('listings.data');
        $this->assertSame([$cheap->id, $none->id], array_column($data, 'id'));
        $this->get(route('company.show', ['company' => $company, 'sort' => 'price_asc']))->assertOk();
    }

    /** @param  array<string, mixed>  $extra */
    private function listing(string $title, array $extra = []): Listing
    {
        $brand = VehicleBrand::query()->firstOrCreate(['slug' => 'bmw'], ['name' => 'BMW']);
        $model = VehicleModel::query()->firstOrCreate(['brand_id' => $brand->id, 'slug' => 'x3'], ['name' => 'X3']);

        return Listing::query()->create([
            'user_id' => User::factory()->create()->id,
            'title' => $title,
            'slug' => str($title)->slug(),
            'status' => ListingStatus::Published,
            'published_at' => now()->subHour(),
            'brand_id' => $brand->id,
            'model_id' => $model->id,
            'year' => 2018,
            'price' => 10000,
            'currency' => 'EUR',
            'fuel_type' => 'diesel',
            ...$extra,
        ]);
    }
}

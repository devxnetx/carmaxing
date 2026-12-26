<?php

namespace Tests\Feature;

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\Region;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Models\VehicleFeature;
use App\Models\VehicleModel;
use App\Support\CarColors;
use App\Support\VehicleFeatures;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PostingFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_fields_come_in_the_order_car_photos_features_price(): void
    {
        $this->seed(CatalogSeeder::class);

        $this->actingAs(User::factory()->create())->get(route('listings.create'))->assertOk()->assertSeeInOrder([
            'data-step="0"', 'name="vin"', 'name="brand_id"', 'name="year"', 'name="fuel_type"', 'name="modification_id"', 'name="transmission"',
            'data-step="1"', 'name="images[]"', 'name="color_exterior"', 'name="video_url"',
            'data-step="2"', 'name="features[]"', 'name="doors"', 'name="color_interior"',
            'data-step="3"', 'name="pricing_type"', 'name="price"', 'name="city"', 'name="description"', 'name="car_variant"',
        ], false);
    }

    public function test_a_refused_ad_opens_the_first_step_that_needs_something(): void
    {
        $this->seed(CatalogSeeder::class);
        $user = User::factory()->create();
        $model = VehicleModel::query()->firstOrFail();

        $this->actingAs($user)->from(route('listings.create'))->followingRedirects()->post(route('listings.store'), [
            'brand_id' => $model->brand_id,
            'model_id' => $model->id,
            'year' => 2018,
            'mileage' => 1000,
            'fuel_type' => 'diesel',
            'transmission' => 'manual',
            'location_type' => 'bg',
        ])->assertOk()->assertViewIs('listings.form')->assertSee('\u0022initialStep\u0022:1', false);
    }

    public function test_every_popular_feature_exists(): void
    {
        $this->seed(CatalogSeeder::class);

        $this->assertSame(
            count(VehicleFeatures::POPULAR),
            VehicleFeature::query()->whereIn('slug', VehicleFeatures::POPULAR)->count(),
        );
    }

    public function test_a_color_is_saved_in_one_language_and_shown_in_the_visitors(): void
    {
        app()->setLocale('en');
        $this->assertSame('Черен', CarColors::stored('black'));
        $this->assertSame('Black', CarColors::label('черен'));

        app()->setLocale('bg');
        $this->assertSame('Черен', CarColors::label('Black'));
        $this->assertSame('Перлен бял', CarColors::stored('Перлен бял'));
        $this->assertSame('Перлен бял', CarColors::label('Перлен бял'));
        $this->assertNull(CarColors::stored(null));
    }

    public function test_the_place_of_the_last_ad_is_filled_in(): void
    {
        $this->seed(CatalogSeeder::class);
        $region = Region::query()->where('slug', 'sofia-grad')->firstOrFail();
        $seller = User::factory()->create();
        $this->car(['user_id' => $seller->id, 'region_id' => $region->id, 'city' => 'София']);

        $this->actingAs($seller)->get(route('listings.create'))->assertOk()
            ->assertSee('value="'.$region->id.'::София" selected', false)
            ->assertSee(__('messages.form_city_from_last_ad'));

        $this->actingAs(User::factory()->create())->get(route('listings.create'))->assertOk()
            ->assertDontSee('::София" selected', false)
            ->assertDontSee(__('messages.form_city_from_last_ad'));

        Sanctum::actingAs($seller);
        $this->getJson('/api/app/my/ad-form')->assertOk()->assertJsonPath('data.location.city', 'София');
    }

    public function test_the_price_step_can_ask_what_similar_cars_cost(): void
    {
        $cars = collect([10000, 12000, 14000])->map(fn (int $price) => $this->car(['price' => $price]));
        $car = ['brand_id' => $cars[0]->brand_id, 'model_id' => $cars[0]->model_id, 'year' => 2018, 'mileage' => 100000];

        $this->getJson(route('listings.similar-price', $car))->assertRedirect();

        $this->actingAs(User::factory()->create());
        $this->getJson(route('listings.similar-price', $car))->assertOk()->assertJson(['data' => ['average' => 12000, 'sample_size' => 3]]);
        // The ad that is being edited doesn't count, and two cars are too few.
        $this->getJson(route('listings.similar-price', [...$car, 'except' => $cars[0]->id]))->assertOk()->assertJson(['data' => null]);
        $this->getJson(route('listings.similar-price', ['brand_id' => $car['brand_id']]))->assertOk()->assertJson(['data' => null]);
    }

    public function test_publishing_tells_the_browser_to_forget_the_unfinished_ad(): void
    {
        $this->seed(CatalogSeeder::class);
        $user = User::factory()->create();
        $model = VehicleModel::query()->firstOrFail();
        $region = Region::query()->where('slug', 'sofia-grad')->firstOrFail();

        $this->actingAs($user)->post(route('listings.store'), [
            ...$this->requiredAdFacts(),
            'brand_id' => $model->brand_id,
            'model_id' => $model->id,
            'year' => 2018,
            'price' => 15000,
            'currency' => 'EUR',
            'location_type' => 'bg',
            'city' => $region->id.'::София',
            'color_exterior' => 'black',
        ])->assertSessionHasNoErrors()->assertSessionHas('ad_draft_done', 'user-'.$user->id);

        $this->assertSame('Черен', Listing::query()->firstOrFail()->color_exterior);
    }

    private function car(array $values = []): Listing
    {
        $brand = VehicleBrand::query()->firstOrCreate(['slug' => 'form-brand'], ['name' => 'Formbrand']);
        $model = VehicleModel::query()->firstOrCreate(['slug' => 'form-model'], ['brand_id' => $brand->id, 'name' => 'Model']);

        return Listing::query()->create([
            'user_id' => User::factory()->create()->id,
            'brand_id' => $brand->id,
            'model_id' => $model->id,
            'title' => 'Car',
            'status' => ListingStatus::Published,
            'published_at' => now(),
            'expires_at' => now()->addYear(),
            'price' => 1000,
            'currency' => 'EUR',
            'year' => 2018,
            'mileage' => 100000,
            ...$values,
        ])->fresh();
    }
}

<?php

namespace Tests\Feature;

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Models\VehicleFeature;
use App\Models\VehicleModel;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompareTest extends TestCase
{
    use RefreshDatabase;

    public function test_different_values_are_marked_and_equal_or_missing_ones_are_not(): void
    {
        $this->seed(CatalogSeeder::class);
        $cars = [
            $this->ad(['price' => 9000, 'year' => 2018, 'doors' => 4, 'vin' => 'WAUZZZ8K9DA000001']),
            $this->ad(['price' => 9500, 'year' => 2018, 'vin' => 'WAUZZZ8K9DA000002']),
            $this->ad(['price' => 9000, 'year' => 2018, 'doors' => 4]),
        ];
        $feature = VehicleFeature::query()->firstOrFail();
        $cars[1]->features()->attach($feature);

        $response = $this->getJson('/api/app/compare?ids='.implode(',', array_map(fn ($car) => $car->id, $cars)))
            ->assertOk()
            ->assertJsonCount(3, 'data.cars');
        $rows = collect($response->json('data.sections'))->flatMap(fn ($section) => $section['rows'])->keyBy('label');

        $this->assertTrue($rows[__('messages.price')]['differs']);
        $this->assertFalse($rows[__('messages.year')]['differs']);
        $this->assertFalse($rows[__('messages.doors')]['differs']);
        $this->assertFalse($rows[__('messages.vin')]['differs']);
        $this->assertSame([false, true, false], $rows[$feature->name]['values']);
        $this->assertTrue($rows[$feature->name]['differs']);
        $this->assertFalse($rows->has(__('messages.battery_capacity')), 'A row without any value is left out');
    }

    public function test_a_sold_or_archived_car_stays_and_says_so(): void
    {
        $sold = $this->ad(['status' => ListingStatus::Sold]);
        $archived = $this->ad(['status' => ListingStatus::Archived]);
        $live = $this->ad();

        foreach ([$sold, $archived, $live] as $car) {
            $this->postJson(route('compare.add', $car))->assertOk();
        }

        $this->get(route('compare.index'))
            ->assertOk()
            ->assertSee(route('listings.show', $sold))
            ->assertSee(__('messages.compare_sold'))
            ->assertSee(__('messages.compare_unavailable'))
            ->assertSee(route('listings.show', $live));

        $this->getJson('/api/app/compare?ids='.$sold->id.','.$live->id)
            ->assertJsonPath('data.cars.0.unavailable', __('messages.compare_sold'))
            ->assertJsonPath('data.cars.1.unavailable', null);
    }

    public function test_drafts_and_ads_of_suspended_sellers_are_not_shown(): void
    {
        $draft = $this->ad(['status' => ListingStatus::Draft]);
        $suspended = $this->ad();
        $suspended->user->forceFill(['suspended_at' => now()])->save();

        $this->postJson(route('compare.add', $draft))->assertNotFound();
        $this->getJson('/api/app/compare?ids='.$draft->id.','.$suspended->id)->assertJsonCount(0, 'data.cars');
        $this->getJson('/api/app/compare')->assertOk()->assertJsonCount(0, 'data.cars');
    }

    public function test_the_fifth_car_replaces_the_first_and_a_deleted_ad_leaves_the_counter(): void
    {
        $cars = array_map(fn () => $this->ad(), range(1, 5));

        foreach (array_slice($cars, 0, 4) as $car) {
            $this->postJson(route('compare.add', $car))->assertJsonPath('replaced', false);
        }

        $this->postJson(route('compare.add', $cars[4]))
            ->assertJsonPath('replaced', true)
            ->assertJsonPath('message', __('messages.compare_replaced'))
            ->assertJsonPath('ids', array_map(fn ($car) => $car->id, array_slice($cars, 1)));

        $cars[4]->delete();
        $this->get(route('compare.index'))->assertOk();
        $this->getJson(route('compare.state'))->assertJsonPath('count', 3);
    }

    private function ad(array $values = []): Listing
    {
        $brand = VehicleBrand::query()->firstOrCreate(['slug' => 'compare-brand'], ['name' => 'Comparebrand']);
        $model = VehicleModel::query()->firstOrCreate(['slug' => 'compare-model'], ['brand_id' => $brand->id, 'name' => 'Model']);

        return Listing::query()->create([
            'user_id' => User::factory()->create()->id,
            'brand_id' => $brand->id,
            'model_id' => $model->id,
            'title' => 'Ad',
            'status' => ListingStatus::Published,
            'published_at' => now(),
            'expires_at' => now()->addYear(),
            'price' => 1000,
            'currency' => 'EUR',
            'year' => 2018,
            ...$values,
        ])->fresh();
    }
}

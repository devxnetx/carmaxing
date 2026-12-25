<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\Region;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use App\Support\ListingFields;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ListingFieldGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_ignores_values_of_the_wrong_kind(): void
    {
        $this->get('/search?q[]=a&city[]=a')->assertOk();
        $this->get('/search?pricing_type[]=auction&country_code[]=BG')->assertOk();
    }

    public function test_unknown_fuel_and_a_model_from_another_brand_are_refused(): void
    {
        $this->seed(CatalogSeeder::class);
        $user = User::factory()->create(['onboarding_completed_at' => now()]);
        $brand = VehicleBrand::query()->orderBy('id')->first();
        $otherBrand = VehicleBrand::query()->whereKeyNot($brand->id)->first();
        $foreignModel = VehicleModel::query()->where('brand_id', $otherBrand->id)->first();
        $ownModel = VehicleModel::query()->where('brand_id', $brand->id)->first();

        $this->actingAs($user)->post(route('listings.store'), [
            'brand_id' => $brand->id,
            'model_id' => $foreignModel->id,
            'fuel_type' => 'rocket',
            'price' => 1000,
            'currency' => 'EUR',
            'year' => 2020,
            'location_type' => 'bg',
            'region_id' => (int) Region::query()->value('id'),
            'city' => 'София',
        ])->assertSessionHasErrors(['fuel_type', 'model_id']);

        $this->assertTrue(ListingFields::modelMatchesBrand($ownModel->id, $brand->id));
        $this->assertFalse(ListingFields::modelMatchesBrand($foreignModel->id, $brand->id));

        Listing::query()->create([
            'user_id' => $user->id,
            'brand_id' => $brand->id,
            'model_id' => $ownModel->id,
            'title' => 'Old fuel',
            'slug' => 'old-fuel-guard',
            'status' => 'published',
            'price' => 1000,
            'year' => 2019,
            'fuel_type' => 'not-a-fuel',
            'published_at' => now(),
        ]);

        $migration = require base_path('database/migrations/2026_12_25_150000_clear_unknown_listing_values.php');
        $migration->up();

        $this->assertNull(Listing::query()->where('slug', 'old-fuel-guard')->value('fuel_type'));
    }
}

<?php

namespace Tests\Feature;

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdGapsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_seller_sees_the_advice_on_both_forms_and_a_buyer_does_not(): void
    {
        $this->seed(CatalogSeeder::class);
        $listing = $this->ad();
        $seller = $listing->user;
        $title = __('messages.ad_gaps_title');

        $this->get(route('listings.show', $listing))->assertOk()->assertDontSee($title);
        $this->actingAs($seller)->get(route('listings.create'))->assertOk()->assertSee($title);
        $this->actingAs($seller)->get(route('listings.edit', $listing))->assertOk()->assertSee($title);
    }

    private function ad(array $values = []): Listing
    {
        $brand = VehicleBrand::query()->firstOrCreate(['slug' => 'gaps-brand'], ['name' => 'Gapsbrand']);
        $model = VehicleModel::query()->firstOrCreate(['slug' => 'gaps-model'], ['brand_id' => $brand->id, 'name' => 'Model']);

        return Listing::query()->create([
            'user_id' => User::factory()->create()->id,
            'brand_id' => $brand->id,
            'model_id' => $model->id,
            'title' => 'Gaps',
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

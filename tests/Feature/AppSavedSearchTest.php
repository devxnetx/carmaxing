<?php

namespace Tests\Feature;

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppSavedSearchTest extends TestCase
{
    use RefreshDatabase;

    private User $buyer;

    private VehicleBrand $brand;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buyer = User::factory()->create(['onboarding_completed_at' => now()]);
        $this->brand = VehicleBrand::query()->create(['name' => 'Savebrand', 'slug' => 'savebrand']);
        $model = VehicleModel::query()->create(['brand_id' => $this->brand->id, 'name' => 'Savemodel', 'slug' => 'savemodel']);

        foreach ([1965 => 'diesel', 2020 => 'petrol'] as $year => $fuel) {
            (new Listing)->forceFill([
                'user_id' => User::factory()->create()->id, 'brand_id' => $this->brand->id, 'model_id' => $model->id,
                'title' => 'Car', 'slug' => 'car-'.$year, 'status' => ListingStatus::Published, 'price' => 9000, 'pricing_type' => 'fixed',
                'currency' => 'EUR', 'year' => $year, 'fuel_type' => $fuel, 'published_at' => now(), 'expires_at' => now()->addMonth(),
            ])->save();
        }

        $this->actingAs($this->buyer, 'sanctum');
    }

    public function test_a_search_is_saved_opened_and_deleted_in_the_app(): void
    {
        $query = 'brand_id='.$this->brand->id.'&year_to=1970';
        $row = $this->postJson('/api/app/saved-searches?'.$query.'&sort=newest&per_page=20')->assertCreated()
            ->assertJsonPath('data.last_match_count', 1)
            ->assertJsonPath('data.alert_enabled', true)
            ->json('data');

        $this->getJson('/api/app/saved-searches')->assertJsonPath('data.0.id', $row['id'])->assertJsonPath('data.0.query', $query);
        $this->getJson('/api/app/listings?'.$row['query'])->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.year', 1965);
        $this->actingAs($this->buyer)->get('/saved-searches')->assertOk()->assertSee($row['name']);

        $this->postJson("/api/app/saved-searches/{$row['id']}/toggle-alert")->assertJsonPath('data.alert_enabled', false);

        $this->actingAs(User::factory()->create(), 'sanctum');
        $this->deleteJson('/api/app/saved-searches/'.$row['id'])->assertNotFound();
        $this->actingAs($this->buyer, 'sanctum');
        $this->deleteJson('/api/app/saved-searches/'.$row['id'])->assertOk();
        $this->getJson('/api/app/saved-searches')->assertJsonCount(0, 'data');

        $this->postJson('/api/app/saved-searches?sort=newest&per_page=20')->assertStatus(422);
    }

    public function test_a_search_saved_on_the_website_opens_in_the_app_with_all_its_filters(): void
    {
        $this->actingAs($this->buyer)->post(route('saved-searches.store'), ['brand_ids' => [$this->brand->id], 'fuel_type' => ['petrol']])->assertSessionHas('success');
        $this->actingAs($this->buyer)->post(route('saved-searches.store'), ['scope' => 'auctions', 'brand_ids' => [$this->brand->id]])->assertSessionHas('success');

        $rows = collect($this->actingAs($this->buyer, 'sanctum')->getJson('/api/app/saved-searches')->json('data'));
        $this->getJson('/api/app/listings?'.$rows->firstWhere('query', '!=', null)['query'])
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.year', 2020);
        $this->assertStringContainsString('brand_ids', $rows->firstWhere('query', null)['web_url']);
    }

    public function test_searches_in_the_app_are_in_the_history_and_can_be_removed(): void
    {
        $this->getJson('/api/app/listings?home=1')->assertOk();
        $this->getJson('/api/app/listings?per_page=20&sort=newest')->assertOk();
        $this->getJson('/api/app/listings?year_from=2000&per_page=20')->assertOk();
        $this->getJson('/api/app/listings?year_from=2000&per_page=20&page=2')->assertOk();
        $this->getJson('/api/app/listings?year_from=2010')->assertOk();

        $rows = $this->getJson('/api/app/search-history')->assertJsonCount(2, 'data')->json('data');
        $this->assertStringContainsString('year_from=', $rows[0]['query']);
        $this->deleteJson('/api/app/search-history/'.$rows[0]['id'])->assertOk();
        $this->getJson('/api/app/search-history')->assertJsonCount(1, 'data');
        $this->deleteJson('/api/app/search-history')->assertOk();
        $this->getJson('/api/app/search-history')->assertJsonCount(0, 'data');
    }
}

<?php

namespace Tests\Unit;

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\Region;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Models\VehicleFeature;
use App\Models\VehicleModel;
use App\Services\ListingSearchService;
use App\Services\SearchMakeFilter;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tests\TestCase;

class ListingSearchServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_feature_filter_requires_all_selected_features(): void
    {
        $this->seed(CatalogSeeder::class);

        $featureA = VehicleFeature::query()->first();
        $featureB = VehicleFeature::query()->skip(1)->first();

        $listingA = $this->createPublishedListing([$featureA->id]);
        $listingB = $this->createPublishedListing([$featureA->id, $featureB->id]);

        $service = app(ListingSearchService::class);

        $singleFeature = $service->count(Request::create('/search', 'GET', [
            'features' => [$featureA->id],
        ]));

        $bothFeatures = $service->count(Request::create('/search', 'GET', [
            'features' => [$featureA->id, $featureB->id],
        ]));

        $this->assertSame(2, $singleFeature);
        $this->assertSame(1, $bothFeatures);
        $this->assertTrue($bothFeatures < $singleFeature);
    }

    public function test_make_filter_mixes_a_whole_brand_with_models_from_another(): void
    {
        $bmw = VehicleBrand::query()->create(['name' => 'BMW', 'slug' => 'bmw-mix']);
        $audi = VehicleBrand::query()->create(['name' => 'Audi', 'slug' => 'audi-mix']);
        $three = VehicleModel::query()->create(['brand_id' => $bmw->id, 'name' => '3 Series', 'slug' => 'bmw-3', 'type' => 'model']);
        $five = VehicleModel::query()->create(['brand_id' => $bmw->id, 'name' => '5 Series', 'slug' => 'bmw-5', 'type' => 'model']);
        $a4 = VehicleModel::query()->create(['brand_id' => $audi->id, 'name' => 'A4', 'slug' => 'audi-a4', 'type' => 'model']);
        $a6 = VehicleModel::query()->create(['brand_id' => $audi->id, 'name' => 'A6', 'slug' => 'audi-a6', 'type' => 'model']);

        $this->createPublishedListing([], $bmw->id, $three->id);
        $this->createPublishedListing([], $bmw->id, $five->id);
        $this->createPublishedListing([], $audi->id, $a4->id);
        $this->createPublishedListing([], $audi->id, $a6->id);

        $mixed = app(ListingSearchService::class)->count(Request::create('/search', 'GET', [
            'brand_ids' => [$bmw->id],
            'model_ids' => [$a4->id],
        ]));

        $legacy = app(ListingSearchService::class)->count(Request::create('/search', 'GET', [
            'brand_id' => $audi->id,
            'model_ids' => [$a4->id],
        ]));

        $this->assertSame(3, $mixed);
        $this->assertSame(1, $legacy);
        $this->assertSame('BMW · Audi A4', SearchMakeFilter::present([
            'brand_ids' => [$bmw->id],
            'model_ids' => [$a4->id],
        ])['summary']);
    }

    /** @param array<int> $featureIds */
    private function createPublishedListing(array $featureIds, ?int $brandId = null, ?int $modelId = null): Listing
    {
        $user = User::factory()->create();

        $regionId = Region::query()->value('id');

        $listing = Listing::query()->create([
            'user_id' => $user->id,
            'brand_id' => $brandId ?? $this->brandId(),
            'model_id' => $modelId ?? $this->modelId(),
            'region_id' => $regionId ? (int) $regionId : null,
            'title' => 'Test listing '.Str::random(4),
            'slug' => 'test-listing-'.Str::lower(Str::random(8)),
            'status' => ListingStatus::Published,
            'price' => 10000,
            'year' => 2020,
            'published_at' => now(),
        ]);

        $listing->features()->sync($featureIds);

        return $listing;
    }

    private function brandId(): int
    {
        return (int) VehicleBrand::query()->value('id');
    }

    private function modelId(): int
    {
        return (int) VehicleModel::query()->value('id');
    }

    private function regionId(): int
    {
        return (int) Region::query()->value('id');
    }
}

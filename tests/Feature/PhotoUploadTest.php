<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\ListingImage;
use App\Models\User;
use App\Models\VehicleModel;
use App\Services\ListingPersistenceService;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class PhotoUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_bad_photo_is_named_and_the_rest_of_the_ad_is_kept(): void
    {
        config(['images.max_pixels' => 100]);
        $this->seed(CatalogSeeder::class);
        $seller = User::factory()->create();
        $service = app(ListingPersistenceService::class);

        $listing = $service->persist(new Listing, $this->request([
            'description' => 'Остава си.',
        ], [
            $this->jpeg('small.jpg', 2, 2),
            $this->jpeg('big.jpg', 20, 20),
            UploadedFile::fake()->createWithContent('iphone.heic', "\x00\x00\x00\x18ftypheic\x00\x00\x00\x00"),
        ]), $seller);

        $listing->refresh();
        $this->assertSame('Остава си.', $listing->description);
        $this->assertCount(1, $listing->images);
        $this->assertCount(2, $service->photoErrors);
        $this->assertStringContainsString('big.jpg', $service->photoErrors[0]);
        $this->assertStringContainsString(__('messages.photo_too_large'), $service->photoErrors[0]);
        $this->assertStringContainsString('iphone.heic', $service->photoErrors[1]);
        $this->assertStringContainsString(__('messages.photo_format'), $service->photoErrors[1]);

        foreach (range(1, 19) as $index) {
            ListingImage::query()->create([
                'listing_id' => $listing->id,
                'path' => 'http://example.test/'.$index.'.jpg',
                'sort_order' => $index + 1,
            ]);
        }

        $again = app(ListingPersistenceService::class);
        $again->persist($listing->fresh(), $this->request([
            'description' => 'Остава си.',
        ], [
            $this->jpeg('extra.jpg', 2, 2),
        ]), $seller);

        $this->assertCount(20, $listing->fresh()->images);
        $this->assertStringContainsString('extra.jpg', $again->photoErrors[0]);
        $this->assertStringContainsString(__('messages.photo_limit'), $again->photoErrors[0]);
    }

    /** @param  array<string, mixed>  $extra */
    private function request(array $extra, array $images): Request
    {
        $model = VehicleModel::query()->whereNotNull('brand_id')->first();

        return Request::create('/listings', 'POST', array_merge([
            'brand_id' => (int) $model->brand_id,
            'model_id' => (int) $model->id,
            'currency' => 'EUR',
            'price' => 9000,
            'year' => 2018,
            'mileage' => 120000,
            'fuel_type' => 'diesel',
            'transmission' => 'manual',
            'location_type' => 'abroad',
            'country_code' => 'DE',
            'description' => '',
        ], $extra), [], ['images' => $images]);
    }

    private function jpeg(string $name, int $width, int $height): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        imagejpeg($image);
        $binary = ob_get_clean();
        imagedestroy($image);

        return UploadedFile::fake()->createWithContent($name, $binary);
    }
}

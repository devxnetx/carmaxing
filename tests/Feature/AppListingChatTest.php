<?php

namespace Tests\Feature;

use App\Models\Region;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use App\Support\LocationCatalog;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AppListingChatTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function test_a_user_can_publish_a_car_and_another_user_can_message_them(): void
    {
        $this->seed(CatalogSeeder::class);

        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $brand = VehicleBrand::query()->whereHas('models')->first();
        $model = VehicleModel::query()->where('brand_id', $brand->id)->first();
        $region = Region::query()->get()->first(fn (Region $region) => LocationCatalog::citiesForRegion($region) !== []);
        $city = LocationCatalog::citiesForRegion($region)[0];

        $created = $this->actingAs($seller, 'sanctum')
            ->postJson('/api/app/my/listings', [
                ...$this->requiredAdFacts(),
                'brand_id' => $brand->id,
                'model_id' => $model->id,
                'car_variant' => '2.0 TDI',
                'price' => 12000,
                'currency' => 'EUR',
                'year' => 2018,
                'mileage' => 140000,
                'location_type' => 'bg',
                'region_id' => $region->id,
                'city' => $city,
                'description' => 'Чиста кола',
                'condition' => 'used',
                'fuel_type' => 'diesel',
            ])
            ->assertCreated()
            ->assertJsonPath('data.price', 12000);

        $listingId = $created->json('data.id');

        $thread = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/app/listings/'.$listingId.'/messages', [
                'prompt' => 'interest',
            ])
            ->assertCreated()
            ->assertJsonPath('data.messages.0.body', 'Интересувам се от тази обява.')
            ->assertJsonPath('data.photo_url', fn ($url) => str_contains((string) $url, '/listings/'.$listingId.'/'));

        $conversationId = $thread->json('data.id');

        $this->actingAs($seller, 'sanctum')
            ->postJson('/api/app/conversations/'.$conversationId, [
                'body' => 'Да, налична е.',
            ])
            ->assertOk()
            ->assertJsonPath('data.body', 'Да, налична е.');

        $this->actingAs($buyer, 'sanctum')
            ->getJson('/api/app/conversations')
            ->assertOk()
            ->assertJsonPath('unread', 1)
            ->assertJsonPath('data.0.unread', true);

        $this->actingAs($buyer)
            ->get('/messages/'.$conversationId)
            ->assertOk()
            ->assertSee('Да, налична е.')
            ->assertSee('chat-inbox', false)
            ->assertSee('100dvh', false)
            ->assertSee('chat-attach', false)
            ->assertSee('data-chat-pending', false)
            ->assertDontSee('white-space: pre-wrap', false)
            ->assertDontSee('<footer', false);

        $this->actingAs($seller, 'sanctum')
            ->getJson('/api/app/my/listings/'.$listingId)
            ->assertOk()
            ->assertJsonPath('data.brand_id', $brand->id)
            ->assertJsonPath('data.description', 'Чиста кола');

        $this->actingAs($seller, 'sanctum')
            ->putJson('/api/app/my/listings/'.$listingId, [
                'brand_id' => $brand->id,
                'model_id' => $model->id,
                'price' => 11000,
                'mileage' => 140000,
                'fuel_type' => 'diesel',
                'transmission' => 'manual',
                'currency' => 'EUR',
                'year' => 2018,
                'location_type' => 'bg',
                'region_id' => $region->id,
                'city' => $city,
                'description' => '<p><strong>Чиста</strong> кола</p>',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'published');

        $this->actingAs($seller, 'sanctum')
            ->getJson('/api/app/listings/'.$listingId)
            ->assertOk()
            ->assertJsonPath('data.owned', true);

        $this->actingAs($buyer, 'sanctum')
            ->getJson('/api/app/listings/'.$listingId)
            ->assertOk()
            ->assertJsonPath('data.owned', false);

        $this->actingAs($seller, 'sanctum')
            ->postJson('/api/app/my/listings/'.$listingId.'/archive')
            ->assertOk()
            ->assertJsonPath('data.status', 'archived');

        $this->actingAs($seller, 'sanctum')
            ->postJson('/api/app/my/listings/'.$listingId.'/publish')
            ->assertOk()
            ->assertJsonPath('data.status', 'published');

        $this->actingAs($seller, 'sanctum')
            ->postJson('/api/app/my/listings/'.$listingId.'/sold')
            ->assertOk()
            ->assertJsonPath('data.status', 'sold');

        $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/app/conversations/'.$conversationId, [
                'body' => 'Още един въпрос',
            ])
            ->assertStatus(422);
    }
}

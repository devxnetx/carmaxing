<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Models\Company;
use App\Models\CompanyApiKey;
use App\Models\Listing;
use App\Models\ListingImage;
use App\Models\Region;
use App\Models\User;
use App\Models\VehicleModel;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ListingCreateTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_from_listings_create(): void
    {
        $response = $this->get('/listings/create');

        $response->assertRedirect();
    }

    public function test_authenticated_user_can_open_listing_create_form(): void
    {
        $this->seed(CatalogSeeder::class);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/listings/create');

        $response->assertOk();
        $response->assertSee(__('messages.new_listing'), false);
        $response->assertSee(__('messages.form_section_general'), false);
        $response->assertSee(__('messages.form_next'), false);
        $response->assertSee('name="brand_id"', false);
        $response->assertSee(__('messages.car_variant'), false);
        $response->assertSee('name="year"', false);
        $response->assertSee('name="mileage"', false);
        $response->assertSee('name="city"', false);
        $response->assertSee('location-switch', false);
        $response->assertSee('name="location_type" value="bg"', false);
        $response->assertSee(__('messages.location_abroad'), false);
        $response->assertSee('name="pricing_type"', false);
        $response->assertSee('value="negotiable"', false);
        $response->assertSee('value="auction"', false);
        $response->assertDontSee('name="price_on_request"', false);
        $response->assertDontSee('name="price_negotiable"', false);
        $response->assertSee('София', false);
        $response->assertSee('listingPhotos', false);
        $response->assertSee('richTextEditor', false);
        $response->assertSee('listingFormWizard', false);
        $response->assertSee('data-step="0"', false);
        $response->assertSee('data-step="1"', false);
        $response->assertSee(__('messages.form_step_general'), false);
        $response->assertSee('data-step="3"', false);
        $response->assertDontSee('name="month"', false);
        $response->assertDontSee('name="ad_name"', false);
        $response->assertDontSee('type="date"', false);
        $response->assertSee('datePicker', false);
        $response->assertSee(__('messages.date_placeholder'), false);
        $response->assertSee('name="warranty_until"', false);
        $response->assertSee('name="first_registration_date"', false);
        $response->assertDontSee('dateSelect', false);
        $response->assertDontSee(__('messages.date_day'), false);
    }

    public function test_listing_form_saves_bulgarian_city_and_safe_description(): void
    {
        $this->seed(CatalogSeeder::class);

        $user = User::factory()->create();
        $model = VehicleModel::query()->firstOrFail();
        $region = Region::query()->where('slug', 'sofia-grad')->firstOrFail();

        $response = $this->actingAs($user)->post('/listings', [
            ...$this->requiredAdFacts(),
            'brand_id' => $model->brand_id,
            'model_id' => $model->id,
            'price' => 15000,
            'currency' => 'EUR',
            'year' => 2018,
            'month' => 6,
            'location_type' => 'bg',
            'city' => $region->id.'::София',
            'description' => '<p>Hello <strong>car</strong> <a href="https://example.com/car" onclick="alert(1)">site</a></p><script>alert(1)</script><div>Second line</div>',
            'warranty_until' => '2030-05-01',
            'first_registration_date' => '2016-07-15',
            'photo_order_submitted' => '1',
        ]);

        $response->assertRedirect();

        $listing = Listing::query()->first();
        $this->assertNotNull($listing);
        $this->assertSame($region->id, $listing->region_id);
        $this->assertSame('София', $listing->city);
        $this->assertNull($listing->country_code);
        $this->assertNull($listing->month);
        $this->assertSame(2018, (int) $listing->year);
        $this->assertSame(120000, $listing->mileage);
        $this->assertCount(1, $listing->images);
        $this->assertSame('2030-05-01', $listing->warranty_until?->toDateString());
        $this->assertSame('2016-07-15', $listing->first_registration_date?->toDateString());
        $this->assertStringContainsString('<strong>car</strong>', (string) $listing->description);
        $this->assertStringContainsString('href="https://example.com/car"', (string) $listing->description);
        $this->assertStringContainsString('<p>Second line</p>', (string) $listing->description);
        $this->assertStringNotContainsString('alert', (string) $listing->description);
        $this->assertStringNotContainsString('onclick', (string) $listing->description);
    }

    public function test_the_form_says_what_to_do_about_an_empty_field_and_the_vin_sets_its_own_mark(): void
    {
        $this->seed(CatalogSeeder::class);

        $user = User::factory()->create(['locale' => 'bg']);
        $model = VehicleModel::query()->firstOrFail();
        $region = Region::query()->where('slug', 'sofia-grad')->firstOrFail();

        $this->actingAs($user)->get('/listings/create')
            ->assertOk()
            ->assertSee('Изберете марка')
            ->assertDontSee('name="has_vin"', false);

        $this->actingAs($user)->from('/listings/create')->post('/listings', ['location_type' => 'bg'])
            ->assertSessionHasErrors(['brand_id' => 'Изберете марка.', 'model_id' => 'Изберете модел.', 'price' => 'Въведете цена.', 'city' => 'Изберете град.']);

        $payload = [
            ...$this->requiredAdFacts(),
            'brand_id' => $model->brand_id,
            'model_id' => $model->id,
            'price' => 15000,
            'currency' => 'EUR',
            'year' => 2018,
            'location_type' => 'bg',
            'city' => $region->id.'::София',
        ];
        $this->actingAs($user)->post('/listings', [...$payload, 'vin' => 'WVWZZZ1JZ3W386752'])->assertSessionHasNoErrors();
        $listing = Listing::query()->sole();
        $this->assertTrue($listing->has_vin);

        $this->actingAs($user)->put(route('listings.update', $listing), [...$payload, 'vin' => ''])->assertSessionHasNoErrors();
        $this->assertFalse($listing->refresh()->has_vin);
    }

    public function test_mileage_accepts_grouped_thousands_and_rejects_values_past_the_column(): void
    {
        $this->seed(CatalogSeeder::class);

        $user = User::factory()->create();
        $model = VehicleModel::query()->firstOrFail();
        $region = Region::query()->where('slug', 'sofia-grad')->firstOrFail();
        $payload = [
            ...$this->requiredAdFacts(),
            'brand_id' => $model->brand_id,
            'model_id' => $model->id,
            'price' => 15000,
            'currency' => 'EUR',
            'year' => 2018,
            'location_type' => 'bg',
            'city' => $region->id.'::София',
            'photo_order_submitted' => '1',
        ];

        $this->actingAs($user)->post('/listings', [...$payload, 'mileage' => '180.000'])
            ->assertRedirect();

        $this->assertSame(180000, (int) Listing::query()->value('mileage'));

        $this->actingAs($user)->from('/listings/create')->post('/listings', [...$payload, 'mileage' => '10000000000'])
            ->assertRedirect('/listings/create')
            ->assertSessionHasErrors('mileage');

        $this->assertSame(1, Listing::query()->count());
    }

    public function test_price_power_engine_doors_and_seats_reject_values_past_the_column(): void
    {
        $this->seed(CatalogSeeder::class);

        $user = User::factory()->create();
        $model = VehicleModel::query()->firstOrFail();
        $region = Region::query()->where('slug', 'sofia-grad')->firstOrFail();
        $payload = [
            ...$this->requiredAdFacts(),
            'brand_id' => $model->brand_id,
            'model_id' => $model->id,
            'price' => 15000,
            'currency' => 'EUR',
            'year' => 2018,
            'location_type' => 'bg',
            'city' => $region->id.'::София',
            'photo_order_submitted' => '1',
            'engine_power_hp' => 65535,
            'engine_displacement_cc' => 65535,
            'doors' => 255,
            'seats' => 255,
        ];

        $this->actingAs($user)->post('/listings', $payload)->assertRedirect();
        $listing = Listing::query()->firstOrFail();
        $this->assertSame(65535, (int) $listing->engine_power_hp);
        $this->assertSame(65535, (int) $listing->engine_displacement_cc);
        $this->assertSame(255, (int) $listing->doors);
        $this->assertSame(255, (int) $listing->seats);

        $this->actingAs($user)->from('/listings/create')->post('/listings', [
            ...$payload,
            'price' => 4294967296,
            'engine_power_hp' => 65536,
            'engine_displacement_cc' => 65536,
            'doors' => 256,
            'seats' => 256,
        ])->assertRedirect('/listings/create')
            ->assertSessionHasErrors(['price', 'engine_power_hp', 'engine_displacement_cc', 'doors', 'seats']);

        $this->assertSame(1, Listing::query()->count());

        $this->assertSame('Price cannot be higher than 4,294,967,295.', trans('messages.price_max', [], 'en'));
        $this->assertSame('Цената не може да е над 4 294 967 295.', trans('messages.price_max', [], 'bg'));
        $this->assertSame('Power cannot be higher than 65,535 hp.', trans('messages.engine_power_max', [], 'en'));
        $this->assertSame('Мощността не може да е над 65 535 к.с.', trans('messages.engine_power_max', [], 'bg'));
        $this->assertSame('Engine size cannot be higher than 65,535 cc.', trans('messages.engine_displacement_max', [], 'en'));
        $this->assertSame('Обемът на двигателя не може да е над 65 535 см³.', trans('messages.engine_displacement_max', [], 'bg'));
        $this->assertSame('Doors cannot be higher than 255.', trans('messages.doors_max', [], 'en'));
        $this->assertSame('Вратите не могат да са повече от 255.', trans('messages.doors_max', [], 'bg'));
        $this->assertSame('Seats cannot be higher than 255.', trans('messages.seats_max', [], 'en'));
        $this->assertSame('Местата не могат да са повече от 255.', trans('messages.seats_max', [], 'bg'));

        $owner = User::factory()->create([
            'account_type' => AccountType::Company,
            'onboarding_completed_at' => now(),
        ]);
        $company = Company::query()->create([
            'user_id' => $owner->id,
            'name' => 'Cap Dealer',
            'slug' => 'cap-dealer',
        ]);
        $generated = CompanyApiKey::generate('caps', $company);

        $this->postJson('/api/v1/listings', [
            'brand_id' => $model->brand_id,
            'model_id' => $model->id,
            'price' => 4294967296,
            'currency' => 'EUR',
            'year' => 2018,
            'engine_power_hp' => 65536,
        ], [
            'Authorization' => 'Bearer '.$generated['plain_key'],
        ])->assertStatus(422)->assertJsonValidationErrors(['price', 'engine_power_hp']);

        $key = ['Authorization' => 'Bearer '.$generated['plain_key']];
        $ad = ['brand_id' => $model->brand_id, 'model_id' => $model->id, 'price' => 15000, 'year' => 2018];

        foreach (['180.000', '180,000', '180 000', "180\u{00A0}000", '180000', 180000] as $mileage) {
            $this->postJson('/api/v1/listings', [...$ad, 'mileage' => $mileage], $key)
                ->assertCreated()
                ->assertJsonPath('data.mileage', 180000);
        }

        $this->postJson('/api/v1/listings', [...$ad, 'currency' => 'BGN'], $key)
            ->assertStatus(422)->assertJsonValidationErrors(['currency' => __('messages.currency_euro_only')]);

        $saved = Listing::query()->where('company_id', $company->id)->latest('id')->firstOrFail();
        $this->putJson('/api/v1/listings/'.$saved->id, ['mileage' => '195.500'], $key)->assertOk();
        $this->assertSame(195500, (int) $saved->fresh()->mileage);

        foreach (['18.00', '180.0000', 'many', '10.000.000'] as $mileage) {
            $this->postJson('/api/v1/listings', [...$ad, 'mileage' => $mileage], $key)
                ->assertStatus(422)->assertJsonValidationErrors('mileage');
        }
    }

    public function test_price_on_request_stores_zero_price(): void
    {
        $this->seed(CatalogSeeder::class);

        $user = User::factory()->create();
        $model = VehicleModel::query()->firstOrFail();
        $region = Region::query()->where('slug', 'sofia-grad')->firstOrFail();

        $this->actingAs($user)->post('/listings', [
            ...$this->requiredAdFacts(),
            'brand_id' => $model->brand_id,
            'model_id' => $model->id,
            'price_on_request' => '1',
            'price' => 15000,
            'price_negotiable' => '1',
            'currency' => 'EUR',
            'year' => 2018,
            'location_type' => 'bg',
            'city' => $region->id.'::София',
            'photo_order_submitted' => '1',
        ])->assertRedirect();

        $listing = Listing::query()->first();
        $this->assertTrue($listing->price_on_request);
        $this->assertSame(0, (int) $listing->price);
        $this->assertTrue($listing->price_negotiable);
        $this->assertSame('negotiable', $listing->pricing_type);
    }

    public function test_other_country_hides_bulgarian_city(): void
    {
        $this->seed(CatalogSeeder::class);

        $user = User::factory()->create();
        $model = VehicleModel::query()->firstOrFail();

        $this->actingAs($user)->post('/listings', [
            ...$this->requiredAdFacts(),
            'brand_id' => $model->brand_id,
            'model_id' => $model->id,
            'price' => 9000,
            'currency' => 'EUR',
            'year' => 2020,
            'location_type' => 'abroad',
            'city' => '1::София',
            'country_code' => 'DE',
            'photo_order_submitted' => '1',
        ])->assertRedirect();

        $listing = Listing::query()->first();
        $this->assertSame('DE', $listing->country_code);
        $this->assertNull($listing->city);
        $this->assertNull($listing->region_id);
    }

    public function test_photo_order_reorders_and_the_last_photo_stays(): void
    {
        $this->seed(CatalogSeeder::class);

        $user = User::factory()->create();
        $model = VehicleModel::query()->firstOrFail();
        $region = Region::query()->where('slug', 'sofia-grad')->firstOrFail();
        $listing = Listing::query()->create([
            'user_id' => $user->id,
            'brand_id' => $model->brand_id,
            'model_id' => $model->id,
            'region_id' => $region->id,
            'city' => 'София',
            'title' => 'Photo order car',
            'slug' => 'photo-order-car',
            'status' => 'published',
            'price' => 10000,
            'currency' => 'EUR',
            'year' => 2019,
        ]);
        $first = ListingImage::query()->create([
            'listing_id' => $listing->id,
            'path' => 'https://example.com/first.jpg',
            'sort_order' => 1,
            'is_primary' => true,
        ]);
        $second = ListingImage::query()->create([
            'listing_id' => $listing->id,
            'path' => 'https://example.com/second.jpg',
            'sort_order' => 2,
            'is_primary' => false,
        ]);

        $payload = [
            'brand_id' => $model->brand_id,
            'model_id' => $model->id,
            'price' => 10000,
            'currency' => 'EUR',
            'year' => 2019,
            'location_type' => 'bg',
            'city' => $region->id.'::София',
            'photo_order_submitted' => '1',
            'photo_order' => ['e-'.$second->id, 'e-'.$first->id],
        ];

        $this->actingAs($user)
            ->put(route('listings.update', $listing), $payload)
            ->assertRedirect();

        $first->refresh();
        $second->refresh();
        $this->assertSame(1, (int) $second->sort_order);
        $this->assertTrue($second->is_primary);
        $this->assertSame(2, (int) $first->sort_order);
        $this->assertFalse($first->is_primary);

        $payload['photo_order'] = [];
        $payload['photos_cleared'] = '1';

        $this->actingAs($user)
            ->put(route('listings.update', $listing), $payload)
            ->assertSessionHasErrors(['images' => __('messages.form_required.images')]);

        $this->assertSame(2, $listing->images()->count());
    }

    public function test_a_new_ad_needs_a_photo_and_the_main_facts_and_an_old_one_can_still_be_edited(): void
    {
        $this->seed(CatalogSeeder::class);

        $user = User::factory()->create(['onboarding_completed_at' => now()]);
        $model = VehicleModel::query()->firstOrFail();
        $basics = [
            'brand_id' => $model->brand_id,
            'model_id' => $model->id,
            'price' => 9000,
            'currency' => 'EUR',
            'year' => 2020,
            'location_type' => 'abroad',
            'country_code' => 'DE',
        ];
        $needed = collect(['mileage', 'fuel_type', 'transmission', 'images'])
            ->mapWithKeys(fn (string $field) => [$field => __('messages.form_required.'.$field, [], 'bg')])->all();

        $this->withHeader('Accept-Language', 'bg')->actingAs($user)->postJson('/api/app/my/listings', $basics)
            ->assertStatus(422)->assertJsonValidationErrors($needed);

        $broken = UploadedFile::fake()->createWithContent('broken.jpg', 'not a photo');
        $this->postJson('/api/app/my/listings', [...$this->requiredAdFacts(), ...$basics, 'images' => [$broken]])
            ->assertStatus(422)->assertJsonValidationErrors('images');
        $this->assertSame(0, Listing::query()->count());

        $this->postJson('/api/app/my/listings', [...$this->requiredAdFacts(), ...$basics, 'mileage' => 0])->assertCreated();
        $new = Listing::query()->sole();
        $this->putJson('/api/app/my/listings/'.$new->id, $basics)->assertStatus(422)->assertJsonValidationErrors(['fuel_type', 'transmission']);

        $old = Listing::query()->create([...$new->only(['user_id', 'brand_id', 'model_id', 'year', 'currency', 'country_code']), 'price' => 8000, 'status' => 'published']);
        $this->putJson('/api/app/my/listings/'.$old->id, [...$basics, 'price' => 7500])->assertOk();
        $this->assertSame(7500, $old->refresh()->price);
    }

    public function test_an_unlikely_price_or_mileage_has_to_be_confirmed(): void
    {
        $this->seed(CatalogSeeder::class);

        $user = User::factory()->create(['onboarding_completed_at' => now()]);
        $model = VehicleModel::query()->firstOrFail();
        $ad = fn (array $extra) => [
            ...$this->requiredAdFacts(),
            'brand_id' => $model->brand_id,
            'model_id' => $model->id,
            'price' => 9000,
            'currency' => 'EUR',
            'year' => 2020,
            'location_type' => 'abroad',
            'country_code' => 'DE',
            ...$extra,
        ];
        $this->actingAs($user);

        $this->post('/listings', $ad(['price' => 1, 'mileage' => 9999999]))->assertSessionHasErrors(['confirm_price', 'confirm_mileage']);
        $this->post('/listings', $ad(['price' => 2000000]))->assertSessionHasErrors('confirm_price');
        $this->post('/listings', $ad(['price' => 1, 'mileage' => 9999999, 'confirm_price' => '1']))->assertSessionHasErrors('confirm_mileage');
        $this->assertSame(0, Listing::query()->count());

        $this->post('/listings', $ad(['price' => 1, 'mileage' => 9999999, 'confirm_price' => '1', 'confirm_mileage' => '1']))->assertSessionHasNoErrors();
        $saved = Listing::query()->sole();
        $this->put(route('listings.update', $saved), $ad(['price' => 1, 'mileage' => 9999999]))->assertSessionHasNoErrors();
        $this->put(route('listings.update', $saved), $ad(['price' => 2, 'mileage' => 9999999]))->assertSessionHasErrors('confirm_price');

        $this->post('/listings', $ad(['price' => 1, 'pricing_type' => 'auction']))->assertSessionHasNoErrors();
        $this->post('/listings', $ad(['price' => null, 'pricing_type' => 'negotiable']))->assertSessionHasNoErrors();
    }

    public function test_listings_create_does_not_resolve_as_listing_slug(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/listings/create');

        $response->assertOk();
        $response->assertDontSee('404', false);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\Region;
use App\Models\User;
use App\Models\VehicleModel;
use App\Models\VehicleModification;
use App\Services\VinDecoder;
use App\Support\VehicleCatalog;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VinAndModificationsTest extends TestCase
{
    use RefreshDatabase;

    /** A made-up X3 whose check digit is right. */
    private const US_VIN = '5UXWX7C59BA000001';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->seed(CatalogSeeder::class);
    }

    public function test_the_vin_of_a_us_car_fills_in_the_form_and_is_looked_up_once(): void
    {
        $this->fakeAnswer();
        $brand = VehicleCatalog::findBrand('BMW');
        $x3 = VehicleCatalog::findModel($brand, 'X3');

        $this->actingAs(User::factory()->create());

        foreach ([1, 2] as $ignored) {
            $this->postJson(route('listings.vin'), ['vin' => self::US_VIN])->assertOk()
                ->assertJsonPath('data.status', 'filled')
                ->assertJsonPath('data.name', '2011 BMW X3 xDrive35i')
                ->assertJsonPath('data.fields', [
                    'brand_id' => (string) $brand->id,
                    'model_id' => (string) VehicleCatalog::findModel($brand, 'xDrive35i', $x3)->id,
                    'year' => '2011',
                    'fuel_type' => 'petrol',
                    'body_type' => 'suv',
                    'drivetrain' => 'awd',
                    'engine_power_hp' => '300',
                    'engine_displacement_cc' => '2979',
                ]);
        }

        Http::assertSentCount(1);
    }

    public function test_only_the_brand_is_used_for_a_car_not_made_for_the_us(): void
    {
        $this->fakeAnswer(['Make' => 'VOLKSWAGEN', 'Model' => 'Golf', 'ModelYear' => '1999', 'ErrorCode' => '1,11']);

        $answer = app(VinDecoder::class)->decode('WVWZZZ1KZ6W000001');

        $this->assertSame('brand', $answer['status']);
        $this->assertSame(['brand_id' => (string) VehicleCatalog::findBrand('VW')->id], $answer['fields']);
    }

    public function test_the_form_goes_on_without_the_service(): void
    {
        Http::fake(['vpic.nhtsa.dot.gov/*' => Http::response('', 503)]);

        $this->assertSame('invalid', app(VinDecoder::class)->decode('123')['status']);
        $this->assertSame('unavailable', app(VinDecoder::class)->decode(self::US_VIN)['status']);
        // It is asked again later.
        $this->assertDatabaseCount('vin_lookups', 0);
    }

    public function test_a_hybrid_and_a_letter_after_the_model_are_understood(): void
    {
        $this->fakeAnswer(['Model' => '330e', 'Trim' => '', 'ElectrificationLevel' => 'PHEV (Plug-in Hybrid Electric Vehicle)', 'TransmissionStyle' => 'Automatic']);
        $brand = VehicleCatalog::findBrand('BMW');

        $fields = app(VinDecoder::class)->decode(self::US_VIN)['fields'];

        $this->assertSame('plug-in-hybrid', $fields['fuel_type']);
        $this->assertSame('automatic', $fields['transmission']);
        $this->assertSame((string) VehicleCatalog::findModel($brand, '330')->id, $fields['model_id']);
    }

    public function test_the_list_follows_the_year_and_names_the_generations_only_when_there_are_two(): void
    {
        [$model] = $this->threeSeries();
        $this->actingAs(User::factory()->create());
        $ask = fn (array $query) => $this->getJson(route('listings.modifications', ['model_id' => $model->id, ...$query]))->assertOk()->json('data');

        $one = $ask(['year' => 2013]);
        $this->assertCount(1, $one);
        $this->assertNull($one[0]['title']);
        // "318d" is another model in our list.
        $this->assertSame(['320d xDrive (184 '.__('messages.hp').')', '320i (184 '.__('messages.hp').')'], array_column($one[0]['items'], 'name'));

        $two = $ask(['year' => 2015]);
        $this->assertSame(['F30, 2011–2015', 'F30 facelift, 2015–2019'], array_column($two, 'title'));

        $this->assertSame(['320i (184 '.__('messages.hp').')'], array_column($ask(['year' => 2013, 'fuel_type' => 'petrol'])[0]['items'], 'name'));
        $this->assertSame([], $ask(['year' => 1999]));
        $this->assertSame([], $ask([]));
    }

    public function test_the_ad_keeps_the_modification_and_shows_it(): void
    {
        [$model, $diesel] = $this->threeSeries();
        $seller = User::factory()->create();
        $post = [
            ...$this->requiredAdFacts(),
            'brand_id' => $model->brand_id,
            'model_id' => $model->id,
            'modification_id' => $diesel->id,
            'year' => 2013,
            'price' => 15000,
            'currency' => 'EUR',
            'location_type' => 'bg',
            'city' => Region::query()->where('slug', 'sofia-grad')->firstOrFail()->id.'::София',
        ];

        $this->actingAs($seller)->post(route('listings.store'), $post)->assertSessionHasNoErrors();
        $ad = Listing::query()->firstOrFail();
        $this->assertSame(['320d xDrive', 'F30'], [$ad->modification_name, $ad->generation]);
        $this->get(route('listings.show', $ad))->assertOk()->assertSee('320d xDrive');

        unset($post['images'], $post['modification_id']);
        // An app version that doesn't know the field changes nothing.
        $this->put(route('listings.update', $ad), $post)->assertSessionHasNoErrors();
        $this->assertSame($diesel->id, $ad->fresh()->modification_id);

        // Another car can't keep it.
        $other = VehicleModel::query()->where('brand_id', '!=', $model->brand_id)->where('is_other', false)->whereNull('parent_id')->firstOrFail();
        $this->put(route('listings.update', $ad), [...$post, 'brand_id' => $other->brand_id, 'model_id' => $other->id, 'modification_id' => $diesel->id])->assertSessionHasNoErrors();
        $this->assertNull($ad->fresh()->modification_id);
        $this->assertNull($ad->fresh()->modification_name);
    }

    public function test_the_phone_app_has_both(): void
    {
        $this->fakeAnswer();
        [$model] = $this->threeSeries();
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/app/my/ad-form/vin', ['vin' => self::US_VIN])->assertOk()->assertJsonPath('data.status', 'filled');
        $this->getJson('/api/app/my/ad-form/modifications?model_id='.$model->id.'&year=2013')->assertOk()->assertJsonCount(2, 'data.0.items');
    }

    /** @return array{0: VehicleModel, 1: VehicleModification} our "320" and its diesel */
    private function threeSeries(): array
    {
        $brand = VehicleCatalog::findBrand('BMW');
        $series = VehicleCatalog::findModel($brand, '3 Series');
        $add = fn (string $id, string $name, string $fuel, int $from, ?int $to, string $generation = 'F30', int $start = 2011, int $end = 2015) => VehicleModification::query()->create([
            'source' => 'test', 'source_id' => $id, 'brand_id' => $brand->id, 'model_id' => $series->id, 'name' => $name, 'fuel_type' => $fuel,
            'generation' => $generation, 'generation_from' => $start, 'generation_to' => $end, 'year_from' => $from, 'year_to' => $to, 'engine_power_hp' => 184,
        ]);

        $diesel = $add('1', '320d xDrive', 'diesel', 2012, 2015);
        $add('2', '320i', 'petrol', 2012, 2015);
        $add('3', '318d', 'diesel', 2012, 2015);
        $add('4', '320i', 'petrol', 2015, 2019, 'F30 facelift', 2015, 2019);

        return [VehicleCatalog::findModel($brand, '320', $series), $diesel];
    }

    private function fakeAnswer(array $changes = []): void
    {
        Http::fake(['vpic.nhtsa.dot.gov/*' => Http::response(['Results' => [[
            'Make' => 'BMW', 'Model' => 'X3', 'ModelYear' => '2011', 'Trim' => 'xDrive35i', 'BodyClass' => 'Sport Utility Vehicle (SUV)/Multi-Purpose Vehicle (MPV)',
            'DriveType' => 'AWD/All-Wheel Drive', 'EngineHP' => '300', 'DisplacementCC' => '2979.1682352', 'FuelTypePrimary' => 'Gasoline', 'TransmissionStyle' => '', 'ErrorCode' => '0',
            ...$changes,
        ]]])]);
    }
}

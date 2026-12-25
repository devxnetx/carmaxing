<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\Region;
use App\Models\Role;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use App\Services\BidCars\BidCarsTitleParser;
use App\Services\MobileBg\MobileBgCatalogMapper;
use App\Support\VehicleCatalog;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VehicleCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogSeeder::class);
    }

    public function test_common_brands_and_other_can_be_chosen_on_the_website_and_in_the_app(): void
    {
        $brands = collect($this->getJson('/api/app/catalog')->assertOk()->json('brands'));

        foreach (['Alfa Romeo', 'Subaru', 'Jaguar', 'MINI', 'Chevrolet', 'Smart', 'Lada', 'SsangYong', 'Cupra', 'MG'] as $name) {
            $this->assertTrue($brands->contains('name', $name), $name);
        }

        $this->assertGreaterThan(50, $brands->count());
        $this->assertTrue($brands->last()['is_other']);
        $this->assertSame(__('messages.other_brand'), $brands->last()['name']);

        foreach ($brands as $brand) {
            $this->assertCount(1, array_filter($brand['models'], fn (array $model) => $model['is_other']), $brand['name']);
        }

        $this->actingAs($this->member())->get(route('listings.create'))
            ->assertOk()
            ->assertSee('Alfa Romeo')
            ->assertSee(__('messages.other_brand'));
    }

    public function test_the_catalog_file_has_no_duplicate_names(): void
    {
        $names = [];

        foreach (VehicleCatalog::brands() as $brand) {
            $names[] = VehicleCatalog::key($brand['name']);
            $models = array_map(fn ($model) => VehicleCatalog::key(is_array($model) ? $model['name'] : $model), $brand['models']);
            $this->assertSame([], array_diff_assoc($models, array_unique($models)), $brand['name']);
        }

        $this->assertSame([], array_diff_assoc($names, array_unique($names)));
    }

    public function test_sync_adds_what_is_missing_and_leaves_the_rest_alone(): void
    {
        $opel = VehicleBrand::query()->where('name', 'Opel')->firstOrFail();
        $astra = VehicleModel::query()->where('brand_id', $opel->id)->where('name', 'Astra')->firstOrFail();
        VehicleModel::query()->where('brand_id', $opel->id)->where('name', 'Vectra')->delete();
        VehicleBrand::query()->where('name', 'Subaru')->delete();
        VehicleCatalog::addModel($opel, 'Speedster');

        $added = VehicleCatalog::sync();

        $this->assertSame(1, $added['brands']);
        $this->assertSame('Astra', $astra->fresh()->name);
        $this->assertTrue($opel->models()->where('name', 'Vectra')->exists());
        $this->assertTrue($opel->models()->where('name', 'Speedster')->exists());
        $this->assertSame(['brands' => 0, 'models' => 0], VehicleCatalog::sync());
    }

    public function test_a_rare_car_is_posted_with_other_from_the_app(): void
    {
        Sanctum::actingAs($this->member());
        [$brand, $model] = $this->otherPair();

        $this->postJson('/api/app/my/listings', $this->ad($brand, $model))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['custom_brand', 'custom_model']);

        $this->postJson('/api/app/my/listings', $this->ad($brand, $model, ['custom_brand' => '<script>', 'custom_model' => 'T613']))
            ->assertJsonValidationErrors(['custom_brand']);

        $this->postJson('/api/app/my/listings', $this->ad($brand, $model, ['custom_brand' => ' Tatra ', 'custom_model' => 'T613']))
            ->assertCreated()
            ->assertJsonPath('data.brand.name', 'Tatra')
            ->assertJsonPath('data.model.name', 'T613');

        $listing = Listing::query()->latest('id')->firstOrFail();
        $this->assertSame('Tatra T613', $listing->title);
        $this->get(route('listings.show', $listing))->assertOk()->assertSee('Tatra');
        $this->get('/search?q=Tatra')->assertOk()->assertSee('Tatra T613');
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('/marka/other');

        // Picking a listed car later drops the typed names.
        $audi = VehicleBrand::query()->where('name', 'Audi')->firstOrFail();
        $this->putJson("/api/app/my/listings/{$listing->id}", $this->ad($audi, $audi->models()->where('name', 'A4')->firstOrFail(), [
            'custom_brand' => 'Tatra',
            'custom_model' => 'T613',
        ]))->assertOk();
        $this->assertNull($listing->fresh()->custom_brand);
        $this->assertSame('Audi A4', $listing->fresh()->title);
    }

    public function test_an_unlisted_model_of_a_listed_brand_is_posted_from_the_website(): void
    {
        $audi = VehicleBrand::query()->where('name', 'Audi')->firstOrFail();

        $this->actingAs($this->member())
            ->post(route('listings.store'), $this->ad($audi, VehicleCatalog::otherModel($audi), ['custom_model' => 'Quattro']))
            ->assertSessionHasNoErrors();

        $this->assertSame('Audi Quattro', Listing::query()->latest('id')->value('title'));
    }

    public function test_an_admin_sees_typed_names_and_puts_them_on_the_list(): void
    {
        [$brand, $model] = $this->otherPair();
        $this->actingAs($this->member())
            ->post(route('listings.store'), $this->ad($brand, $model, ['custom_brand' => 'Tatra', 'custom_model' => 'T613']))
            ->assertSessionHasNoErrors();
        $listing = Listing::query()->latest('id')->firstOrFail();

        $this->actingAs($this->member())->get(route('admin.catalog.index'))->assertForbidden();

        $this->actingAs($this->admin())->get(route('admin.catalog.index'))->assertOk()->assertSee('Tatra')->assertSee('T613');
        $this->post(route('admin.catalog.adopt'), [
            'brand_id' => $brand->id,
            'typed_brand' => 'Tatra',
            'typed_model' => 'T613',
            'brand' => 'Tatra',
            'model' => '613',
        ])->assertSessionHasNoErrors();

        $listing->refresh();
        $this->assertSame('Tatra', $listing->brand->name);
        $this->assertSame('613', $listing->model->name);
        $this->assertNull($listing->custom_brand);
        $this->assertTrue(collect($this->getJson('/api/app/catalog')->json('brands'))->contains('name', 'Tatra'));
    }

    public function test_an_admin_adds_a_brand_and_a_model_but_cannot_delete_a_used_one(): void
    {
        $this->getJson('/api/app/catalog')->assertOk();
        $this->actingAs($this->admin());

        $this->post(route('admin.catalog.brands.store'), ['name' => 'opel'])->assertSessionHasErrors('name');
        $this->post(route('admin.catalog.brands.store'), ['name' => 'Tatra'])->assertSessionHasNoErrors();
        $tatra = VehicleBrand::query()->where('name', 'Tatra')->firstOrFail();
        $this->post(route('admin.catalog.models.store', $tatra), ['name' => '603'])->assertSessionHasNoErrors();
        $this->get(route('admin.catalog.show', $tatra))->assertOk()->assertSee('603');

        $row = collect($this->getJson('/api/app/catalog')->json('brands'))->firstWhere('name', 'Tatra');
        $this->assertTrue(collect($row['models'])->contains('name', '603'));

        $model = $tatra->models()->where('name', '603')->firstOrFail();
        $this->post(route('listings.store'), $this->ad($tatra, $model))->assertSessionHasNoErrors();
        $this->delete(route('admin.catalog.models.destroy', [$tatra, $model]))->assertSessionHas('error');
        $this->delete(route('admin.catalog.brands.destroy', $tatra))->assertSessionHas('error');
        $this->assertModelExists($model);

        $bmw = VehicleBrand::query()->where('name', 'BMW')->firstOrFail();
        $this->get(route('admin.catalog.show', $bmw))->assertOk();
        $unused = $bmw->models()->where('name', 'Z8')->firstOrFail();
        $this->delete(route('admin.catalog.models.destroy', [$bmw, $unused]))->assertSessionHas('success');
        $this->assertModelMissing($unused);
    }

    public function test_imports_use_the_names_on_the_list(): void
    {
        $mapper = app(MobileBgCatalogMapper::class);
        $before = VehicleBrand::query()->count();

        $this->assertSame('VW', $mapper->resolveBrand('Volkswagen')->name);
        $this->assertSame('Citroen', $mapper->resolveBrand('Citroën')->name);
        $this->assertSame('Mercedes-Benz', $mapper->resolveBrand('mercedes benz')->name);
        $this->assertSame('C-Class', $mapper->resolveModel($mapper->resolveBrand('Mercedes'), 'C Class')->name);
        $this->assertSame($before, VehicleBrand::query()->count());

        $parsed = (new BidCarsTitleParser)->parse('2018 Land Rover Range Rover Sport, HSE');
        $this->assertSame('Land Rover', $parsed['make']);
        $this->assertSame('Range Rover Sport', $parsed['model']);
    }

    private function member(): User
    {
        return User::factory()->create(['onboarding_completed_at' => now()]);
    }

    private function admin(): User
    {
        Role::query()->firstOrCreate(['slug' => Role::ADMIN], ['name' => 'Administrator']);

        return User::factory()->admin()->create(['onboarding_completed_at' => now()]);
    }

    /** @return array{0: VehicleBrand, 1: VehicleModel} */
    private function otherPair(): array
    {
        $brand = VehicleCatalog::otherBrand();

        return [$brand, VehicleCatalog::otherModel($brand)];
    }

    /** @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function ad(VehicleBrand $brand, VehicleModel $model, array $extra = []): array
    {
        return [
            ...$this->requiredAdFacts(),
            'brand_id' => $brand->id,
            'model_id' => $model->id,
            'price' => 5000,
            'currency' => 'EUR',
            'year' => 1985,
            'location_type' => 'bg',
            'region_id' => (int) Region::query()->value('id'),
            'city' => 'София',
            ...$extra,
        ];
    }
}

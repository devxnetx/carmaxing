<?php

namespace Tests\Feature;

use App\Models\VehicleBrand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SearchScopeTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function test_search_form_page_is_available(): void
    {
        $this->get(route('search.form'))
            ->assertOk()
            ->assertSee(__('messages.search_form_heading'))
            ->assertSee(__('messages.brand_and_model'))
            ->assertSee(__('messages.clear_search'))
            ->assertSee('app-search-bar', false)
            ->assertSee('name="pricing_type"', false)
            ->assertSee(__('messages.pricing_negotiable'), false)
            ->assertSee(__('messages.pricing_auction'), false)
            ->assertDontSee('search-scope-tabs', false)
            ->assertDontSee(__('messages.search_scope_imports'), false);
    }

    #[Test]
    public function test_brand_models_api_resolves_vehicle_brand_model(): void
    {
        $brand = VehicleBrand::query()->create([
            'name' => 'BMW',
            'slug' => 'bmw',
        ]);

        $this->getJson(route('brands.models', ['brand' => $brand, 'scope' => 'listings']))
            ->assertOk()
            ->assertJsonPath('brand.id', $brand->id);
    }

    #[Test]
    public function test_import_search_results_page_is_available(): void
    {
        $this->get(route('search.imports'))
            ->assertOk()
            ->assertSee(__('messages.search_imports_subtitle'))
            ->assertSee(__('messages.view_grid'))
            ->assertSee(__('messages.sort_ending_soon'))
            ->assertDontSee('search-scope-tabs', false);
    }

    #[Test]
    public function test_auction_search_results_page_is_available(): void
    {
        $this->get(route('search.auctions'))
            ->assertOk()
            ->assertSee(__('messages.search_scope_auctions'))
            ->assertSee(__('messages.search_auctions_subtitle'))
            ->assertDontSee('search-scope-tabs', false);
    }

    #[Test]
    public function test_search_form_preserves_selected_brand_from_correct_search(): void
    {
        $brand = VehicleBrand::query()->create([
            'name' => 'Audi',
            'slug' => 'audi',
        ]);

        $this->get(route('search.form', [
            'scope' => 'listings',
            'brand_id' => $brand->id,
        ]))
            ->assertOk()
            ->assertSee($brand->name)
            ->assertSee('name="brand_ids[]" value="'.$brand->id.'"', false)
            ->assertSee(__('messages.popular_brands'))
            ->assertSee('search-engine-pair', false)
            ->assertSee('class="search-engine-select"', false)
            ->assertSee('name="fuel_type[]"', false)
            ->assertSee('name="transmission[]"', false)
            ->assertSee('select2.min.js', false)
            ->assertSee('is-full', false);
    }

    #[Test]
    public function test_search_form_defaults_to_bulgaria_and_can_switch_outside(): void
    {
        $bulgaria = $this->get(route('search.form'))
            ->assertOk()
            ->assertSee('location-switch', false)
            ->assertSee(__('messages.location_bulgaria'))
            ->assertSee(__('messages.location_abroad'))
            ->getContent();

        $this->assertMatchesRegularExpression('/name="location_type" value="bg"[^>]*checked/', $bulgaria);
        $this->assertDoesNotMatchRegularExpression('/name="region_id" value="[^"]*" x-bind:value="regionId" disabled/', $bulgaria);

        $abroad = $this->get(route('search.form', ['location_type' => 'abroad', 'country_code' => 'DE']))
            ->assertOk()
            ->assertSee(__('messages.location_country'))
            ->assertSee('value="DE"', false)
            ->getContent();

        $this->assertMatchesRegularExpression('/name="location_type" value="abroad"[^>]*checked/', $abroad);
        $this->assertMatchesRegularExpression('/name="region_id" value="[^"]*" x-bind:value="regionId" disabled/', $abroad);
        $this->assertDoesNotMatchRegularExpression('/name="country_code"[^>]*" disabled/', $abroad);
    }

    #[Test]
    public function test_home_engine_and_transmission_are_multiselects(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('class="search-engine-select"', false)
            ->assertSee('name="fuel_type[]"', false)
            ->assertSee('name="transmission[]"', false)
            ->assertSee(__('messages.fuel_petrol'), false)
            ->assertSee(__('messages.transmission_manual'), false)
            ->assertSee('select2.min.js', false)
            ->assertDontSee('type="checkbox" name="fuel_type[]"', false)
            ->assertDontSee('type="checkbox" name="transmission[]"', false);
    }

    #[Test]
    public function test_auction_search_form_shows_tender_period_filters(): void
    {
        $this->get(route('search.form', ['scope' => 'auctions']))
            ->assertOk()
            ->assertSee(__('messages.tender_period_upcoming'))
            ->assertDontSee('name="brand_id"', false)
            ->assertDontSee('location-switch', false);
    }
}

<?php

namespace Tests\Feature;

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use App\Services\PlatformSettings;
use App\Support\LeasingEstimate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeasingCalculatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_changes_the_rate_that_buyers_start_with(): void
    {
        $admin = User::factory()->admin()->create(['onboarding_completed_at' => now()]);
        $ad = $this->ad();

        $this->assertSame(8.5, LeasingEstimate::opening(10000)['rate']);

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), ['tenders_enabled' => '0', 'leasing_annual_rate' => '6,9'])
            ->assertSessionHasNoErrors();

        $this->assertSame(6.9, app(PlatformSettings::class)->leasingAnnualRate());
        $this->get(route('admin.settings.index'))->assertSee('value="6.9"', false);
        $this->get(route('listings.show', $ad))->assertSee('6.9%');
        $this->getJson('/api/app/listings/'.$ad->id)
            ->assertJsonPath('data.leasing.default_annual_rate', 6.9)
            ->assertJsonPath('data.leasing.banks.0.annual_rate', 6.9);

        $this->put(route('admin.settings.update'), ['leasing_annual_rate' => '90'])->assertSessionHasErrors('leasing_annual_rate');
        $this->assertSame(6.9, app(PlatformSettings::class)->leasingAnnualRate());
    }

    public function test_the_calculator_is_an_example_without_bank_names(): void
    {
        $page = $this->get(route('listings.show', $this->ad()))->assertOk();

        $page->assertSee(__('messages.leasing_disclaimer'))
            ->assertSee(__('messages.leasing_monthly_example'))
            ->assertSee(__('messages.leasing_costs_note'))
            ->assertDontSee('UniCredit');
    }

    public function test_a_car_without_a_price_has_no_calculator(): void
    {
        $ad = $this->ad(['price_on_request' => true]);

        $this->get(route('listings.show', $ad))->assertOk()->assertDontSee(__('messages.leasing_calculator'));
        $this->getJson('/api/app/listings/'.$ad->id)->assertJsonPath('data.leasing', null);
    }

    public function test_the_monthly_payment_also_works_without_interest(): void
    {
        $this->assertSame(100, LeasingEstimate::monthly(1200, 0, 12));
        $this->assertSame(164, LeasingEstimate::monthly(8000, 8.5, 60));
    }

    private function ad(array $values = []): Listing
    {
        $brand = VehicleBrand::query()->firstOrCreate(['slug' => 'lease-brand'], ['name' => 'Leasebrand']);
        $model = VehicleModel::query()->firstOrCreate(['slug' => 'lease-model'], ['brand_id' => $brand->id, 'name' => 'Model']);

        return Listing::query()->create([
            'user_id' => User::factory()->create()->id,
            'brand_id' => $brand->id,
            'model_id' => $model->id,
            'title' => 'Ad',
            'status' => ListingStatus::Published,
            'published_at' => now(),
            'expires_at' => now()->addYear(),
            'price' => 10000,
            'currency' => 'EUR',
            'year' => 2018,
            ...$values,
        ])->fresh();
    }
}

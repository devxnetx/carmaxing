<?php

namespace Tests\Feature;

use App\Enums\ListingStatus;
use App\Models\Company;
use App\Models\Listing;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhoneRevealTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_signed_out_buyer_gets_the_number_with_one_click_and_it_is_counted(): void
    {
        $ad = $this->ad();

        $this->get(route('listings.show', $ad))
            ->assertOk()
            ->assertSee('phoneReveal(', false)
            ->assertDontSee('888111222', false)
            ->assertDontSee('088 811', false);
        $this->postJson(route('listings.phone-click', $ad))
            ->assertOk()
            ->assertExactJson(['data' => ['phone' => '+359888111222', 'display' => '088 811 1222']]);

        $this->getJson('/api/app/listings/'.$ad->id)
            ->assertOk()
            ->assertJsonPath('data.seller.phone', null)
            ->assertJsonPath('data.seller.has_phone', true)
            ->assertDontSee('888111222', false);
        $this->postJson("/api/app/listings/{$ad->id}/phone")->assertOk()->assertJsonPath('data.phone', '+359888111222');

        $this->assertSame(2, (int) $ad->fresh()->phone_clicks_count);
    }

    public function test_a_script_that_opens_many_numbers_is_stopped_on_the_website_and_in_the_app(): void
    {
        config(['rate_limits.phone_taps_per_minute' => 3]);
        $ads = collect(range(1, 4))->map(fn () => $this->ad());

        $this->postJson(route('listings.phone-click', $ads[0]))->assertOk();
        $this->postJson(route('listings.phone-click', $ads[1]))->assertOk();
        $this->postJson("/api/app/listings/{$ads[2]->id}/phone")->assertOk();
        $this->postJson(route('listings.phone-click', $ads[3]))->assertTooManyRequests()->assertDontSee('888111222', false);
        $this->postJson("/api/app/listings/{$ads[3]->id}/phone")->assertTooManyRequests();
    }

    public function test_the_hour_and_day_limits_hold_after_the_minute_has_passed(): void
    {
        config(['rate_limits.phone_taps_per_minute' => 1, 'rate_limits.phone_taps_per_hour' => 2, 'rate_limits.phone_taps_per_day' => 3]);
        $url = route('listings.phone-click', $this->ad());

        $this->postJson($url)->assertOk();
        $this->travel(2)->minutes();
        $this->postJson($url)->assertOk();
        $this->travel(2)->minutes();
        $this->postJson($url)->assertTooManyRequests();
        $this->travel(2)->hours();
        $this->postJson($url)->assertOk();
        $this->travel(2)->hours();
        $this->postJson($url)->assertTooManyRequests();
    }

    public function test_a_dealer_page_works_the_same_way(): void
    {
        $company = Company::query()->create([
            'user_id' => User::factory()->create()->id,
            'name' => 'Dealer',
            'slug' => 'dealer',
            'phone' => '+359888111222',
        ]);

        $this->get(route('company.show', $company))->assertOk()->assertSee('phoneReveal(', false)->assertDontSee('888111222', false);
        $this->postJson(route('company.phone', $company))->assertOk()->assertJsonPath('data.phone', '+359888111222');
        $this->getJson('/api/app/companies/'.$company->id)->assertOk()->assertJsonPath('company.phone', null)->assertJsonPath('company.has_phone', true);
        $this->postJson("/api/app/companies/{$company->id}/phone")->assertOk()->assertJsonPath('data.phone', '+359888111222');

        $company->forceFill(['suspended_at' => now()])->save();
        $this->postJson(route('company.phone', $company))->assertNotFound();
        $this->postJson("/api/app/companies/{$company->id}/phone")->assertNotFound();
    }

    public function test_a_car_that_is_not_on_sale_gives_no_number(): void
    {
        $sold = $this->ad(['status' => ListingStatus::Sold]);
        $noPhone = $this->ad();
        $noPhone->user->update(['phone' => null]);

        $this->postJson(route('listings.phone-click', $sold))->assertNotFound();
        $this->postJson(route('listings.phone-click', $noPhone))->assertNotFound();
        $this->get(route('listings.show', $noPhone))->assertOk()->assertDontSee('phoneReveal(', false);
    }

    private function ad(array $values = []): Listing
    {
        $brand = VehicleBrand::query()->firstOrCreate(['slug' => 'phone-brand'], ['name' => 'Phonebrand']);
        $model = VehicleModel::query()->firstOrCreate(['slug' => 'phone-model'], ['brand_id' => $brand->id, 'name' => 'Model']);

        return Listing::query()->create([
            'user_id' => User::factory()->create(['phone' => '+359888111222'])->id,
            'brand_id' => $brand->id,
            'model_id' => $model->id,
            'title' => 'Ad',
            'status' => ListingStatus::Published,
            'published_at' => now(),
            'expires_at' => now()->addYear(),
            'price' => 9000,
            'currency' => 'EUR',
            'year' => 2018,
            ...$values,
        ])->fresh();
    }
}

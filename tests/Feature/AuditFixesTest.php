<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Enums\ListingStatus;
use App\Models\Company;
use App\Models\Listing;
use App\Models\Region;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** The faults from the code audit of 26 December 2026, tickets CAR-170 to CAR-196. */
class AuditFixesTest extends TestCase
{
    use RefreshDatabase;

    private VehicleBrand $brand;

    private VehicleModel $model;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->brand = VehicleBrand::query()->create(['name' => 'Fixbrand', 'slug' => 'fixbrand']);
        $this->model = VehicleModel::query()->create(['brand_id' => $this->brand->id, 'name' => 'Fixmodel', 'slug' => 'fixmodel', 'type' => 'model']);
    }

    public function test_the_cars_in_the_sitemap_open(): void
    {
        $car = $this->car(User::factory()->create());

        $this->get('/sitemap.xml')->assertOk()->assertSee('<loc>'.route('listings.show', $car).'</loc>', false);
        $this->get(route('listings.show', $car))->assertOk();
    }

    public function test_the_next_pages_of_a_brand_and_a_model_show_the_other_cars(): void
    {
        $seller = User::factory()->create();
        $cars = collect(range(0, 24))->map(fn (int $i) => $this->car($seller, ['published_at' => now()->subMinutes($i)]));

        foreach ([route('catalog.brand', 'fixbrand'), route('catalog.model', ['fixbrand', 'fixmodel'])] as $page) {
            $this->get($page)->assertOk()->assertSee($cars->first()->slug)->assertDontSee($cars->last()->slug);
            $this->get($page.'?page=2')->assertOk()
                ->assertSee($cars->last()->slug)
                ->assertDontSee($cars->first()->slug)
                ->assertSee('rel="canonical" href="'.$page.'?page=2"', false);
            $this->get($page.'?page=9')->assertRedirect($page.'?page=2');
        }
    }

    // helpers

    /** @param  array<string, mixed>  $extra */
    private function car(User $seller, array $extra = []): Listing
    {
        return Listing::query()->create([
            'user_id' => $seller->id,
            'brand_id' => $this->brand->id,
            'model_id' => $this->model->id,
            'region_id' => Region::query()->firstOrCreate(['slug' => 'sofia'], ['name_bg' => 'София', 'name_en' => 'Sofia', 'sort_order' => 1])->id,
            'title' => 'Audit car',
            'slug' => 'audit-'.str()->lower(str()->random(10)),
            'status' => ListingStatus::Published,
            'price' => 12000,
            'year' => 2018,
            'published_at' => now(),
            'expires_at' => now()->addMonths(6),
            ...$extra,
        ]);
    }

    private function dealer(int $balance = 0): User
    {
        $user = User::factory()->create([
            'account_type' => AccountType::Company,
            'onboarding_completed_at' => now(),
            'wallet_balance_cents' => $balance,
        ]);
        Company::query()->create(['user_id' => $user->id, 'name' => 'Къща '.$user->id, 'slug' => 'kashta-'.$user->id]);

        return $user->fresh();
    }
}

<?php

namespace Tests\Feature;

use App\Enums\ListingStatus;
use App\Enums\TenderStatus;
use App\Mail\SavedSearchAlertMail;
use App\Models\Listing;
use App\Models\SavedSearch;
use App\Models\Tender;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use App\Services\ListingLifecycle;
use App\Services\SavedSearchAlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SavedSearchAlertsTest extends TestCase
{
    use RefreshDatabase;

    private VehicleBrand $brand;

    private VehicleModel $model;

    private User $seller;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->brand = VehicleBrand::query()->create(['name' => 'BMW', 'slug' => 'bmw']);
        $this->model = VehicleModel::query()->create(['brand_id' => $this->brand->id, 'name' => 'X5', 'slug' => 'x5', 'type' => 'model']);
        $this->seller = User::factory()->create();
        $this->buyer = User::factory()->create();
    }

    #[Test]
    public function test_a_new_saved_search_is_silent_until_a_new_car_matches(): void
    {
        $this->car('Old one');
        $this->car('Old two');
        $this->travel(1)->hours();
        $search = $this->saveSearch();

        $this->assertSame(2, $search->last_match_count);
        $this->assertSame(0, $this->check());

        $new = $this->car('Fresh');
        $this->assertSame(1, $this->check());
        $this->assertMailed([$new], total: 3);

        $this->assertSame(0, $this->check());
        $this->assertSame(3, $search->fresh()->last_match_count);
    }

    #[Test]
    public function test_three_new_cars_after_four_sold_ones_are_the_three_in_the_mail(): void
    {
        $old = collect(range(1, 10))->map(fn (int $n) => $this->car('Old '.$n));
        $this->travel(1)->hours();
        $this->saveSearch();

        $old->take(4)->each(fn (Listing $car) => $car->markSold());
        $new = [$this->car('New 1'), $this->car('New 2'), $this->car('New 3')];

        $this->assertSame(1, $this->check());
        $this->assertMailed($new, total: 9);
    }

    #[Test]
    public function test_an_auction_search_names_only_auctions(): void
    {
        $this->saveSearch(['pricing_type' => 'auction']);
        $this->car('Normal ad');
        $this->assertSame(0, $this->check());

        $this->car('Another normal ad');
        $auction = $this->car('Auction ad', [
            'pricing_type' => 'auction', 'auction_start_price' => 9000, 'auction_ends_at' => now()->addDays(5),
        ]);

        $this->assertSame(1, $this->check());
        $this->assertMailed([$auction], total: 1);
    }

    #[Test]
    public function test_a_search_on_the_auctions_page_names_what_that_page_lists(): void
    {
        SavedSearch::query()->create([
            'user_id' => $this->buyer->id, 'name' => 'Auctions', 'filters' => ['scope' => 'auctions'], 'alert_enabled' => true,
        ]);
        $this->car('Normal ad');
        $tender = Tender::query()->create([
            'user_id' => $this->seller->id, 'status' => TenderStatus::Active, 'brand_id' => $this->brand->id,
            'model_id' => $this->model->id, 'year' => 2020, 'starting_price' => 5000, 'duration_days' => 7,
            'starts_at' => now(), 'ends_at' => now()->addDays(7),
        ]);

        $this->assertSame(1, $this->check());
        Mail::assertSent(SavedSearchAlertMail::class, function (SavedSearchAlertMail $mail) use ($tender) {
            $mail->assertSeeInHtml(route('tenders.show', $tender), false);

            return $mail->newCars->count() === 1 && $mail->newCars->first()->is($tender);
        });
    }

    #[Test]
    public function test_bumps_new_prices_and_returning_ads_do_not_make_an_old_car_new(): void
    {
        $bumped = $this->car('Bumped');
        $cheaper = $this->car('Cheaper', ['price' => 20000]);
        $returned = $this->car('Returned');
        $returned->archive();
        $this->travel(1)->hours();
        $this->saveSearch(['price_to' => 15000]);

        $lifecycle = app(ListingLifecycle::class);
        $lifecycle->setPrices(100, 100);
        $this->seller->forceFill(['wallet_balance_cents' => 10000])->save();
        $lifecycle->bump($this->seller, $bumped);
        $cheaper->update(['price' => 14000]);
        $returned->publish();

        $this->assertTrue($bumped->fresh()->published_at->gt($bumped->fresh()->first_published_at));
        $this->assertSame(0, $this->check());
        Mail::assertNotSent(SavedSearchAlertMail::class);
    }

    #[Test]
    public function test_a_car_published_minutes_before_a_check_waits_for_the_next_one(): void
    {
        $this->saveSearch();
        $this->travel(1)->hours();
        $car = $this->car('Just now');

        $this->assertSame(0, app(SavedSearchAlertService::class)->notifyDue());
        $this->assertSame(1, $this->check());
        $this->assertMailed([$car], total: 1);
        $this->assertSame(0, $this->check());
    }

    #[Test]
    public function test_turning_alerts_on_again_starts_from_that_moment(): void
    {
        $search = $this->saveSearch();
        $this->actingAs($this->buyer)->post(route('saved-searches.toggle-alert', $search));
        $this->car('While it was off');
        $this->travel(2)->hours();
        $this->actingAs($this->buyer)->post(route('saved-searches.toggle-alert', $search));

        $this->assertTrue($search->fresh()->alert_enabled);
        $this->assertSame(0, $this->check());
    }

    #[Test]
    public function test_a_failed_mail_is_tried_again_and_does_not_stop_the_others(): void
    {
        $this->saveSearch();
        $other = User::factory()->create();
        SavedSearch::query()->create([
            'user_id' => $other->id, 'name' => 'Second', 'filters' => ['brand_id' => $this->brand->id], 'alert_enabled' => true,
        ]);
        $this->car('Fresh');
        $this->travel(1)->hours();

        $working = Mail::getFacadeRoot();
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('The mail server is down.'));
        Mail::shouldReceive('to')->once()->andReturnUsing(fn ($user) => $working->to($user));
        $this->assertSame(1, app(SavedSearchAlertService::class)->notifyDue());

        Mail::swap($working);
        $this->assertSame(1, $this->check());
        Mail::assertSent(SavedSearchAlertMail::class, fn ($mail) => $mail->hasTo($this->buyer->email));
        Mail::assertSent(SavedSearchAlertMail::class, fn ($mail) => $mail->hasTo($other->email));
        Mail::assertSentCount(2);
    }

    /** @param  array<string, mixed>  $filters */
    private function saveSearch(array $filters = []): SavedSearch
    {
        $this->actingAs($this->buyer)->post(route('saved-searches.store'), [
            'scope' => 'listings', 'name' => 'BMW', 'brand_id' => $this->brand->id, ...$filters,
        ])->assertSessionHas('success');

        return SavedSearch::query()->latest('id')->firstOrFail();
    }

    /** The hourly check, an hour later. */
    private function check(): int
    {
        $this->travel(1)->hours();

        return app(SavedSearchAlertService::class)->notifyDue();
    }

    /** @param  list<Listing>  $cars */
    private function assertMailed(array $cars, int $total): void
    {
        Mail::assertSentCount(1);
        Mail::assertSent(SavedSearchAlertMail::class, function (SavedSearchAlertMail $mail) use ($cars, $total) {
            foreach ($cars as $car) {
                $mail->assertSeeInHtml(route('listings.show', $car), false);
            }

            return $mail->newMatches === count($cars)
                && $mail->totalMatches === $total
                && $mail->newCars->pluck('id')->sort()->values()->all() === collect($cars)->pluck('id')->sort()->values()->all();
        });
    }

    /** @param  array<string, mixed>  $data */
    private function car(string $name, array $data = []): Listing
    {
        $car = Listing::query()->create([
            'user_id' => $this->seller->id, 'brand_id' => $this->brand->id, 'model_id' => $this->model->id,
            'ad_name' => $name, 'price' => 10000, 'currency' => 'EUR', 'year' => 2020, 'mileage' => 90000,
            'status' => ListingStatus::Draft, ...$data,
        ]);
        $car->publish();

        return $car;
    }
}

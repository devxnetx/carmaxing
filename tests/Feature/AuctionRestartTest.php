<?php

namespace Tests\Feature;

use App\Enums\ListingStatus;
use App\Mail\AuctionNoticeMail;
use App\Models\Listing;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AuctionRestartTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private User $bidder;

    private Listing $car;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seller = User::factory()->create(['onboarding_completed_at' => now()]);
        $this->bidder = User::factory()->create(['onboarding_completed_at' => now()]);
        $brand = VehicleBrand::query()->create(['name' => 'Bidbrand', 'slug' => 'bidbrand']);
        $model = VehicleModel::query()->create(['brand_id' => $brand->id, 'name' => 'Bidmodel', 'slug' => 'bidmodel']);
        $this->car = new Listing;
        $this->car->forceFill([
            'user_id' => $this->seller->id,
            'brand_id' => $brand->id,
            'model_id' => $model->id,
            'title' => 'Bid car',
            'slug' => 'bid-car',
            'status' => ListingStatus::Published,
            'pricing_type' => 'auction',
            'price' => 5000,
            'auction_start_price' => 5000,
            'auction_ends_at' => now()->addDays(3),
            'currency' => 'EUR',
            'year' => 2020,
            'mileage' => 50000,
            'fuel_type' => 'diesel',
            'transmission' => 'manual',
            'published_at' => now()->subDays(11),
            'expires_at' => now()->addMonths(3),
        ])->save();
    }

    public function test_an_auction_without_bids_starts_again(): void
    {
        $this->travel(4)->days();

        $this->actingAs($this->seller)->get('/dashboard?section=listings')->assertSee(route('listings.auction-restart.show', $this->car));
        $this->actingAs($this->seller)->get(route('listings.auction-restart.show', $this->car))->assertOk();
        $this->actingAs($this->seller)->post(route('listings.auction-restart', $this->car))->assertSessionHas('success');

        $this->assertFreshAuction();
        Mail::assertNothingSent();
    }

    public function test_an_ended_auction_with_bids_starts_again_from_the_app(): void
    {
        $this->bid(6000);

        $this->actingAs($this->seller, 'sanctum')->getJson('/api/app/my/listings')->assertJsonPath('data.0.can_restart_auction', false);
        $this->actingAs($this->seller, 'sanctum')->postJson("/api/app/my/listings/{$this->car->id}/restart-auction")->assertStatus(422);
        $this->assertSame(1, $this->car->bids()->count());

        $this->travel(4)->days();

        $this->actingAs($this->seller, 'sanctum')->getJson('/api/app/my/listings')->assertJsonPath('data.0.can_restart_auction', true);
        $this->actingAs($this->bidder, 'sanctum')->postJson("/api/app/my/listings/{$this->car->id}/restart-auction")->assertNotFound();
        $this->actingAs($this->seller, 'sanctum')->postJson("/api/app/my/listings/{$this->car->id}/restart-auction")->assertOk();

        $this->assertFreshAuction();
        $this->assertTold('restarted');
        $this->bid(5000);
    }

    public function test_an_ended_auction_with_bids_can_become_a_fixed_price(): void
    {
        $this->bid(6000);
        $this->save(['pricing_type' => 'fixed', 'price' => 7000])->assertSessionHasErrors('pricing_type');
        $this->save(['pricing_type' => null, 'price' => 7000])->assertSessionHasErrors('pricing_type');

        $this->travel(4)->days();

        // Fixing the text keeps the bids, because the seller can still accept one.
        $this->save(['pricing_type' => 'auction', 'price' => 5000, 'description' => 'New text'])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->car->bids()->count());
        $this->save(['pricing_type' => 'auction', 'price' => 5000, 'mileage' => 10])->assertSessionHasErrors('mileage');

        $this->save(['pricing_type' => 'fixed', 'price' => 7000, 'mileage' => 51000])->assertSessionHasNoErrors();
        $this->car->refresh();
        $this->assertSame('fixed', $this->car->pricing_type);
        $this->assertSame(7000, (int) $this->car->price);
        $this->assertSame(0, $this->car->bids()->count());
        $this->assertTold('dropped');

        $this->save(['pricing_type' => 'fixed', 'price' => 6500, 'mileage' => 51000])->assertSessionHasNoErrors();
    }

    public function test_a_car_sold_to_a_bidder_goes_back_on_sale_without_the_old_bids(): void
    {
        $this->bid(6000);
        $this->actingAs($this->seller)->post(route('listings.bids.accept', [$this->car, $this->car->bids()->first()]))->assertRedirect();
        $this->assertSame(ListingStatus::Sold, $this->car->refresh()->status);

        $this->actingAs($this->seller)->post(route('listings.unarchive', $this->car))->assertSessionHas('success');

        $this->assertFreshAuction();
        $this->save(['pricing_type' => 'fixed', 'price' => 7000])->assertSessionHasNoErrors();
    }

    public function test_a_cancelled_auction_starts_from_the_beginning_when_restored(): void
    {
        $this->bid(6000);
        $this->car->refresh()->archive('Stopped');
        $this->travel(1)->days();

        $this->actingAs($this->seller, 'sanctum')->postJson("/api/app/my/listings/{$this->car->id}/publish")->assertOk();

        $this->assertFreshAuction();
    }

    public function test_renewing_an_archived_auction_also_starts_it_from_the_beginning(): void
    {
        $this->bid(6000);
        $this->car->refresh()->archive('Stopped');

        $this->actingAs($this->seller)->post(route('listings.renew', $this->car))->assertSessionHas('success');

        $this->assertFreshAuction();
    }

    private function assertFreshAuction(): void
    {
        $this->car->refresh();
        $this->assertTrue($this->car->auctionIsOpen());
        $this->assertNull($this->car->accepted_bid_id);
        $this->assertSame(0, $this->car->bids()->count());
        $this->assertSame(5000, (int) $this->car->price);
        $this->assertEqualsWithDelta(14 * 86400, now()->diffInSeconds($this->car->auction_ends_at), 5);
        $this->assertNull($this->car->auction_closed_notified_at);
    }

    private function assertTold(string $kind): void
    {
        Mail::assertSent(AuctionNoticeMail::class, fn (AuctionNoticeMail $mail) => $mail->kind === $kind && $mail->hasTo($this->bidder->email));
    }

    private function bid(int $amount): void
    {
        $this->actingAs($this->bidder)->post(route('listings.bids.store', $this->car), ['amount' => $amount])->assertSessionHasNoErrors();
    }

    /** @param  array<string, mixed>  $values */
    private function save(array $values)
    {
        return $this->actingAs($this->seller)->put(route('listings.update', $this->car), [
            'brand_id' => $this->car->brand_id,
            'model_id' => $this->car->model_id,
            'currency' => 'EUR',
            'year' => 2020,
            'mileage' => 50000,
            'fuel_type' => 'diesel',
            'transmission' => 'manual',
            'location_type' => 'abroad',
            'country_code' => 'DE',
            'city' => 'Berlin',
            ...$values,
        ]);
    }
}

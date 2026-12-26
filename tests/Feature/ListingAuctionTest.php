<?php

namespace Tests\Feature;

use App\Enums\ListingStatus;
use App\Mail\AuctionNoticeMail;
use App\Models\Listing;
use App\Models\ListingBid;
use App\Models\Region;
use App\Models\User;
use App\Models\VehicleModel;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ListingAuctionTest extends TestCase
{
    use RefreshDatabase;

    public function test_auction_listing_accepts_bids_and_a_lower_offer(): void
    {
        [$seller, $listing] = $this->auctionListing();
        $lowBidder = User::factory()->create(['phone' => '0888000002', 'name' => 'Low Bidder']);
        $highBidder = User::factory()->create(['phone' => '0888000003', 'name' => 'High Bidder']);

        $this->assertSame('auction', $listing->pricing_type);
        $this->assertSame(5000, (int) $listing->auction_start_price);
        $this->assertSame(5000, (int) $listing->price);
        $this->assertTrue($listing->auction_ends_at->between(now()->addDays(13), now()->addDays(15)));

        $show = route('listings.show', $listing);
        auth()->logout();

        $this->get($show)
            ->assertOk()
            ->assertSee(__('messages.login_to_bid'), false)
            ->assertSee(__('messages.auction_days'), false)
            ->assertSee('auction-clock--view', false)
            ->assertSee('auction-bid-row', false)
            ->assertDontSee(__('messages.leasing'), false)
            ->assertDontSee('0888000002', false);

        $this->actingAs($lowBidder)
            ->from($show)
            ->post(route('listings.bids.store', $listing), ['amount' => 4999])
            ->assertRedirect($show)
            ->assertSessionHasErrors('amount');

        $this->actingAs($lowBidder)
            ->from($show)
            ->post(route('listings.bids.store', $listing), ['amount' => 5000])
            ->assertRedirect($show)
            ->assertSessionHas('success');

        $listing->refresh();
        $this->assertSame(5000, (int) $listing->price);

        $this->actingAs($highBidder)
            ->from($show)
            ->post(route('listings.bids.store', $listing), ['amount' => 5000])
            ->assertSessionHasErrors('amount');

        $this->actingAs($highBidder)
            ->from($show)
            ->post(route('listings.bids.store', $listing), ['amount' => 6000])
            ->assertSessionHas('success');

        $this->actingAs($seller)
            ->from($show)
            ->post(route('listings.bids.store', $listing), ['amount' => 7000])
            ->assertSessionHasErrors('amount');

        $lowBid = ListingBid::query()->where('user_id', $lowBidder->id)->firstOrFail();
        $listing->refresh();
        $this->assertSame(6000, (int) $listing->price);

        Carbon::setTestNow($listing->auction_ends_at->copy()->subDays(12)->subHours(13)->subMinutes(2)->subSeconds(3));
        $secondsLeft = (int) abs(now()->diffInSeconds($listing->auction_ends_at));
        $plainCountdown = intdiv($secondsLeft, 86400).' '.__('messages.auction_days')
            .' '.intdiv($secondsLeft % 86400, 3600).' '.__('messages.auction_hours')
            .' '.intdiv($secondsLeft % 3600, 60).' '.__('messages.auction_minutes')
            .' '.($secondsLeft % 60).' '.__('messages.auction_seconds');
        $this->assertSame('12 '.__('messages.auction_days').' 13 '.__('messages.auction_hours').' 2 '.__('messages.auction_minutes').' 3 '.__('messages.auction_seconds'), $plainCountdown);
        $bidAgo = $lowBid->created_at->locale(app()->getLocale())->diffForHumans();

        $this->actingAs($seller)->get($show)
            ->assertOk()
            ->assertSee('0888000002', false)
            ->assertSee($bidAgo, false)
            ->assertSee(__('messages.bid_accept'), false)
            ->assertSee('auction-accept', false)
            ->assertSee('M20 6 9 17l-5-5', false)
            ->assertSee('class="auction-clock-plain"', false)
            ->assertSee($plainCountdown, false)
            ->assertDontSee('class="auction-clock auction-clock--view"', false);

        $this->actingAs($highBidder)->get($show)
            ->assertOk()
            ->assertDontSee('0888000002', false)
            ->assertSee('class="auction-clock auction-clock--view"', false)
            ->assertDontSee('class="auction-clock-plain"', false);

        Carbon::setTestNow();

        $this->actingAs($seller)
            ->from($show)
            ->post(route('listings.bids.accept', [$listing, $lowBid]))
            ->assertRedirect($show)
            ->assertSessionHas('success');

        $listing->refresh();
        $this->assertSame($lowBid->id, (int) $listing->accepted_bid_id);
        $this->assertSame(5000, (int) $listing->price);
        $this->assertSame(ListingStatus::Sold, $listing->status);
        $this->assertNotNull($listing->archived_at);
        $this->assertNotNull($lowBid->fresh()->accepted_at);

        $this->actingAs($highBidder)
            ->from($show)
            ->post(route('listings.bids.store', $listing), ['amount' => 8000])
            ->assertSessionHasErrors('amount');

        $endsAt = $listing->auction_ends_at->getTimestamp();
        $this->actingAs($seller)->put(route('listings.update', $listing), $this->payload($listing, [
            'pricing_type' => 'auction',
            'price' => 5000,
        ]))->assertRedirect();
        $fresh = $listing->fresh();
        $this->assertSame($endsAt, $fresh->auction_ends_at->getTimestamp());
        $this->assertSame(5000, (int) $fresh->price);
        $this->assertSame(ListingStatus::Sold, $fresh->status);
    }

    public function test_guest_cannot_post_a_bid_and_search_filters_pricing_type(): void
    {
        [$seller, $listing] = $this->auctionListing();
        auth()->logout();

        $this->post(route('listings.bids.store', $listing), ['amount' => 5000])
            ->assertRedirect(route('login'));

        $this->actingAs($seller)->post('/listings', $this->payload($listing, [
            ...$this->requiredAdFacts(),
            'pricing_type' => 'negotiable',
            'price' => '',
            'car_variant' => 'NegotiableCar',
        ]))->assertRedirect();

        $this->get(route('search', ['pricing_type' => 'auction']))
            ->assertOk()
            ->assertSee($listing->composeDisplayTitle(), false)
            ->assertSee('auction-clock--card', false)
            ->assertSee(__('messages.auction_hours'), false);

        $cards = $this->getJson('/api/app/listings?pricing_type=auction')
            ->assertOk()
            ->json('data');
        $this->assertNotEmpty($cards[0]['auction_ends_at'] ?? null);
        $this->assertSame('auction', $cards[0]['pricing_type'] ?? null);

        $listing->update(['auction_ends_at' => now()->subMinute()]);
        $this->get(route('search', ['pricing_type' => 'auction']))
            ->assertOk()
            ->assertDontSee($listing->composeDisplayTitle(), false);
        $closedCards = $this->getJson('/api/app/listings?pricing_type=auction')->json('data');
        $this->assertFalse(collect($closedCards)->contains(fn ($row) => ($row['id'] ?? null) === $listing->id));

        $negotiable = Listing::query()->where('pricing_type', 'negotiable')->firstOrFail();
        $this->get(route('search', ['pricing_type' => 'negotiable']))
            ->assertOk()
            ->assertSee($negotiable->composeDisplayTitle(), false)
            ->assertDontSee($listing->composeDisplayTitle(), false);

        $this->get(route('search', ['pricing_type' => 'priced']))
            ->assertOk()
            ->assertDontSee($listing->composeDisplayTitle(), false)
            ->assertDontSee($negotiable->composeDisplayTitle(), false);
    }

    public function test_app_and_admin_can_see_auction_bids(): void
    {
        [$seller, $listing] = $this->auctionListing();
        $bidder = User::factory()->create(['phone' => '0888000004', 'name' => 'App Bidder']);
        auth()->logout();

        $this->postJson('/api/app/listings/'.$listing->id.'/bids', ['amount' => 5100])
            ->assertUnauthorized();

        Sanctum::actingAs($bidder);
        $this->postJson('/api/app/listings/'.$listing->id.'/bids', ['amount' => 4999])
            ->assertStatus(422);
        $this->postJson('/api/app/listings/'.$listing->id.'/bids', ['amount' => 5100])
            ->assertOk()
            ->assertJsonPath('current_price', 5100);

        $this->getJson('/api/app/listings/'.$listing->id)
            ->assertOk()
            ->assertJsonPath('data.pricing_type', 'auction')
            ->assertJsonPath('data.leasing', null)
            ->assertJsonPath('data.bids', [])
            ->assertJsonPath('data.owned', false);

        Sanctum::actingAs($seller);
        $storedBid = ListingBid::query()->where('user_id', $bidder->id)->firstOrFail();
        Carbon::setTestNow($storedBid->created_at->copy()->addMinutes(5));
        $bidAgo = $storedBid->created_at->locale(app()->getLocale())->diffForHumans();
        $this->getJson('/api/app/listings/'.$listing->id)
            ->assertOk()
            ->assertJsonPath('data.owned', true)
            ->assertJsonPath('data.bids.0.user.phone', '0888000004')
            ->assertJsonPath('data.bids.0.amount', 5100)
            ->assertJsonPath('data.bids.0.ago', $bidAgo);
        Carbon::setTestNow();

        $bidId = ListingBid::query()->where('user_id', $bidder->id)->value('id');
        $this->postJson('/api/app/listings/'.$listing->id.'/bids/'.$bidId.'/accept')
            ->assertOk()
            ->assertJsonPath('accepted_bid_id', $bidId);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)
            ->get(route('admin.listings.index'))
            ->assertOk()
            ->assertSee(__('messages.auction_badge'), false);

        $this->actingAs($admin)
            ->get(route('admin.listings.edit', $listing))
            ->assertOk()
            ->assertSee('0888000004', false)
            ->assertSee('App Bidder', false)
            ->assertSee(__('messages.auction_bids'), false);
    }

    public function test_auction_state_polls_price_for_everyone_and_offers_for_the_seller(): void
    {
        [$seller, $listing] = $this->auctionListing();
        $bidder = User::factory()->create(['phone' => '0888000005', 'name' => 'Live Bidder']);
        auth()->logout();
        Carbon::setTestNow(now());

        $this->actingAs($bidder)
            ->post(route('listings.bids.store', $listing), ['amount' => 6400])
            ->assertRedirect();
        auth()->logout();

        $views = (int) $listing->fresh()->views_count;
        $state = route('listings.auction-state', $listing);

        $this->getJson($state)
            ->assertOk()
            ->assertJsonPath('price', 6400)
            ->assertJsonPath('bids', null)
            ->assertJsonPath('auction.open', true)
            ->assertJsonPath('notice', null)
            ->assertJsonPath('poll_interval_ms', 15000)
            ->assertJsonPath('price_label', '6,400 '.__('messages.eur'));

        $this->assertSame($views, (int) $listing->fresh()->views_count);

        $this->get(route('listings.show', $listing))
            ->assertOk()
            ->assertSee('data-auction-live', false)
            ->assertSee($state, false)
            ->assertSee('data-auction-price', false);

        $this->assertSame($views + 1, (int) $listing->fresh()->views_count);
        $this->getJson($state)->assertOk();
        $this->assertSame($views + 1, (int) $listing->fresh()->views_count);

        $sellerState = $this->actingAs($seller)->getJson($state)
            ->assertOk()
            ->assertJsonPath('bids.0.user.phone', '0888000005')
            ->assertJsonPath('bids.0.user.name', 'Live Bidder')
            ->assertJsonPath('bids.0.amount', 6400);
        $this->assertMatchesRegularExpression('/\d/', (string) $sellerState->json('bids.0.ago'));

        auth()->logout();
        $this->getJson('/api/app/listings/'.$listing->id.'/auction')
            ->assertOk()
            ->assertJsonPath('data.bids', null)
            ->assertJsonPath('data.price', 6400);

        Sanctum::actingAs($seller);
        $this->getJson('/api/app/listings/'.$listing->id.'/auction')
            ->assertOk()
            ->assertJsonPath('data.bids.0.user.phone', '0888000005')
            ->assertJsonPath('data.poll_interval_ms', 15000);

        Carbon::setTestNow($listing->fresh()->auction_ends_at->copy()->subSeconds(90));
        $this->getJson($state)
            ->assertOk()
            ->assertJsonPath('poll_interval_ms', 2000);

        Carbon::setTestNow($listing->fresh()->auction_ends_at->copy()->addMinute());
        $this->app['auth']->forgetGuards();
        $this->getJson($state)
            ->assertOk()
            ->assertJsonPath('auction.open', false)
            ->assertJsonPath('notice.tone', 'ended')
            ->assertJsonPath('notice.text', __('messages.auction_over_pending'));

        $this->actingAs($seller)->getJson($state)
            ->assertOk()
            ->assertJsonPath('auction.open', false)
            ->assertJsonPath('notice.tone', 'ended')
            ->assertJsonPath('notice.text', __('messages.auction_closed_seller'));

        $bidId = ListingBid::query()->where('user_id', $bidder->id)->value('id');
        $this->actingAs($seller)
            ->post(route('listings.bids.accept', [$listing, $bidId]))
            ->assertRedirect();

        $this->getJson($state)
            ->assertOk()
            ->assertJsonPath('auction.open', false)
            ->assertJsonPath('auction.accepted', true)
            ->assertJsonPath('poll_interval_ms', 0)
            ->assertJsonPath('notice', null);

        $this->app['auth']->forgetGuards();
        $this->actingAs($bidder)->getJson($state)
            ->assertOk()
            ->assertJsonPath('notice.tone', 'win')
            ->assertJsonPath('notice.text', __('messages.auction_you_won'))
            ->assertJsonPath('bids', null);

        $this->actingAs(User::factory()->create())->getJson($state)
            ->assertOk()
            ->assertJsonPath('notice.tone', 'ended')
            ->assertJsonPath('notice.text', __('messages.auction_seller_accepted'))
            ->assertJsonPath('bids', null);

        Carbon::setTestNow();

        $listing->update(['pricing_type' => 'fixed', 'accepted_bid_id' => null]);
        $this->getJson(route('listings.auction-state', $listing))->assertNotFound();
    }

    public function test_a_late_bid_adds_two_minutes_and_an_early_bid_does_not(): void
    {
        [, $listing] = $this->auctionListing();
        $bidder = User::factory()->create();
        Carbon::setTestNow(now());

        $listing->update(['auction_ends_at' => now()->addMinutes(10)]);
        $this->actingAs($bidder)->post(route('listings.bids.store', $listing), ['amount' => 5100])->assertRedirect();
        $this->assertSame(now()->addMinutes(10)->getTimestamp(), $listing->fresh()->auction_ends_at->getTimestamp());

        $endsAt = now()->addSeconds(90);
        $listing->update(['auction_ends_at' => $endsAt]);
        $this->actingAs($bidder)->post(route('listings.bids.store', $listing), ['amount' => 5200])->assertRedirect();
        $this->assertSame($endsAt->copy()->addMinutes(2)->getTimestamp(), $listing->fresh()->auction_ends_at->getTimestamp());

        Carbon::setTestNow();
    }

    public function test_auction_mail_goes_to_the_seller_the_outbid_bidder_and_the_winner(): void
    {
        [$seller, $listing] = $this->auctionListing();
        $lowBidder = User::factory()->create(['locale' => 'en']);
        $highBidder = User::factory()->create(['locale' => 'bg']);
        Mail::fake();

        $this->actingAs($lowBidder)->post(route('listings.bids.store', $listing), ['amount' => 5100])->assertRedirect();
        $this->actingAs($highBidder)->post(route('listings.bids.store', $listing), ['amount' => 6200])->assertRedirect();

        Mail::assertSent(AuctionNoticeMail::class, function (AuctionNoticeMail $mail) use ($seller) {
            return $mail->kind === 'new_bid' && $mail->hasTo($seller->email);
        });
        Mail::assertSent(AuctionNoticeMail::class, function (AuctionNoticeMail $mail) use ($lowBidder) {
            return $mail->kind === 'outbid' && $mail->hasTo($lowBidder->email) && $mail->amount === 6200;
        });
        Mail::assertNotSent(AuctionNoticeMail::class, function (AuctionNoticeMail $mail) use ($highBidder) {
            return $mail->kind === 'outbid' && $mail->hasTo($highBidder->email);
        });

        $lowBid = ListingBid::query()->where('user_id', $lowBidder->id)->firstOrFail();
        $this->actingAs($seller)->post(route('listings.bids.accept', [$listing, $lowBid]))->assertRedirect();

        Mail::assertSent(AuctionNoticeMail::class, function (AuctionNoticeMail $mail) use ($lowBidder) {
            return $mail->kind === 'you_won' && $mail->hasTo($lowBidder->email) && $mail->amount === 5100;
        });
        Mail::assertSent(AuctionNoticeMail::class, function (AuctionNoticeMail $mail) use ($highBidder) {
            return $mail->kind === 'accepted_other' && $mail->hasTo($highBidder->email);
        });

        $this->assertSame(
            'The auction for :vehicle has ended. You can still accept an offer. You can also start the auction again without the old offers, or choose another kind of price.',
            trans('messages.auction_mail_closed_seller', [], 'en'),
        );
        $this->assertSame(
            'Търгът за :vehicle приключи. Все още можете да приемете оферта. Можете и да пуснете търга отново без старите оферти или да изберете друг вид цена.',
            trans('messages.auction_mail_closed_seller', [], 'bg'),
        );
        $this->assertSame(
            'The auction has ended. You can still accept an offer, or start the auction again without the old offers.',
            trans('messages.auction_closed_seller', [], 'en'),
        );
        $this->assertSame(
            'Търгът приключи. Все още можете да приемете оферта или да пуснете търга отново без старите оферти.',
            trans('messages.auction_closed_seller', [], 'bg'),
        );
    }

    public function test_ending_and_closed_auction_emails_are_sent_once_and_the_car_stays_published(): void
    {
        [$seller, $listing] = $this->auctionListing();
        $bidder = User::factory()->create();
        $this->actingAs($bidder)->post(route('listings.bids.store', $listing), ['amount' => 5300])->assertRedirect();

        Mail::fake();
        Carbon::setTestNow(now());
        $listing->update(['auction_ends_at' => now()->addMinutes(30)]);

        $this->artisan('auctions:notify')->assertSuccessful();
        $this->artisan('auctions:notify')->assertSuccessful();

        Mail::assertSent(AuctionNoticeMail::class, function (AuctionNoticeMail $mail) use ($seller) {
            return $mail->kind === 'ending_soon' && $mail->hasTo($seller->email);
        });
        Mail::assertSent(AuctionNoticeMail::class, function (AuctionNoticeMail $mail) use ($bidder) {
            return $mail->kind === 'ending_soon' && $mail->hasTo($bidder->email);
        });
        Mail::assertSent(AuctionNoticeMail::class, 2);
        $this->assertNotNull($listing->fresh()->auction_ending_notified_at);

        $listing->update(['auction_ends_at' => now()->subMinute()]);
        $this->artisan('auctions:notify')->assertSuccessful();
        $this->artisan('auctions:notify')->assertSuccessful();

        Mail::assertSent(AuctionNoticeMail::class, function (AuctionNoticeMail $mail) use ($seller) {
            return $mail->kind === 'closed_seller' && $mail->hasTo($seller->email);
        });
        Mail::assertSent(AuctionNoticeMail::class, function (AuctionNoticeMail $mail) use ($bidder) {
            return $mail->kind === 'closed_bidder' && $mail->hasTo($bidder->email);
        });
        Mail::assertSent(AuctionNoticeMail::class, 4);

        $listing->refresh();
        $this->assertSame(ListingStatus::Published, $listing->status);
        $this->assertNull($listing->accepted_bid_id);
        $this->assertNotNull($listing->auction_closed_notified_at);

        Carbon::setTestNow();
    }

    public function test_the_owner_can_mark_a_listing_sold_from_the_website(): void
    {
        [$seller, $listing] = $this->auctionListing();

        $this->actingAs($seller)->get(route('listings.show', $listing))
            ->assertOk()
            ->assertSee(__('messages.mark_sold'), false)
            ->assertSee('M10 13h4', false)
            ->assertSee('m8.5 12.5 2.5 2.5 4.5-5', false)
            ->assertDontSee(__('messages.auction_cancel_reason'), false);
        $this->actingAs($seller)->get(route('dashboard'))
            ->assertOk()
            ->assertSee(__('messages.mark_sold'), false)
            ->assertSee('m8.5 12.5 2.5 2.5 4.5-5', false)
            ->assertDontSee(__('messages.auction_cancel_reason'), false);

        $this->actingAs(User::factory()->create())
            ->post(route('listings.sold', $listing))
            ->assertForbidden();

        $this->actingAs($seller)
            ->post(route('listings.sold', $listing))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('success', __('messages.listing_sold'));

        $listing->refresh();
        $this->assertSame(ListingStatus::Sold, $listing->status);
        $this->assertNotNull($listing->archived_at);

        $this->actingAs($seller)
            ->post(route('listings.sold', $listing))
            ->assertForbidden();
    }

    public function test_an_impossible_bid_is_refused_and_a_far_higher_bid_must_be_confirmed(): void
    {
        [$seller, $listing] = $this->auctionListing();
        $bidder = User::factory()->create();
        $show = route('listings.show', $listing);

        $this->actingAs($bidder)
            ->from($show)
            ->post(route('listings.bids.store', $listing), ['amount' => 9999999999])
            ->assertRedirect($show)
            ->assertSessionHasErrors('amount');

        $this->assertSame(0, $listing->bids()->count());

        $this->actingAs($bidder)
            ->from($show)
            ->post(route('listings.bids.store', $listing), ['amount' => 5000])
            ->assertSessionHas('success');

        $this->actingAs($bidder)
            ->from($show)
            ->post(route('listings.bids.store', $listing), ['amount' => 10001])
            ->assertSessionHasErrors(['confirm_high_bid' => __('messages.bid_confirm_high')]);

        $this->actingAs($bidder, 'sanctum')
            ->postJson('/api/app/listings/'.$listing->id.'/bids', ['amount' => 10001])
            ->assertStatus(422)
            ->assertJsonPath('errors.confirm_high_bid.0', __('messages.bid_confirm_high'));

        $this->actingAs($bidder)
            ->from($show)
            ->post(route('listings.bids.store', $listing), [
                'amount' => 10001,
                'confirm_high_bid' => 1,
            ])
            ->assertSessionHas('success');

        $listing->refresh();
        $this->assertSame(10001, (int) $listing->price);
        $this->assertSame(5000, (int) $listing->auction_start_price);
        $this->assertNotSame($seller->id, $bidder->id);
    }

    public function test_bids_lock_the_car_and_stopping_the_auction_emails_every_bidder(): void
    {
        Mail::fake();
        [$seller, $listing] = $this->auctionListing();
        $first = User::factory()->create();
        $second = User::factory()->create();

        $this->actingAs($first)->post(route('listings.bids.store', $listing), ['amount' => 5000])->assertRedirect();
        $this->actingAs($second)->post(route('listings.bids.store', $listing), ['amount' => 5100])->assertRedirect();

        $this->actingAs($seller)
            ->from(route('listings.edit', $listing))
            ->put(route('listings.update', $listing), $this->payload($listing, [
                'pricing_type' => 'fixed',
                'price' => 4000,
                'year' => 2019,
                'mileage' => 10,
            ]))
            ->assertSessionHasErrors(['pricing_type', 'price', 'year', 'mileage']);

        $listing->refresh();
        $this->assertSame('auction', $listing->pricing_type);
        $this->assertSame(2018, (int) $listing->year);
        $this->assertSame(5100, (int) $listing->price);

        $this->actingAs($seller)
            ->put(route('listings.update', $listing), $this->payload($listing, [
                'pricing_type' => 'auction',
                'price' => 5000,
                'year' => 2018,
                'description' => 'Поправено описание.',
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $listing->refresh();
        $this->assertStringContainsString('Поправено описание.', (string) $listing->description);
        $this->assertSame(5000, (int) $listing->auction_start_price);

        $this->actingAs($seller)
            ->post(route('listings.archive', $listing), [
                'cancel_reason' => 'Колата е продадена другаде.',
            ])
            ->assertRedirect();

        $listing->refresh();
        $this->assertSame(ListingStatus::Archived, $listing->status);

        foreach ([$first, $second] as $bidder) {
            Mail::assertSent(AuctionNoticeMail::class, function (AuctionNoticeMail $mail) use ($bidder) {
                return $mail->kind === 'cancelled'
                    && $mail->reason === 'Колата е продадена другаде.'
                    && $mail->hasTo($bidder->email);
            });
        }
    }

    /** @return array{0: User, 1: Listing} */
    private function auctionListing(): array
    {
        $this->seed(CatalogSeeder::class);
        $seller = User::factory()->create(['phone' => '0888000001', 'name' => 'Seller']);

        $this->actingAs($seller)->post('/listings', $this->payload(null, [
            ...$this->requiredAdFacts(),
            'pricing_type' => 'auction',
            'price' => 5000,
            'car_variant' => 'AuctionCar',
        ]))->assertRedirect();

        $listing = Listing::query()->where('user_id', $seller->id)->firstOrFail();

        return [$seller, $listing];
    }

    /** @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(?Listing $listing, array $overrides): array
    {
        $model = VehicleModel::query()->firstOrFail();
        $region = Region::query()->where('slug', 'sofia-grad')->firstOrFail();

        return array_merge([
            'brand_id' => $listing?->brand_id ?? $model->brand_id,
            'model_id' => $listing?->model_id ?? $model->id,
            'currency' => 'EUR',
            'year' => 2018,
            'location_type' => 'bg',
            'city' => $region->id.'::София',
            'fuel_type' => 'diesel',
            'transmission' => 'manual',
            'mileage' => 120000,
        ], $overrides);
    }
}

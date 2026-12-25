<?php

namespace Tests\Feature;

use App\Enums\ListingStatus;
use App\Models\AdCampaign;
use App\Models\Listing;
use App\Models\ListingPriceChange;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use App\Services\ListingBidService;
use App\Services\NewListingsDigestService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdDatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_views_taps_messages_and_bids_leave_the_updated_date_alone(): void
    {
        Mail::fake();
        $ad = $this->ad(['pricing_type' => 'auction', 'auction_start_price' => 1000, 'auction_ends_at' => now()->addMinute()]);
        $visitor = User::factory()->create();
        $before = $ad->updated_at->toDateTimeString();
        $this->travel(30)->seconds();

        $this->get(route('listings.show', $ad))->assertOk();
        $this->getJson('/api/app/listings/'.$ad->id)->assertOk();
        $this->actingAs($visitor)->post(route('listings.phone-click', $ad))->assertNoContent();
        app(ListingBidService::class)->place($ad, $visitor, 2000);
        $this->artisan('auctions:notify');

        $ad->refresh();
        $this->assertSame(2, (int) $ad->views_count);
        $this->assertSame(1, (int) $ad->phone_clicks_count);
        $this->assertSame(2000, (int) $ad->price);
        $this->assertSame($before, $ad->updated_at->toDateTimeString());

        $ad->update(['description' => 'New tyres']);
        $this->assertNotSame($before, $ad->fresh()->updated_at->toDateTimeString());
    }

    public function test_the_car_page_shows_bulgarian_time_in_winter_and_summer(): void
    {
        foreach (['2026-01-10 08:52:00' => '10.01.2026 10:52', '2026-07-10 22:30:00' => '11.07.2026 01:30'] as $utc => $shown) {
            $this->travelTo(Carbon::parse($utc, 'UTC'));
            $this->get(route('listings.show', $this->ad()))->assertOk()->assertSee($shown);
        }
    }

    public function test_a_banner_time_is_typed_in_bulgarian_time_and_kept_in_utc(): void
    {
        $campaign = new AdCampaign;
        $campaign->starts_at = Carbon::parse('2026-07-01 06:00', 'UTC');
        $this->blade('<x-datetime-picker name="starts_at" :value="$value" />', ['value' => $campaign->starts_at])
            ->assertSee('value="2026-07-01 09:00"', false);
    }

    public function test_the_morning_mails_use_the_bulgarian_day(): void
    {
        $this->travelTo(Carbon::parse('2026-07-10 05:05', 'UTC'));
        $late = $this->ad(['published_at' => Carbon::parse('2026-07-09 20:30', 'UTC')]);
        $this->ad(['published_at' => Carbon::parse('2026-07-09 21:30', 'UTC')]);

        $this->assertSame([$late->id], app(NewListingsDigestService::class)->listingsForDay()->pluck('id')->all());

        $this->artisan('schedule:list');
        $mails = collect(app(Schedule::class)->events())
            ->filter(fn ($event) => preg_match('/digests:|listings:warn|accounting:send/', (string) $event->command));
        $this->assertCount(5, $mails);
        $this->assertSame(['Europe/Sofia'], $mails->pluck('timezone')->unique()->values()->all());
    }

    public function test_the_migration_moves_back_only_dates_that_views_moved(): void
    {
        $posted = now()->subDays(10)->startOfSecond();
        $viewed = $this->ad(['published_at' => $posted]);
        $repriced = $this->ad(['published_at' => $posted]);
        $untouched = $this->ad(['published_at' => $posted]);
        ListingPriceChange::query()->create(['listing_id' => $repriced->id, 'old_price' => 1, 'new_price' => 2]);
        DB::table('listing_price_changes')->update(['created_at' => $posted->copy()->addDays(3)]);
        DB::table('listings')->update(['created_at' => $posted, 'updated_at' => now()]);
        DB::table('listings')->whereIn('id', [$viewed->id, $repriced->id])->update(['views_count' => 5]);

        (require database_path('migrations/2026_12_26_100000_correct_updated_dates_moved_by_views.php'))->up();

        $this->assertTrue($viewed->fresh()->updated_at->equalTo($posted));
        $this->assertTrue($repriced->fresh()->updated_at->equalTo($posted->copy()->addDays(3)));
        $this->assertTrue($untouched->fresh()->updated_at->isToday());
    }

    public function test_only_an_open_auction_shares_its_price_and_end(): void
    {
        $this->travelTo(Carbon::parse('2026-12-25 10:00', 'UTC'));
        $auction = $this->ad([
            'pricing_type' => 'auction', 'auction_start_price' => 12500, 'price' => 12500,
            'auction_ends_at' => Carbon::parse('2026-12-28 17:30', 'UTC'),
        ]);
        $title = $auction->composeDisplayTitle();
        $text = $title.'. Търг, текуща цена 12 500 €, край 28.12.2026 19:30 ч.';

        $this->assertSame($text, $auction->shareText());
        $english = $title.'. Auction, current price €12,500, ends 28.12.2026 19:30 (Bulgarian time)';
        $this->getJson('/api/app/listings/'.$auction->id, ['Accept-Language' => 'en'])
            ->assertJsonPath('data.auction.share_text', $english);
        app()->setLocale('bg');
        $this->withSession(['locale' => 'bg'])->getJson(route('listings.auction-state', $auction))
            ->assertJsonPath('auction.share_text', $text);
        $this->assertSame($this->ad()->composeDisplayTitle(), $title);
        $this->assertSame($title, $this->ad()->shareText());

        $this->travelTo(Carbon::parse('2026-12-29', 'UTC'));
        $this->assertSame($title, $auction->fresh()->shareText());
        $this->getJson(route('listings.auction-state', $auction))->assertJsonPath('auction.share_text', null);
    }

    public function test_a_card_compare_button_can_add_and_remove(): void
    {
        $ad = $this->ad();

        $this->get(route('search'))->assertOk()
            ->assertSee(route('compare.add', $ad), false)
            ->assertSee(route('compare.remove', $ad), false);
        $this->postJson(route('compare.add', $ad))->assertJsonPath('ids', [$ad->id]);
        $this->get(route('search'))->assertSee('data-compare="'.$ad->id.'"', false);
        $this->postJson(route('compare.remove', $ad))->assertJsonPath('ids', []);
    }

    private function ad(array $values = []): Listing
    {
        $brand = VehicleBrand::query()->firstOrCreate(['slug' => 'date-brand'], ['name' => 'Datebrand']);
        $model = VehicleModel::query()->firstOrCreate(['slug' => 'date-model'], ['brand_id' => $brand->id, 'name' => 'Model']);

        return Listing::query()->create([
            'user_id' => User::factory()->create()->id,
            'brand_id' => $brand->id,
            'model_id' => $model->id,
            'title' => 'Ad',
            'status' => ListingStatus::Published,
            'published_at' => now(),
            'expires_at' => now()->addYear(),
            'price' => 1000,
            'currency' => 'EUR',
            'year' => 2018,
            ...$values,
        ])->fresh();
    }
}

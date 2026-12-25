<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Enums\ListingStatus;
use App\Mail\QuietListingMail;
use App\Mail\SavedSearchAlertMail;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\ListingPromotion;
use App\Models\Message;
use App\Models\ProductEvent;
use App\Models\SavedSearch;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use App\Models\WalletTransaction;
use App\Services\DealerTrust;
use App\Services\ImageProcessor;
use App\Services\ListingSearchService;
use App\Services\NewestListingsService;
use App\Services\ProductEvents;
use App\Services\QuietListings;
use App\Services\SavedSearchAlertService;
use App\Services\VideoLink;
use App\Services\Wallet\SpendingHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BacklogMarketplaceTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function test_home_rail_keeps_eight_boosts_and_fills_the_rest_with_latest(): void
    {
        $owner = User::factory()->create();
        $boosts = [];

        foreach (range(1, 3) as $priority) {
            $listing = $this->published($owner, 'Boost '.$priority, now()->subDays(30));
            $this->boost($listing, $priority);
            $boosts[] = $listing;
        }

        $latest = [];

        foreach (range(1, 13) as $index) {
            $latest[] = $this->published($owner, 'Fresh '.$index, now()->subMinutes($index));
        }

        $this->published($owner, 'Old gap', now()->subDays(40));

        $service = app(NewestListingsService::class);
        $promoted = $service->homePromoted();
        $newest = $service->homeNewest($promoted);

        $this->assertSame(
            collect($boosts)->sortByDesc(fn (Listing $listing) => $listing->id)->pluck('id')->all(),
            $promoted->pluck('id')->all(),
        );
        $this->assertSame(
            collect($latest)->pluck('id')->all(),
            $newest->take(13)->pluck('id')->all(),
        );
        $this->assertFalse($promoted->concat($newest)->pluck('id')->duplicates()->isNotEmpty());

        foreach (range(1, 9) as $priority) {
            $extra = $this->published($owner, 'Cap '.$priority, now()->subDays(20));
            $this->boost($extra, $priority);
        }

        $this->assertCount(8, $service->homePromoted());
        $this->getJson('/api/app/listings?home=1')
            ->assertOk()
            ->assertJsonPath('meta.promoted_count', 8)
            ->assertJsonPath('data.7.promotion.name', 'Gold')
            ->assertJsonPath('data.0.price_bgn', null);
        $this->get(route('home'))
            ->assertOk()
            ->assertSeeInOrder([__('messages.promoted_cars'), __('messages.promoted_label').' · Gold', __('messages.newest_cars')]);

        $this->get(route('home'))->assertOk()->assertSee('Boost 3', false);
    }

    #[Test]
    public function test_brand_and_model_pages_skip_empty_models_and_enter_the_sitemap(): void
    {
        $owner = User::factory()->create();
        $live = $this->published($owner, 'Golf Live', now()->subHour());
        $empty = VehicleModel::query()->create([
            'brand_id' => $live->brand_id,
            'name' => 'Empty Model',
            'slug' => 'empty-model',
        ]);
        $live->brand->forceFill(['is_popular' => true, 'slug' => 'golf-brand'])->save();
        $live->model->forceFill(['slug' => 'golf-model'])->save();

        $this->get(route('catalog.brand', 'golf-brand'))
            ->assertOk()
            ->assertSee(__('messages.catalog_ads', ['name' => $live->brand->name]), false)
            ->assertSee('Golf Live', false);

        $this->get(route('catalog.model', ['golf-brand', 'golf-model']))
            ->assertOk()
            ->assertSee('Golf Live', false);

        $this->get(route('catalog.model', ['golf-brand', $empty->slug]))->assertNotFound();

        $this->get(route('home'))->assertSee(route('catalog.brand', 'golf-brand'), false);
        $this->get('/sitemap.xml')->assertOk()->assertSee(route('catalog.model', ['golf-brand', 'golf-model']), false);
        $this->get('/sitemap.xml')->assertDontSee(route('catalog.model', ['golf-brand', $empty->slug]), false);
    }

    #[Test]
    public function test_a_second_published_vin_warns_and_still_saves_after_confirm(): void
    {
        $owner = User::factory()->create();
        $first = $this->published($owner, 'First VIN', now()->subDay());
        $first->forceFill(['vin' => 'WVWZZZ1JZ3W386752'])->save();
        $second = $this->published($owner, 'Second VIN', now());
        $payload = $this->formPayload($second, ['vin' => 'WVW ZZZ1JZ3W386752']);

        $this->actingAs($owner)
            ->from(route('listings.edit', $second))
            ->put(route('listings.update', $second), $payload)
            ->assertRedirect(route('listings.edit', $second))
            ->assertSessionHas('vin_match');

        $this->assertNull($second->fresh()->vin);

        $this->actingAs($owner)
            ->put(route('listings.update', $second), $payload + ['confirm_duplicate_vin' => '1'])
            ->assertRedirect(route('listings.show', $second));

        $this->assertSame('WVWZZZ1JZ3W386752', $second->fresh()->vin);

        $this->actingAs($owner)
            ->get(route('listings.edit', $second))
            ->assertSee(route('listings.show', $first), false)
            ->assertSee(__('messages.vin_duplicate_confirm'), false);
    }

    #[Test]
    public function test_video_and_tour_links_replace_the_checkbox_and_drive_the_filter(): void
    {
        $owner = User::factory()->create();
        $listing = $this->published($owner, 'Video car', now());
        $listing->forceFill(['has_video' => true, 'has_vr360' => true])->save();

        $this->assertNull(VideoLink::normalize('https://example.com/watch?v=dQw4w9WgXcQ'));
        $this->assertSame(
            'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ',
            VideoLink::embed('https://youtu.be/dQw4w9WgXcQ'),
        );

        $this->actingAs($owner)
            ->from(route('listings.edit', $listing))
            ->put(route('listings.update', $listing), $this->formPayload($listing, [
                'video_url' => 'https://example.com/clip',
            ]))
            ->assertSessionHasErrors('video_url');

        $this->actingAs($owner)
            ->put(route('listings.update', $listing), $this->formPayload($listing, [
                'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
                'vr_url' => 'https://tour.example.com/car',
            ]))
            ->assertRedirect();

        $listing->refresh();
        $this->assertTrue($listing->has_video);
        $this->assertTrue($listing->has_vr360);
        $this->assertSame('https://tour.example.com/car', $listing->vr_url);

        $checkboxOnly = $this->published($owner, 'Checkbox only', now()->subHour());
        $checkboxOnly->forceFill(['has_video' => true])->save();

        $matches = app(ListingSearchService::class)->search(Request::create('/search', 'GET', ['has_video' => 1]));
        $this->assertTrue($matches->getCollection()->contains('id', $listing->id));
        $this->assertFalse($matches->getCollection()->contains('id', $checkboxOnly->id));

        $this->get(route('listings.show', $listing))
            ->assertOk()
            ->assertSee('youtube-nocookie.com/embed/dQw4w9WgXcQ', false)
            ->assertSee('https://tour.example.com/car', false);
    }

    #[Test]
    public function test_quiet_mail_goes_out_once_and_skips_a_recent_contact_or_open_auction(): void
    {
        Mail::fake();
        $owner = User::factory()->create(['locale' => 'bg']);
        $quiet = $this->published($owner, 'Quiet car', now()->subDays(30));
        $contacted = $this->published($owner, 'Called car', now()->subDays(30));
        ProductEvent::query()->create([
            'name' => ProductEvents::PHONE,
            'occurred_on' => now()->toDateString(),
            'listing_id' => $contacted->id,
            'user_id' => null,
            'source' => 'web',
        ]);
        $auction = $this->published($owner, 'Open auction', now()->subDays(30));
        $auction->forceFill([
            'pricing_type' => 'auction',
            'auction_ends_at' => now()->addDay(),
            'accepted_bid_id' => null,
        ])->save();

        $this->assertSame(1, app(QuietListings::class)->sendDue());
        Mail::assertSent(QuietListingMail::class, fn (QuietListingMail $mail) => $mail->listing->is($quiet));
        $this->assertNotNull($quiet->fresh()->quiet_mail_sent_at);
        $this->assertNull($contacted->fresh()->quiet_mail_sent_at);
        $this->assertNull($auction->fresh()->quiet_mail_sent_at);

        $this->assertSame(0, app(QuietListings::class)->sendDue());

        $buyer = User::factory()->create();
        $messaged = $this->published($owner, 'Messaged car', now()->subDays(22));
        $conversation = Conversation::query()->create([
            'listing_id' => $messaged->id,
            'buyer_id' => $buyer->id,
            'seller_id' => $owner->id,
        ]);
        Message::query()->create([
            'conversation_id' => $conversation->id,
            'user_id' => $buyer->id,
            'body' => 'Още ли е налична?',
        ]);

        $this->assertSame(0, app(QuietListings::class)->sendDue());
        $this->assertNull($messaged->fresh()->quiet_mail_sent_at);
    }

    #[Test]
    public function test_public_photos_keep_an_unstamped_original_unless_the_dealer_turns_it_off(): void
    {
        Storage::fake('public');
        Storage::fake('originals');
        $binary = $this->jpeg(80, 60);
        $stamped = app(ImageProcessor::class)->processBinary($binary, 'listings/test', config('images.listing'), null, true);
        $plain = app(ImageProcessor::class)->processBinary($binary, 'listings/test', config('images.listing'));

        $this->assertArrayHasKey('path_original', $stamped);
        $this->assertArrayNotHasKey('path_original', $plain);
        $this->assertNotSame(
            Storage::disk('public')->get($stamped['path']),
            Storage::disk('originals')->get($stamped['path_original']),
        );
        Storage::disk('public')->assertMissing($stamped['path_original']);
        $this->assertStringNotContainsString(
            Str::before(basename($stamped['path']), '_large'),
            $stamped['path_original'],
        );

        $owner = User::factory()->create(['account_type' => AccountType::Company]);
        $company = Company::query()->create([
            'user_id' => $owner->id,
            'name' => 'Дилър',
            'slug' => 'dilar',
            'phone' => '888123456',
            'address' => 'София',
            'eik' => '123456789',
        ]);
        $this->assertTrue($company->fresh()->watermark_photos);

        $this->actingAs($owner)->put(route('company.update'), [
            'name' => 'Дилър',
            'phone' => '888123456',
            'address' => 'София',
            'eik' => '123456789',
            'watermark_photos' => '0',
        ])->assertRedirect();

        $this->assertFalse($company->fresh()->watermark_photos);
    }

    #[Test]
    public function test_dealer_trust_hides_below_five_inquiries_and_counts_a_working_day(): void
    {
        $owner = User::factory()->create();
        $company = Company::query()->create([
            'user_id' => $owner->id,
            'name' => 'Тръст',
            'slug' => 'trust-dealer',
        ]);
        $listing = $this->published($owner, 'Trust car', now());
        $listing->forceFill(['company_id' => $company->id])->save();
        $sold = $this->published($owner, 'Sold car', now()->subMonth());
        $sold->forceFill([
            'company_id' => $company->id,
            'status' => ListingStatus::Sold,
            'archived_at' => now()->subMonth(),
        ])->save();

        $this->assertNull(app(DealerTrust::class)->forCompany($company));

        $friday = Carbon::parse('2026-12-18 16:00:00', 'Europe/Sofia');
        $monday = Carbon::parse('2026-12-21 16:00:00', 'Europe/Sofia');
        $late = Carbon::parse('2026-12-22 16:01:00', 'Europe/Sofia');

        foreach (range(1, 4) as $index) {
            $this->inquiry($company, $listing, $friday, $monday);
        }

        $this->inquiry($company, $listing, $friday, $late);
        $stats = app(DealerTrust::class)->forCompany($company->fresh());

        $this->assertSame(80, $stats['reply_rate']);
        $this->assertSame(1, $stats['sold_count']);
        $this->get(route('company.show', $company))->assertSee(__('messages.dealer_reply_rate', ['rate' => 80]), false);
    }

    #[Test]
    public function test_saved_search_mail_names_an_auction_ending_within_a_day(): void
    {
        Mail::fake();
        $owner = User::factory()->create();
        $auction = $this->published($owner, 'Ending auction', now()->subDay());
        $auction->forceFill([
            'pricing_type' => 'auction',
            'auction_start_price' => 1000,
            'auction_ends_at' => now()->addHours(12),
        ])->save();
        $buyer = User::factory()->create();
        $search = SavedSearch::query()->create([
            'user_id' => $buyer->id,
            'name' => 'Търгове',
            'filters' => ['brand_id' => $auction->brand_id],
            'alert_enabled' => true,
            'last_match_count' => 1,
        ]);

        $this->assertSame(1, app(SavedSearchAlertService::class)->notifyDue());
        Mail::assertSent(SavedSearchAlertMail::class, function (SavedSearchAlertMail $mail) use ($auction) {
            return $mail->newMatches === 0 && $mail->endingAuctions->contains('id', $auction->id);
        });
        $search->refresh();
        $this->assertSame(1, $search->last_match_count);
        $this->assertSame(now()->toDateString(), $search->auction_noted_on->toDateString());

        $this->assertSame(0, app(SavedSearchAlertService::class)->notifyDue());
    }

    #[Test]
    public function test_promotion_invoice_prints_the_vin_and_the_boost_dates(): void
    {
        $owner = User::factory()->create();
        $listing = $this->published($owner, 'Invoice car', now());
        $listing->forceFill(['vin' => 'WVWZZZ1JZ3W386752'])->save();
        $promotion = $this->boost($listing, 5);
        $promotion->forceFill([
            'invoice_number' => '2026-0009',
            'issued_at' => now(),
            'starts_at' => Carbon::parse('2026-12-01', 'Europe/Sofia'),
            'ends_at' => Carbon::parse('2026-12-08', 'Europe/Sofia'),
        ])->save();
        $promotion->setRelation('listing', $listing->fresh());
        $promotion->setRelation('user', $owner);

        $html = view('payments.invoice', [
            'promotion' => $promotion,
            'seller' => ['name' => 'CARMAXING', 'address' => '', 'eik' => '', 'vat' => ''],
        ])->render();

        $this->assertStringContainsString('VIN: WVWZZZ1JZ3W386752', $html);
        $this->assertStringContainsString('01.12.2026', $html);
        $this->assertStringContainsString('08.12.2026', $html);

        WalletTransaction::query()->create([
            'user_id' => $owner->id,
            'direction' => WalletTransaction::DEBIT,
            'amount_cents' => 100,
            'balance_after_cents' => 0,
            'reason' => WalletTransaction::BUMP,
            'description' => 'Bump',
            'listing_id' => $listing->id,
            'created_at' => Carbon::parse('2026-12-02 10:00:00', 'Europe/Sofia'),
        ]);

        $row = app(SpendingHistory::class)->forUser($owner)->first(fn (array $row) => $row['reason'] === WalletTransaction::BUMP);
        $this->assertSame('02.12.2026', $row['detail']);
    }

    #[Test]
    public function test_the_app_home_uses_the_same_mix_and_a_duplicate_vin_is_a_warning(): void
    {
        $owner = User::factory()->create(['onboarding_completed_at' => now()]);
        $boosted = $this->published($owner, 'App boost', now()->subDays(5));
        $this->boost($boosted, 3);
        $fresh = $this->published($owner, 'App fresh', now()->subMinute());

        $this->getJson('/api/app/listings?home=1')
            ->assertOk()
            ->assertJsonPath('data.0.id', $boosted->id)
            ->assertJsonPath('data.1.id', $fresh->id);

        $boosted->forceFill(['vin' => 'WVWZZZ1JZ3W386752'])->save();

        $this->actingAs($owner)->postJson('/api/app/my/listings', [
            'brand_id' => $fresh->brand_id,
            'model_id' => $fresh->model_id,
            'price' => 9000,
            'currency' => 'EUR',
            'year' => 2020,
            'location_type' => 'abroad',
            'country_code' => 'DE',
            'vin' => 'WVWZZZ1JZ3W386752',
        ])->assertStatus(422)->assertJsonPath('code', 'vin_duplicate');
    }

    #[Test]
    public function test_a_last_hour_auction_card_points_at_the_poll(): void
    {
        $owner = User::factory()->create();
        $soon = $this->published($owner, 'Soon auction', now());
        $soon->forceFill([
            'pricing_type' => 'auction',
            'auction_ends_at' => now()->addMinutes(30),
        ])->save();
        $later = $this->published($owner, 'Later auction', now()->subHour());
        $later->forceFill([
            'pricing_type' => 'auction',
            'auction_ends_at' => now()->addHours(5),
        ])->save();

        $this->get(route('search'))
            ->assertOk()
            ->assertSee(route('listings.auction-state', $soon), false)
            ->assertDontSee(route('listings.auction-state', $later), false);
    }

    private function published(User $owner, string $name, Carbon $publishedAt): Listing
    {
        $brand = VehicleBrand::query()->create([
            'name' => $name,
            'slug' => str($name)->slug().'-'.str()->lower(str()->random(4)),
        ]);
        $model = VehicleModel::query()->create([
            'brand_id' => $brand->id,
            'name' => $name,
            'slug' => str($name)->slug().'-model-'.str()->lower(str()->random(4)),
        ]);

        return Listing::query()->create([
            'user_id' => $owner->id,
            'brand_id' => $brand->id,
            'model_id' => $model->id,
            'title' => $name,
            'slug' => str($name)->slug().'-'.str()->lower(str()->random(6)),
            'price' => 9000,
            'currency' => 'EUR',
            'year' => 2020,
            'status' => ListingStatus::Published,
            'published_at' => $publishedAt,
            'expires_at' => now()->addMonths(6),
        ]);
    }

    private function boost(Listing $listing, int $priority): ListingPromotion
    {
        return ListingPromotion::query()->create([
            'listing_id' => $listing->id,
            'user_id' => $listing->user_id,
            'plan_name' => 'Gold',
            'price_cents' => 500,
            'currency' => 'EUR',
            'duration_days' => 7,
            'border_color' => '#2563eb',
            'priority' => $priority,
            'status' => ListingPromotion::ACTIVE,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDays(6),
        ]);
    }

    /** @param  array<string, mixed>  $extra */
    private function formPayload(Listing $listing, array $extra = []): array
    {
        return [
            'brand_id' => $listing->brand_id,
            'model_id' => $listing->model_id,
            'price' => $listing->price,
            'currency' => 'EUR',
            'year' => $listing->year,
            'location_type' => 'abroad',
            'country_code' => 'DE',
            'photo_order_submitted' => '1',
            ...$extra,
        ];
    }

    private function inquiry(Company $company, Listing $listing, Carbon $asked, Carbon $replied): void
    {
        $buyer = User::factory()->create();
        $conversation = Conversation::query()->create([
            'listing_id' => $listing->id,
            'buyer_id' => $buyer->id,
            'seller_id' => $company->user_id,
        ]);
        $question = Message::query()->create([
            'conversation_id' => $conversation->id,
            'user_id' => $buyer->id,
            'body' => 'Цена?',
        ]);
        $question->forceFill(['created_at' => $asked, 'updated_at' => $asked])->save();
        $answer = Message::query()->create([
            'conversation_id' => $conversation->id,
            'user_id' => $company->user_id,
            'body' => 'Да',
        ]);
        $answer->forceFill(['created_at' => $replied, 'updated_at' => $replied])->save();
    }

    private function jpeg(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 180, 30, 30));
        ob_start();
        imagejpeg($image);
        imagedestroy($image);

        return (string) ob_get_clean();
    }
}

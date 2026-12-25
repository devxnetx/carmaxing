<?php

namespace Tests\Feature;

use App\Enums\ListingStatus;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\ListingReport;
use App\Models\Region;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ActionRateLimitTest extends TestCase
{
    use RefreshDatabase;

    private Listing $listing;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogSeeder::class);
        $this->seller = User::factory()->create(['onboarding_completed_at' => now()]);
        $this->listing = Listing::query()->create([
            'user_id' => $this->seller->id,
            'brand_id' => (int) VehicleBrand::query()->value('id'),
            'model_id' => (int) VehicleModel::query()->value('id'),
            'region_id' => (int) Region::query()->value('id'),
            'title' => 'Rate limit car',
            'slug' => 'rate-limit-'.Str::lower(Str::random(6)),
            'status' => ListingStatus::Published,
            'price' => 10000,
            'pricing_type' => 'auction',
            'auction_start_price' => 1000,
            'auction_ends_at' => now()->addDay(),
            'year' => 2020,
            'published_at' => now(),
        ]);
    }

    public function test_each_action_allows_normal_use_then_asks_the_visitor_to_wait(): void
    {
        $buyer = User::factory()->create(['onboarding_completed_at' => now()]);

        config([
            'rate_limits.reports_per_hour' => 2,
            'rate_limits.bids_per_hour' => 2,
            'rate_limits.conversations_per_hour' => 2,
            'rate_limits.messages_per_minute' => 2,
            'rate_limits.contacts_per_hour' => 2,
            'rate_limits.favorites_per_minute' => 2,
            'rate_limits.phone_taps_per_hour' => 2,
        ]);

        $this->fromIp('10.1.0.1');
        $this->post(route('listings.phone-click', $this->listing))->assertNoContent();
        $this->post(route('listings.phone-click', $this->listing))->assertNoContent();
        $this->post(route('listings.phone-click', $this->listing))
            ->assertStatus(429)
            ->assertSee(__('errors.body_429'));

        $this->actingAs($buyer)->fromIp('10.1.0.2');
        $this->post(route('listings.favorite', $this->listing))->assertRedirect();
        $this->post(route('listings.favorite', $this->listing))->assertRedirect();
        $this->post(route('listings.favorite', $this->listing))
            ->assertStatus(429)
            ->assertSee(__('errors.body_429'));

        $this->actingAs($buyer)->fromIp('10.1.0.3');
        $this->post(route('listings.bids.store', $this->listing), ['amount' => 1000])->assertRedirect();
        $this->post(route('listings.bids.store', $this->listing), ['amount' => 1001])->assertRedirect();
        $this->post(route('listings.bids.store', $this->listing), ['amount' => 1002])
            ->assertStatus(429)
            ->assertSee(__('errors.body_429'));

        $this->actingAs($buyer)->fromIp('10.1.0.4');
        $this->post(route('listings.messages.start', $this->listing), ['prompt' => 'interest'])->assertRedirect();
        $this->post(route('listings.messages.start', $this->listing), ['prompt' => 'available'])->assertRedirect();
        $this->post(route('listings.messages.start', $this->listing), ['prompt' => 'price'])
            ->assertStatus(429)
            ->assertSee(__('errors.body_429'));

        $threadId = Conversation::query()->where('buyer_id', $buyer->id)->value('id');
        $this->actingAs($buyer)->fromIp('10.1.0.5');
        $this->post(route('messages.store', $threadId), ['body' => 'Още един въпрос.'])->assertRedirect();
        $this->post(route('messages.store', $threadId), ['body' => 'И още един.'])->assertRedirect();
        $this->post(route('messages.store', $threadId), ['body' => 'Трети.'])
            ->assertStatus(429)
            ->assertSee(__('errors.body_429'));

        $this->actingAs($buyer)->fromIp('10.1.0.6');
        $this->post(route('listings.contact', $this->listing), ['message' => 'Искам оглед утре сутрин.'])->assertRedirect();
        $this->post(route('listings.contact', $this->listing), ['message' => 'Искам оглед утре следобед.'])->assertRedirect();
        $this->post(route('listings.contact', $this->listing), ['message' => 'Искам оглед вдругиден.'])
            ->assertStatus(429)
            ->assertSee(__('errors.body_429'));

    }

    public function test_one_person_can_report_an_ad_only_once_and_the_app_says_please_wait(): void
    {
        $buyer = User::factory()->create(['onboarding_completed_at' => now()]);
        config(['rate_limits.reports_per_hour' => 5]);

        $this->actingAs($buyer)->fromIp('10.2.0.1');
        $this->post(route('listings.report', $this->listing), ['reason' => 'scam'])
            ->assertRedirect()
            ->assertSessionHas('success', __('messages.report_submitted'));
        $this->post(route('listings.report', $this->listing), ['reason' => 'other'])
            ->assertSessionHasErrors('reason');
        $this->assertSame(1, ListingReport::query()->where('listing_id', $this->listing->id)->count());

        Sanctum::actingAs($buyer);
        $this->fromIp('10.2.0.2');
        $this->postJson('/api/app/listings/'.$this->listing->id.'/report', ['reason' => 'duplicate'])
            ->assertStatus(422)
            ->assertJsonPath('message', __('messages.report_already_sent'));

        config(['rate_limits.reports_per_hour' => 2]);
        $other = User::factory()->create();
        $second = $this->anotherListing();
        Sanctum::actingAs($other);
        $this->fromIp('10.2.0.3');
        $this->postJson('/api/app/listings/'.$this->listing->id.'/report', ['reason' => 'scam'])->assertOk();
        $this->postJson('/api/app/listings/'.$second->id.'/report', ['reason' => 'wrong_info'])->assertOk();
        $this->postJson('/api/app/listings/'.$this->listing->id.'/report', ['reason' => 'other'])
            ->assertStatus(429)
            ->assertJsonPath('message', __('errors.body_429'));
    }

    private function anotherListing(): Listing
    {
        return Listing::query()->create([
            'user_id' => $this->seller->id,
            'brand_id' => $this->listing->brand_id,
            'model_id' => $this->listing->model_id,
            'region_id' => $this->listing->region_id,
            'title' => 'Second rate limit car',
            'slug' => 'rate-limit-'.Str::lower(Str::random(6)),
            'status' => ListingStatus::Published,
            'price' => 9000,
            'year' => 2019,
            'published_at' => now(),
        ]);
    }

    private function fromIp(string $ip): void
    {
        $this->withServerVariables([
            'REMOTE_ADDR' => $ip,
        ]);
    }
}

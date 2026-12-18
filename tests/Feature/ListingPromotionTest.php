<?php

namespace Tests\Feature;

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\ListingPromotion;
use App\Models\PromotionPlan;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use App\Services\ListingSearchService;
use App\Services\Promotions\PromotionCheckoutGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class ListingPromotionTest extends TestCase
{
    use RefreshDatabase;

    public function test_sales_admin_can_create_a_plan_with_a_description(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('admin.sales.store'), [
                'name' => 'Gold',
                'description' => 'Shown first with a gold border.',
                'price' => '9.50',
                'duration_days' => 7,
                'border_color' => '#d4af37',
                'priority' => 10,
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.sales'));

        $this->actingAs($admin)
            ->get(route('admin.sales'))
            ->assertOk()
            ->assertSee('Gold')
            ->assertSee('Shown first with a gold border.')
            ->assertSee('9.50 EUR');

        $plan = PromotionPlan::query()->first();
        $this->assertSame(950, $plan->price_cents);
        $this->assertSame('#D4AF37', $plan->border_color);
        $this->assertTrue($plan->is_active);
    }

    public function test_owner_opens_checkout_for_the_plan_they_pick(): void
    {
        config(['services.stripe.secret' => 'sk_test_fake']);
        $this->app->instance(PromotionCheckoutGateway::class, new class implements PromotionCheckoutGateway
        {
            public function createSession(ListingPromotion $promotion, string $successUrl, string $cancelUrl): array
            {
                return ['id' => 'cs_test_boost', 'url' => 'https://checkout.stripe.test/session'];
            }

            public function retrieve(string $sessionId): array
            {
                return ['id' => $sessionId, 'payment_status' => 'paid', 'payment_intent' => 'pi_test'];
            }
        });

        [$owner, $listing] = $this->ownerListing();
        $plan = PromotionPlan::query()->create([
            'name' => 'Platinum',
            'description' => 'Highest place on this model.',
            'price_cents' => 1900,
            'currency' => 'EUR',
            'duration_days' => 14,
            'border_color' => '#E5E4E2',
            'priority' => 20,
            'is_active' => true,
        ]);

        $this->actingAs($owner)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Спонсорирай')
            ->assertSee('Highest place on this model.');

        $this->actingAs($owner)
            ->post(route('listings.promote', $listing), ['plan_id' => $plan->id])
            ->assertRedirect('https://checkout.stripe.test/session');

        $promotion = ListingPromotion::query()->first();
        $this->assertSame(ListingPromotion::PENDING, $promotion->status);
        $this->assertSame('cs_test_boost', $promotion->stripe_checkout_session_id);

        $this->get(route('listings.promote.success', ['session_id' => 'cs_test_boost']))
            ->assertRedirect(route('dashboard'));

        $promotion->refresh();
        $this->assertSame(ListingPromotion::ACTIVE, $promotion->status);
        $this->assertTrue($promotion->ends_at->greaterThan(now()->addDays(13)));
    }

    public function test_someone_else_cannot_boost_the_ad(): void
    {
        config(['services.stripe.secret' => 'sk_test_fake']);
        [$owner, $listing] = $this->ownerListing();
        $plan = PromotionPlan::query()->create([
            'name' => 'Gold',
            'price_cents' => 500,
            'currency' => 'EUR',
            'duration_days' => 7,
            'border_color' => '#D4AF37',
            'priority' => 5,
            'is_active' => true,
        ]);
        $other = User::factory()->create(['onboarding_completed_at' => now()]);

        $this->actingAs($other)
            ->from(route('dashboard'))
            ->post(route('listings.promote', $listing), ['plan_id' => $plan->id])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('error', __('messages.boost_forbidden'));

        $this->assertSame(0, ListingPromotion::query()->count());
        $this->assertNotNull($owner->id);
    }

    public function test_app_lists_plan_descriptions_and_opens_checkout(): void
    {
        config(['services.stripe.secret' => 'sk_test_fake']);
        $this->app->instance(PromotionCheckoutGateway::class, new class implements PromotionCheckoutGateway
        {
            public function createSession(ListingPromotion $promotion, string $successUrl, string $cancelUrl): array
            {
                return ['id' => 'cs_test_app', 'url' => 'https://checkout.stripe.test/app'];
            }

            public function retrieve(string $sessionId): array
            {
                return ['id' => $sessionId, 'payment_status' => 'paid', 'payment_intent' => 'pi_test'];
            }
        });

        [$owner, $listing] = $this->ownerListing();
        PromotionPlan::query()->create([
            'name' => 'Gold',
            'description' => 'Gold border on this model.',
            'price_cents' => 950,
            'currency' => 'EUR',
            'duration_days' => 7,
            'border_color' => '#D4AF37',
            'priority' => 10,
            'is_active' => true,
        ]);

        $this->getJson('/api/app/promotion-plans')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Gold')
            ->assertJsonPath('data.0.description', 'Gold border on this model.')
            ->assertJsonPath('data.0.price_label', '9.50 EUR');

        $this->actingAs($owner, 'sanctum')
            ->postJson('/api/app/my/listings/'.$listing->id.'/promote', ['plan_id' => PromotionPlan::query()->value('id')])
            ->assertOk()
            ->assertJsonPath('url', 'https://checkout.stripe.test/app');
    }

    public function test_boosted_ad_repeats_on_every_page_of_that_model_search(): void
    {
        [$owner, $promoted] = $this->ownerListing();
        $promoted->update(['published_at' => now()->subDay()]);
        $this->activate($promoted, $owner, 'Gold', '#D4AF37', 10);

        $otherModel = VehicleModel::query()->create([
            'brand_id' => $promoted->brand_id,
            'name' => 'Other',
            'slug' => 'other-model',
        ]);
        $other = $this->listingFor($owner, $promoted->brand_id, $otherModel->id, now());
        $this->activate($other, $owner, 'Gold', '#D4AF37', 10);

        foreach (range(1, 24) as $index) {
            $this->listingFor($owner, $promoted->brand_id, $promoted->model_id, now()->addMinutes($index));
        }

        $service = app(ListingSearchService::class);
        $modelSearch = Request::create('/search', 'GET', [
            'model_id' => $promoted->model_id,
            'page' => 2,
        ]);

        $page = $service->search($modelSearch);
        $pinned = $service->pinnedPromotions($modelSearch);

        $this->assertTrue($page->getCollection()->contains('id', $promoted->id));
        $this->assertTrue($pinned->contains('id', $promoted->id));
        $this->assertFalse($pinned->contains('id', $other->id));

        $brandPins = $service->pinnedPromotions(Request::create('/search', 'GET', [
            'brand_id' => $promoted->brand_id,
        ]));
        $this->assertTrue($brandPins->contains('id', $promoted->id));
        $this->assertTrue($brandPins->contains('id', $other->id));

        $this->assertSame(
            [],
            $service->pinnedPromotions(Request::create('/search', 'GET'))->pluck('id')->all(),
        );
    }

    public function test_payment_history_lists_paid_boosts_and_downloads_an_invoice(): void
    {
        [$owner, $listing] = $this->ownerListing();
        $this->activate($listing, $owner, 'Gold', '#D4AF37', 10);
        $other = User::factory()->create(['onboarding_completed_at' => now()]);

        $this->actingAs($owner)
            ->get(route('payments.index'))
            ->assertOk()
            ->assertSee(__('messages.payment_history'))
            ->assertSee('Gold')
            ->assertSee(__('messages.payment_invoice'))
            ->assertSee($listing->title);

        $promotion = ListingPromotion::query()->first();
        $this->assertNotNull($promotion->invoice_number);

        $this->actingAs($owner)
            ->get(route('payments.invoice', $promotion))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($other)
            ->get(route('payments.invoice', $promotion))
            ->assertNotFound();

        auth()->logout();
        $signed = URL::temporarySignedRoute('payments.invoice', now()->addMinutes(5), $promotion);
        $parts = parse_url($signed);
        $this->get($parts['path'].'?'.$parts['query'])->assertOk();

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/app/my/payments')
            ->assertOk()
            ->assertJsonPath('data.0.plan_name', 'Gold')
            ->assertJsonPath('data.0.state', 'active')
            ->assertJsonPath('data.0.invoice_number', $promotion->invoice_number);
    }

    /** @return array{0: User, 1: Listing} */
    private function ownerListing(): array
    {
        $owner = User::factory()->create(['onboarding_completed_at' => now()]);
        $brand = VehicleBrand::query()->create(['name' => 'BMW', 'slug' => 'bmw-'.str()->lower(str()->random(4))]);
        $model = VehicleModel::query()->create([
            'brand_id' => $brand->id,
            'name' => '3 Series',
            'slug' => '3-series-'.str()->lower(str()->random(4)),
        ]);

        return [$owner, $this->listingFor($owner, $brand->id, $model->id, now()->subDay())];
    }

    private function listingFor(User $owner, int $brandId, int $modelId, $publishedAt): Listing
    {
        return Listing::query()->create([
            'user_id' => $owner->id,
            'brand_id' => $brandId,
            'model_id' => $modelId,
            'title' => 'Boost listing',
            'slug' => 'boost-'.str()->lower(str()->random(8)),
            'status' => ListingStatus::Published,
            'price' => 10000,
            'currency' => 'EUR',
            'year' => 2020,
            'published_at' => $publishedAt,
        ]);
    }

    private function activate(Listing $listing, User $owner, string $name, string $color, int $priority): void
    {
        ListingPromotion::query()->create([
            'listing_id' => $listing->id,
            'user_id' => $owner->id,
            'plan_name' => $name,
            'price_cents' => 500,
            'currency' => 'EUR',
            'duration_days' => 7,
            'border_color' => $color,
            'priority' => $priority,
            'status' => ListingPromotion::ACTIVE,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDays(7),
        ]);
    }
}

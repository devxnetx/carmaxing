<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Enums\ListingStatus;
use App\Models\Company;
use App\Models\Invoice;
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
            ->get(route('admin.sales'))
            ->assertOk()
            ->assertSee(__('admin.area_sales'))
            ->assertSee(route('admin.sales.create'), false);

        $this->actingAs($admin)
            ->get(route('admin.sales.create'))
            ->assertOk()
            ->assertSee(__('admin.plan_name'))
            ->assertSee(route('admin.sales.store'), false);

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
        [$owner, $listing] = $this->ownerListing();
        $owner->forceFill(['wallet_balance_cents' => 5000])->save();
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
            ->post(route('listings.promote', $listing), ['plan_id' => $plan->id])
            ->assertRedirect()
            ->assertSessionHas('error', __('messages.boost_company_only'));

        $owner->forceFill(['account_type' => AccountType::Company])->save();

        $this->actingAs($owner)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Спонсорирай')
            ->assertSee('Highest place on this model.');

        $this->actingAs($owner)
            ->post(route('listings.promote', $listing), ['plan_id' => $plan->id])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('toast', __('messages.boost_started'));

        $promotion = ListingPromotion::query()->first();
        $this->assertSame(ListingPromotion::ACTIVE, $promotion->status);
        $this->assertNull($promotion->stripe_checkout_session_id);
        $this->assertTrue($promotion->ends_at->greaterThan(now()->addDays(13)));
        $this->assertSame(3100, $owner->fresh()->wallet_balance_cents);
        $this->assertSame(0, Invoice::query()->count());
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
        [$owner, $listing] = $this->ownerListing();
        $owner->forceFill([
            'account_type' => AccountType::Company,
            'wallet_balance_cents' => 5000,
        ])->save();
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
            ->assertJsonPath('paid', true)
            ->assertJsonPath('balance_cents', 4050);
    }

    public function test_app_checkout_returns_to_the_expo_app(): void
    {
        config(['services.stripe.secret' => 'sk_test_fake']);
        $this->app->instance(PromotionCheckoutGateway::class, new class implements PromotionCheckoutGateway
        {
            public function createSession(ListingPromotion $promotion, string $successUrl, string $cancelUrl): array
            {
                return ['id' => 'unused', 'url' => 'https://checkout.stripe.test/unused'];
            }

            public function retrieve(string $sessionId): array
            {
                return ['id' => $sessionId, 'payment_status' => 'paid', 'payment_intent' => 'pi_return'];
            }
        });

        [$owner, $listing] = $this->ownerListing();
        $owner->forceFill(['account_type' => AccountType::Company])->save();
        $return = 'exp://127.0.0.1:8081/--/sponsor-return';
        $pending = [
            'listing_id' => $listing->id,
            'user_id' => $owner->id,
            'plan_name' => 'Gold',
            'price_cents' => 950,
            'currency' => 'EUR',
            'duration_days' => 7,
            'border_color' => '#D4AF37',
            'priority' => 10,
            'status' => ListingPromotion::PENDING,
        ];

        ListingPromotion::query()->create($pending + ['stripe_checkout_session_id' => 'cs_return_1']);

        $this->get(route('listings.promote.cancel', ['session_id' => 'cs_return_1']))
            ->assertOk()
            ->assertSee(__('messages.payment_failed_title'))
            ->assertSee(__('messages.boost_canceled'))
            ->assertSee(__('messages.payment_retry'))
            ->assertSee(__('messages.payment_back'))
            ->assertSee(route('dashboard', ['boost' => $listing->id]), false);
        $this->assertSame(ListingPromotion::CANCELED, ListingPromotion::query()->value('status'));

        $this->actingAs($owner)
            ->get(route('dashboard', ['boost' => $listing->id]))
            ->assertOk()
            ->assertSee('boostOpen: true', false);

        ListingPromotion::query()->create($pending + ['stripe_checkout_session_id' => 'cs_return_2']);
        $canceled = $this->get(route('listings.promote.cancel', [
            'session_id' => 'cs_return_2',
            'app_return' => $return,
        ]));
        $this->assertSame($return.'?result=cancel', $canceled->headers->get('Location'));

        ListingPromotion::query()->create($pending + ['stripe_checkout_session_id' => 'cs_return_3']);
        $failed = $this->get(route('listings.promote.success', ['app_return' => $return]));
        $this->assertSame($return.'?result=failed', $failed->headers->get('Location'));
        $this->assertSame(ListingPromotion::PENDING, ListingPromotion::query()->where('stripe_checkout_session_id', 'cs_return_3')->value('status'));

        $paid = $this->get(route('listings.promote.success', [
            'session_id' => 'cs_return_3',
            'app_return' => $return,
        ]));
        $this->assertSame($return.'?result=paid', $paid->headers->get('Location'));
        $this->assertSame(ListingPromotion::ACTIVE, ListingPromotion::query()->where('stripe_checkout_session_id', 'cs_return_3')->value('status'));

        $this->get(route('listings.promote.success', [
            'session_id' => 'cs_return_3',
            'app_return' => 'https://evil.example/steal',
        ]))->assertRedirect(route('dashboard'));

        $this->assertSame(1, ListingPromotion::query()->where('status', ListingPromotion::ACTIVE)->count());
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
            ->assertSee(__('messages.payment_empty'))
            ->assertDontSee('Gold');

        $this->actingAs($owner)
            ->get(route('spending.index'))
            ->assertOk()
            ->assertSee('Gold')
            ->assertSee($listing->fresh()->title);

        $promotion = ListingPromotion::query()->first();
        $this->assertNull($promotion->invoice_number);

        $this->actingAs($owner)
            ->get(route('payments.invoice', $promotion))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->assertNotNull($promotion->fresh()->invoice_number);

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
            ->assertJsonCount(0, 'data');

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/app/my/spending')
            ->assertOk()
            ->assertJsonPath('data.0.reason', 'boost')
            ->assertJsonPath('data.0.description', 'Gold — '.$listing->fresh()->title);
    }

    public function test_admin_sponsorships_and_payments_are_paginated(): void
    {
        $admin = User::factory()->admin()->create();
        [$owner, $listing] = $this->ownerListing();

        foreach (range(1, 21) as $i) {
            ListingPromotion::query()->create([
                'listing_id' => $listing->id,
                'user_id' => $owner->id,
                'plan_name' => $i === 1 ? 'Oldest Pay' : ($i === 21 ? 'Newest Pay' : 'Middle '.$i),
                'price_cents' => 500,
                'currency' => 'EUR',
                'duration_days' => 7,
                'border_color' => '#112233',
                'priority' => 1,
                'status' => ListingPromotion::ACTIVE,
                'starts_at' => now()->subHour(),
                'ends_at' => now()->addDays($i),
            ]);
        }

        $oldest = ListingPromotion::query()->where('plan_name', 'Oldest Pay')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('admin.payments.index'))
            ->assertOk()
            ->assertSee('Newest Pay')
            ->assertDontSee('Oldest Pay')
            ->assertSee('page=2', false);

        $this->actingAs($admin)
            ->get(route('admin.payments.index', ['page' => 2]))
            ->assertOk()
            ->assertSee('Oldest Pay')
            ->assertDontSee('Newest Pay');

        $this->actingAs($admin)
            ->get(route('admin.sponsorships.index'))
            ->assertOk()
            ->assertSee('Oldest Pay')
            ->assertDontSee('Newest Pay')
            ->assertSee($oldest->adminPaymentUrl(), false)
            ->assertSee('page=2', false);
    }

    public function test_sales_admin_lists_payments_and_active_sponsorships(): void
    {
        $this->travelTo(now());
        $admin = User::factory()->admin()->create();
        [$owner, $listing] = $this->ownerListing();
        $owner->update(['name' => 'Dev Seller']);
        $listing->update(['ad_name' => 'Actyon']);
        Company::query()->create([
            'user_id' => $owner->id,
            'name' => 'Няква Фирма',
            'slug' => 'niakva-firma-sales',
        ]);
        $this->activate($listing, $owner, 'Gold', '#D4AF37', 10);
        $canceled = ListingPromotion::query()->create([
            'listing_id' => $listing->id,
            'user_id' => $owner->id,
            'plan_name' => 'Silver',
            'price_cents' => 200,
            'currency' => 'EUR',
            'duration_days' => 3,
            'border_color' => '#C0C0C0',
            'priority' => 1,
            'status' => ListingPromotion::CANCELED,
        ]);
        $active = ListingPromotion::query()->where('status', ListingPromotion::ACTIVE)->first();

        $this->actingAs($admin)
            ->get(route('admin.sales'))
            ->assertOk()
            ->assertSee(__('admin.sales_empty'))
            ->assertSee(route('admin.sponsorships.index'), false)
            ->assertSee(route('admin.payments.index'), false)
            ->assertDontSee('BMW 3 Series Actyon')
            ->assertDontSee(route('payments.invoice', $active), false);

        $this->actingAs($admin)
            ->get(route('admin.sponsorships.index'))
            ->assertOk()
            ->assertSee(__('admin.sales_active_heading'))
            ->assertSee('BMW 3 Series Actyon')
            ->assertSee('Dev Seller')
            ->assertSee('Няква Фирма')
            ->assertSee($owner->email)
            ->assertSee(__('admin.time_left_days', ['days' => 7, 'hours' => 0]))
            ->assertSee($active->adminPaymentUrl(), false)
            ->assertSee(route('admin.users.show', $owner), false)
            ->assertSee(route('admin.companies.show', $owner->company), false)
            ->assertSee(route('listings.show', $listing), false)
            ->assertDontSee(__('admin.sales_status_canceled'));

        $this->actingAs($admin)
            ->get(route('admin.payments.index'))
            ->assertOk()
            ->assertSee(__('admin.sales_payments_heading'))
            ->assertSee('BMW 3 Series Actyon')
            ->assertSee('Dev Seller')
            ->assertSee('Няква Фирма')
            ->assertSee($owner->email)
            ->assertSee(__('admin.sales_status_paid'))
            ->assertSee(__('admin.sales_status_canceled'))
            ->assertSee(route('payments.invoice', $active), false)
            ->assertSee(now()->year.'-0001')
            ->assertDontSee(route('payments.invoice', $canceled), false);

        $this->actingAs($admin)
            ->get(route('payments.invoice', $active))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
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
            'stripe_checkout_session_id' => 'cs_legacy_'.$listing->id.'_'.$priority,
            'stripe_payment_intent_id' => 'pi_legacy_'.$listing->id.'_'.$priority,
        ]);
    }
}

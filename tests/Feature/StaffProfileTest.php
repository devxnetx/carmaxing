<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Enums\ListingStatus;
use App\Mail\StaffInviteMail;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\Message;
use App\Models\PromotionPlan;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use App\Support\ActingProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class StaffProfileTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function test_invites_stop_at_ten_active_slots_and_one_every_two_seconds(): void
    {
        Mail::fake();
        [$owner, $company] = $this->dealer();

        $this->actingAs($owner)
            ->get(route('company.staff'))
            ->assertOk()
            ->assertSee(__('messages.staff_role_staff'));

        $this->actingAs($owner)
            ->from(route('company.staff'))
            ->post(route('company.staff.store'), [
                'email' => $owner->email,
                'role' => 'staff',
            ])
            ->assertRedirect(route('company.staff'))
            ->assertSessionHasErrors(['email' => __('messages.staff_invite_self')]);

        $this->actingAs($owner)
            ->from(route('company.staff'))
            ->post(route('company.staff.store'), [
                'email' => 'first@example.com',
                'role' => 'manager',
            ])
            ->assertRedirect(route('company.staff'))
            ->assertSessionHasErrors('role');

        $this->actingAs($owner)
            ->post(route('company.staff.store'), [
                'email' => 'first@example.com',
                'role' => 'staff',
            ])
            ->assertRedirect()
            ->assertSessionHas('success', __('messages.staff_invited'));

        Mail::assertSent(StaffInviteMail::class, fn (StaffInviteMail $mail) => $mail->hasTo('first@example.com'));
        $this->assertNull(User::query()->where('email', 'first@example.com')->first());

        $this->actingAs($owner)
            ->from(route('company.staff'))
            ->post(route('company.staff.store'), [
                'email' => 'second@example.com',
                'role' => 'staff',
            ])
            ->assertRedirect(route('company.staff'))
            ->assertSessionHasErrors(['email' => __('messages.staff_invite_fast')]);

        $this->travel(2)->seconds();

        $this->actingAs($owner)
            ->post(route('company.staff.store'), [
                'email' => 'second@example.com',
                'role' => 'staff',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        for ($index = 3; $index <= 10; $index++) {
            $this->travel(2)->seconds();
            $this->actingAs($owner)
                ->post(route('company.staff.store'), [
                    'email' => "person{$index}@example.com",
                    'role' => 'staff',
                ])
                ->assertRedirect()
                ->assertSessionHas('success');
        }

        $this->travel(2)->seconds();
        $this->actingAs($owner)
            ->from(route('company.staff'))
            ->post(route('company.staff.store'), [
                'email' => 'overflow@example.com',
                'role' => 'staff',
            ])
            ->assertRedirect(route('company.staff'))
            ->assertSessionHasErrors(['email' => __('messages.staff_invite_cap')]);

        $member = CompanyMember::query()->where('email', 'first@example.com')->firstOrFail();
        $this->travel(2)->seconds();
        $this->actingAs($owner)
            ->delete(route('company.staff.destroy', $member))
            ->assertRedirect()
            ->assertSessionHas('success', __('messages.staff_revoked'));

        $this->assertSame(CompanyMember::REVOKED, $member->fresh()->status);

        CompanyMember::query()
            ->where('company_id', $company->id)
            ->update(['created_at' => now()->subDay()]);

        $this->travel(2)->seconds();
        $this->actingAs($owner)
            ->post(route('company.staff.store'), [
                'email' => 'overflow@example.com',
                'role' => 'staff',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(10, CompanyMember::query()
            ->where('company_id', $company->id)
            ->whereIn('status', [CompanyMember::PENDING, CompanyMember::ACCEPTED])
            ->count());
    }

    #[Test]
    public function test_a_company_can_send_ten_invites_in_a_day(): void
    {
        Mail::fake();
        [$owner, $company] = $this->dealer();

        foreach (range(1, 10) as $index) {
            CompanyMember::query()->create([
                'company_id' => $company->id,
                'email' => "day{$index}@example.com",
                'role' => CompanyMember::ROLE_STAFF,
                'status' => CompanyMember::REVOKED,
                'invited_by' => $owner->id,
            ]);
        }

        CompanyMember::query()
            ->where('company_id', $company->id)
            ->update(['created_at' => now()->subMinute()]);

        $this->actingAs($owner)
            ->from(route('company.staff'))
            ->post(route('company.staff.store'), [
                'email' => 'eleventh@example.com',
                'role' => 'staff',
            ])
            ->assertRedirect(route('company.staff'))
            ->assertSessionHasErrors(['email' => __('messages.staff_invite_daily')]);

        $this->assertSame(10, CompanyMember::query()->where('company_id', $company->id)->count());
    }

    #[Test]
    public function test_a_registered_person_decides_the_invite_on_a_page_without_the_navigation(): void
    {
        Mail::fake();
        [$owner, $company] = $this->dealer();
        $person = User::factory()->create([
            'email' => 'known.person@example.com',
            'account_type' => AccountType::Private,
        ]);

        $this->actingAs($owner)
            ->post(route('company.staff.store'), [
                'email' => 'Known.Person@example.com',
                'role' => 'staff',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        Mail::assertNothingSent();
        $member = CompanyMember::query()->firstOrFail();
        $this->assertSame($person->id, $member->user_id);
        $this->assertSame(CompanyMember::PENDING, $member->status);

        $this->actingAs($person)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(__('messages.staff_invite_screen', ['company' => $company->name]))
            ->assertSee(__('messages.staff_invite_later'));

        $this->actingAs($person)
            ->from(route('dashboard'))
            ->post(route('staff.invite.dismiss'))
            ->assertRedirect(route('dashboard'));

        $this->actingAs($person)
            ->get(route('search'))
            ->assertOk()
            ->assertDontSee(__('messages.staff_invite_screen', ['company' => $company->name]));

        $this->actingAs($person)
            ->get(route('staff.invite'))
            ->assertOk()
            ->assertSee($company->name)
            ->assertSee(__('messages.staff_invite_screen', ['company' => $company->name]))
            ->assertSee(__('messages.staff_invite_accept'))
            ->assertSee(__('messages.staff_invite_decline'))
            ->assertDontSee('bottom-nav', false)
            ->assertDontSee('site-header', false)
            ->assertDontSee('profile-phone', false);

        $accepted = $this->actingAs($person)->post(route('staff.invite.accept', $member));
        $accepted->assertRedirect(route('dashboard'));
        $accepted->assertSessionMissing(ActingProfile::SESSION_KEY);

        $person->refresh();
        $this->assertSame(AccountType::Private, $person->account_type);
        $this->assertSame(CompanyMember::ACCEPTED, $member->fresh()->status);

        $this->actingAs($person)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-profile-action="company">'.__('messages.switch_to_company'), false)
            ->assertSee(__('messages.switch_profile_title'))
            ->assertDontSee('data-profile-action="personal"', false)
            ->assertDontSee(__('messages.switch_profile'))
            ->assertDontSee('#facc15', false)
            ->assertDontSee(__('messages.staff_invite_screen', ['company' => $company->name]));
    }

    #[Test]
    public function test_declining_frees_the_slot_and_personal_mode_keeps_private_links(): void
    {
        Mail::fake();
        [$owner, $company] = $this->dealer();
        $person = User::factory()->create(['email' => 'decline@example.com']);

        $this->actingAs($owner)->post(route('company.staff.store'), [
            'email' => $person->email,
            'role' => 'staff',
        ])->assertRedirect();

        $member = CompanyMember::query()->firstOrFail();
        $this->actingAs($person)
            ->post(route('staff.invite.decline', $member))
            ->assertRedirect(route('dashboard'));

        $this->assertSame(CompanyMember::DECLINED, $member->fresh()->status);
        $this->assertSame(0, CompanyMember::query()
            ->where('company_id', $company->id)
            ->whereIn('status', [CompanyMember::PENDING, CompanyMember::ACCEPTED])
            ->count());

        $this->actingAs($owner)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(__('messages.top_up'))
            ->assertSee(route('campaigns.index'), false)
            ->assertSee(route('company.staff'), false)
            ->assertDontSee(route('saved-searches.index'), false);

        $this->actingAs($owner)
            ->withSession([ActingProfile::SESSION_KEY => 'personal'])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee(route('saved-searches.index'), false)
            ->assertSee(route('campaigns.index'), false)
            ->assertDontSee('data-profile-action="personal"', false);

        $this->actingAs($owner)
            ->post(route('profile.switch'), ['profile' => 'personal'])
            ->assertForbidden();
    }

    #[Test]
    public function test_staff_manage_the_company_cars_and_inbox_without_owner_tools(): void
    {
        [$owner, $company] = $this->dealer();
        $staff = User::factory()->create(['wallet_balance_cents' => 0]);
        $owner->forceFill(['wallet_balance_cents' => 5000])->save();
        CompanyMember::query()->create([
            'company_id' => $company->id,
            'email' => $staff->email,
            'user_id' => $staff->id,
            'role' => CompanyMember::ROLE_STAFF,
            'status' => CompanyMember::ACCEPTED,
            'invited_by' => $owner->id,
            'responded_at' => now(),
        ]);

        $brand = VehicleBrand::query()->create(['name' => 'Staff', 'slug' => 'staff-brand']);
        $model = VehicleModel::query()->create([
            'brand_id' => $brand->id,
            'name' => 'Crew',
            'slug' => 'staff-crew',
        ]);
        $listing = $this->car($owner, $company, $brand, $model, 'Company car');
        $privateCar = $this->car($owner, null, $brand, $model, 'Private car');
        $buyer = User::factory()->create();
        $companyThread = $this->thread($listing, $buyer, $owner, 'Фирмена кола?');
        $this->thread($privateCar, $buyer, $owner, 'Лична кола?');
        $other = $this->car($buyer, null, $brand, $model, 'Buyer car');
        $this->thread($other, $owner, $buyer, 'Купувам.');

        $session = [ActingProfile::SESSION_KEY => (string) $company->id];

        $this->actingAs($staff)
            ->withSession($session)
            ->put(route('listings.update', $listing), [
                'brand_id' => $brand->id,
                'model_id' => $model->id,
                'price' => 9100,
                'currency' => 'EUR',
                'year' => 2020,
                'location_type' => 'abroad',
                'country_code' => 'DE',
                'photo_order_submitted' => '1',
            ])
            ->assertRedirect();

        $listing->refresh();
        $this->assertSame($owner->id, $listing->user_id);
        $this->assertSame($company->id, $listing->company_id);
        $this->assertSame(9100, (int) $listing->price);

        $this->actingAs($staff, 'sanctum')
            ->withHeader(ActingProfile::HEADER, (string) $company->id)
            ->postJson('/api/app/conversations/'.$companyThread->id, ['body' => 'Да, налична е.'])
            ->assertOk();

        $this->assertSame($owner->id, Message::query()->where('body', 'Да, налична е.')->value('user_id'));

        $this->actingAs($staff, 'sanctum')
            ->withHeader(ActingProfile::HEADER, (string) $company->id)
            ->getJson('/api/app/conversations')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $companyThread->id);

        $this->flushHeaders()
            ->withSession([ActingProfile::SESSION_KEY => ''])
            ->actingAs($staff, 'sanctum')
            ->getJson('/api/app/conversations')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $plan = PromotionPlan::query()->create([
            'name' => 'Gold',
            'description' => 'Top of the model.',
            'price_cents' => 950,
            'currency' => 'EUR',
            'duration_days' => 7,
            'border_color' => '#D4AF37',
            'priority' => 10,
            'is_active' => true,
        ]);

        $this->actingAs($staff, 'sanctum')
            ->withHeader(ActingProfile::HEADER, (string) $company->id)
            ->postJson('/api/app/my/listings/'.$listing->id.'/promote', ['plan_id' => $plan->id])
            ->assertOk()
            ->assertJsonPath('balance_cents', 4050);

        $this->assertSame(4050, $owner->fresh()->wallet_balance_cents);
        $this->assertSame(0, $staff->fresh()->wallet_balance_cents);

        $this->actingAs($staff)
            ->withSession($session)
            ->post(route('listings.bump', $listing))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('success');

        $this->assertSame(3950, $owner->fresh()->wallet_balance_cents);
        $this->assertSame(0, $staff->fresh()->wallet_balance_cents);

        $this->actingAs($staff)
            ->withSession($session)
            ->get(route('company.staff'))
            ->assertForbidden();

        $this->actingAs($staff)
            ->withSession($session)
            ->get(route('wallet.show'))
            ->assertRedirect(route('dashboard'));

        $this->actingAs($staff)
            ->withSession($session)
            ->get(route('settings'))
            ->assertOk()
            ->assertDontSee(__('messages.api_keys'));

        $this->actingAs($staff)
            ->withSession($session)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-profile-action="personal">'.__('messages.profile_personal'), false)
            ->assertDontSee('data-profile-action="company"', false)
            ->assertDontSee(__('messages.switch_profile'))
            ->assertSee(route('messages.index'), false)
            ->assertDontSee(route('payments.index'), false)
            ->assertDontSee(route('company.staff'), false)
            ->assertDontSee(route('saved-searches.index'), false)
            ->assertDontSee(route('campaigns.index'), false);

        $this->actingAs($staff, 'sanctum')
            ->withHeader(ActingProfile::HEADER, (string) $company->id)
            ->getJson('/api/app/me')
            ->assertOk()
            ->assertJsonPath('data.acting.type', 'company')
            ->assertJsonPath('data.acting.id', $company->id)
            ->assertJsonPath('data.acting.owner', false)
            ->assertJsonPath('data.can_switch', true)
            ->assertJsonPath('data.wallet_balance_cents', 3950)
            ->assertJsonPath('data.pending_invite', null);

        $this->actingAs($staff, 'sanctum')
            ->withHeader(ActingProfile::HEADER, (string) $company->id)
            ->getJson('/api/app/my/listings')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $listing->id);

        $this->actingAs($owner, 'sanctum')
            ->withHeader(ActingProfile::HEADER, '999999')
            ->getJson('/api/app/me')
            ->assertOk()
            ->assertJsonPath('data.acting.id', $company->id)
            ->assertJsonPath('data.acting.owner', true);

        $this->actingAs($owner, 'sanctum')
            ->withHeader(ActingProfile::HEADER, 'personal')
            ->getJson('/api/app/me')
            ->assertOk()
            ->assertJsonPath('data.acting.type', 'company')
            ->assertJsonPath('data.acting.id', $company->id)
            ->assertJsonPath('data.can_switch', false)
            ->assertJsonPath('data.profiles.0.type', 'company');

        $this->actingAs($owner, 'sanctum')
            ->postJson('/api/app/profile/switch', ['profile' => 'personal'])
            ->assertForbidden();
    }

    #[Test]
    public function test_the_app_shows_a_pending_invite_before_the_account_is_used(): void
    {
        Mail::fake();
        [$owner, $company] = $this->dealer();
        $person = User::factory()->create(['email' => 'app.invite@example.com']);

        $this->actingAs($owner)->post(route('company.staff.store'), [
            'email' => $person->email,
            'role' => 'staff',
        ])->assertRedirect();

        $member = CompanyMember::query()->firstOrFail();

        $this->actingAs($person, 'sanctum')
            ->getJson('/api/app/me')
            ->assertOk()
            ->assertJsonPath('data.pending_invite.id', $member->id)
            ->assertJsonPath('data.pending_invite.company_name', 'Company Ltd')
            ->assertJsonPath('data.pending_invite.message', __('messages.staff_invite_screen', ['company' => 'Company Ltd']))
            ->assertJsonPath('data.account_type', $person->account_type?->value);

        $this->actingAs($person, 'sanctum')
            ->postJson('/api/app/invites/'.$member->id.'/accept')
            ->assertOk()
            ->assertJsonPath('data.pending_invite', null)
            ->assertJsonPath('data.can_switch', true)
            ->assertJsonPath('data.acting.type', 'personal');

        $person->refresh();
        $this->assertNotSame(AccountType::Company, $person->account_type);
        $this->assertSame(CompanyMember::ACCEPTED, $member->fresh()->status);
        $this->assertCount(2, ActingProfile::profiles($person));
    }

    #[Test]
    public function test_owner_and_staff_cannot_act_as_buyers_on_their_company_car(): void
    {
        [$owner, $company] = $this->dealer();
        $staff = User::factory()->create();
        $former = User::factory()->create();
        $stranger = User::factory()->create();
        CompanyMember::query()->create([
            'company_id' => $company->id,
            'email' => $staff->email,
            'user_id' => $staff->id,
            'role' => CompanyMember::ROLE_STAFF,
            'status' => CompanyMember::ACCEPTED,
            'invited_by' => $owner->id,
            'responded_at' => now(),
        ]);
        CompanyMember::query()->create([
            'company_id' => $company->id,
            'email' => $former->email,
            'user_id' => $former->id,
            'role' => CompanyMember::ROLE_STAFF,
            'status' => CompanyMember::REVOKED,
            'invited_by' => $owner->id,
            'responded_at' => now(),
        ]);

        $brand = VehicleBrand::query()->create(['name' => 'Own', 'slug' => 'own-brand']);
        $model = VehicleModel::query()->create([
            'brand_id' => $brand->id,
            'name' => 'Lot',
            'slug' => 'own-lot',
        ]);
        $listing = $this->car($owner, $company, $brand, $model, 'Company auction');
        $listing->update([
            'pricing_type' => 'auction',
            'price' => 5000,
            'auction_start_price' => 5000,
            'auction_ends_at' => now()->addDays(14),
        ]);

        $show = route('listings.show', $listing);

        foreach ([$owner, $staff] as $member) {
            $this->actingAs($member)
                ->from($show)
                ->post(route('listings.bids.store', $listing), ['amount' => 5000])
                ->assertRedirect($show)
                ->assertSessionHasErrors(['amount' => __('messages.bid_own_listing')]);

            $this->actingAs($member)
                ->post(route('listings.messages.start', $listing), ['prompt' => 'interest'])
                ->assertForbidden();

            $this->actingAs($member)
                ->from($show)
                ->post(route('listings.favorite', $listing))
                ->assertRedirect($show)
                ->assertSessionHasErrors(['favorite' => __('messages.own_listing_action')]);
        }

        $this->assertSame(0, $listing->bids()->count());
        $this->assertSame(0, Conversation::query()->where('listing_id', $listing->id)->count());

        foreach ([$former, $stranger] as $buyer) {
            $this->actingAs($buyer)
                ->from($show)
                ->post(route('listings.favorite', $listing))
                ->assertRedirect();
        }

        $this->actingAs($former)
            ->from($show)
            ->post(route('listings.messages.start', $listing), ['prompt' => 'interest'])
            ->assertRedirect();

        $this->actingAs($stranger)
            ->from($show)
            ->post(route('listings.bids.store', $listing), ['amount' => 5000])
            ->assertRedirect($show)
            ->assertSessionHas('success');

        $bid = $listing->bids()->firstOrFail();

        $this->actingAs($staff)
            ->post(route('listings.bids.accept', [$listing, $bid]))
            ->assertForbidden();

        $this->actingAs($staff)
            ->withSession([ActingProfile::SESSION_KEY => (string) $company->id])
            ->post(route('listings.bids.accept', [$listing, $bid]))
            ->assertRedirect();

        $listing->refresh();
        $this->assertSame($bid->id, (int) $listing->accepted_bid_id);
        $this->assertSame(ListingStatus::Sold, $listing->status);
    }

    /** @return array{0: User, 1: Company} */
    private function dealer(): array
    {
        $owner = User::factory()->create([
            'account_type' => AccountType::Company,
            'email' => 'owner-'.str()->lower(str()->random(6)).'@dealer.test',
        ]);
        $company = Company::query()->create([
            'user_id' => $owner->id,
            'name' => 'Company Ltd',
            'slug' => 'company-ltd-'.str()->lower(str()->random(6)),
        ]);

        return [$owner, $company];
    }

    private function car(User $owner, ?Company $company, VehicleBrand $brand, VehicleModel $model, string $title): Listing
    {
        return Listing::query()->create([
            'user_id' => $owner->id,
            'company_id' => $company?->id,
            'brand_id' => $brand->id,
            'model_id' => $model->id,
            'title' => $title,
            'slug' => str($title)->slug().'-'.str()->lower(str()->random(5)),
            'status' => ListingStatus::Published,
            'price' => 9000,
            'currency' => 'EUR',
            'year' => 2020,
            'published_at' => now()->subDay(),
            'expires_at' => now()->addMonths(6),
        ]);
    }

    private function thread(Listing $listing, User $buyer, User $seller, string $body): Conversation
    {
        $conversation = Conversation::query()->create([
            'listing_id' => $listing->id,
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'last_message_at' => now(),
        ]);
        Message::query()->create([
            'conversation_id' => $conversation->id,
            'user_id' => $buyer->id,
            'body' => $body,
        ]);

        return $conversation;
    }
}

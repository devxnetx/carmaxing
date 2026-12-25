<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Mail\LoginCodeMail;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\User;
use App\Support\ActingProfile;
use App\Support\AuthenticatedAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tests\TestCase;

class AccountSwitchTest extends TestCase
{
    use RefreshDatabase;

    public function test_add_profile_opens_login_and_keeps_the_signed_in_account(): void
    {
        Mail::fake();
        $current = User::factory()->create(['name' => 'Current Seller']);
        $other = User::factory()->create([
            'name' => 'Other Seller',
            'email' => 'other@example.com',
            'onboarding_completed_at' => now(),
        ]);

        $this->actingAs($current)
            ->get(route('login'))
            ->assertRedirect(route('dashboard'));

        $this->actingAs($current)
            ->get(route('login', ['add' => 1]))
            ->assertOk()
            ->assertSee(__('messages.add_profile_note'));

        $this->actingAs($current)
            ->post(route('login.store'), ['email' => $other->email])
            ->assertRedirect(route('login.code.show'));

        $this->actingAs($current)
            ->post(route('login.code'), ['code' => $this->sentCode()])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($other);
        $this->assertEqualsCanonicalizing(
            [$current->id, $other->id],
            session(AuthenticatedAccounts::SESSION_KEY),
        );
    }

    public function test_switch_profile_changes_the_active_account_and_logout_keeps_the_other(): void
    {
        $current = User::factory()->create(['name' => 'Current Seller']);
        $other = User::factory()->create(['name' => 'Other Seller', 'email' => 'other@example.com']);
        $stranger = User::factory()->create();
        $session = [AuthenticatedAccounts::SESSION_KEY => [$current->id, $other->id]];

        $this->actingAs($current)
            ->withSession($session)
            ->get(route('settings'))
            ->assertOk()
            ->assertSee(__('messages.add_profile'))
            ->assertSee('open-account-switch', false)
            ->assertSee($other->email);

        $this->actingAs($current)
            ->withSession($session)
            ->post(route('account.switch'), ['user' => $stranger->id])
            ->assertForbidden();
        $this->assertAuthenticatedAs($current);

        $this->actingAs($current)
            ->withSession($session)
            ->post(route('account.switch'), ['user' => $other->id])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($other);

        $this->post(route('logout'))->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($current);

        $this->post(route('logout'))->assertRedirect(route('home'));
        $this->assertGuest();
    }

    public function test_google_add_profile_opens_the_account_chooser_and_keeps_both(): void
    {
        Socialite::fake('google', SocialiteUser::fake([
            'id' => 'google-other',
            'name' => 'Other Google',
            'email' => 'other-google@example.com',
            'avatar' => null,
        ]));

        $current = User::factory()->create([
            'name' => 'Current Seller',
            'onboarding_completed_at' => now(),
        ]);
        $other = User::factory()->create([
            'name' => 'Other Google',
            'email' => 'other-google@example.com',
            'onboarding_completed_at' => now(),
        ]);

        $this->actingAs($current)
            ->get(route('login', ['add' => 1]))
            ->assertOk()
            ->assertSee('/auth/google?add=1', false);

        $this->actingAs($current)
            ->get('/auth/google?add=1')
            ->assertRedirect('https://socialite.fake/google/authorize');

        $this->get('/auth/google/callback')->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($other);
        $this->assertEqualsCanonicalizing(
            [$current->id, $other->id],
            session(AuthenticatedAccounts::SESSION_KEY),
        );
    }

    public function test_a_signed_in_google_visit_without_add_still_stays_on_the_current_profile(): void
    {
        $user = User::factory()->create(['onboarding_completed_at' => now()]);

        $this->actingAs($user)
            ->get('/auth/google')
            ->assertRedirect(route('dashboard'));
    }

    public function test_a_company_account_cannot_leave_for_a_personal_profile(): void
    {
        $owner = User::factory()->create([
            'name' => 'Dealer Owner',
            'account_type' => AccountType::Company,
            'onboarding_completed_at' => now(),
        ]);
        Company::query()->create([
            'user_id' => $owner->id,
            'name' => 'Switch Dealer',
            'slug' => 'switch-dealer',
        ]);
        $other = User::factory()->admin()->create(['name' => 'Other Seller', 'email' => 'other@example.com']);
        $accounts = [AuthenticatedAccounts::SESSION_KEY => [$owner->id, $other->id]];

        $this->actingAs($owner)
            ->withSession($accounts)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('open-account-switch', false)
            ->assertSee('Switch Dealer')
            ->assertSee(__('messages.dealer_seller'))
            ->assertSee(__('messages.profile_personal'))
            ->assertSee(__('admin.title'))
            ->assertSee('other@example.com')
            ->assertDontSee('data-profile-action="personal"', false)
            ->assertDontSee('data-profile-action="company"', false);

        $this->actingAs($owner)
            ->withSession($accounts + [ActingProfile::SESSION_KEY => 'personal'])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('open-account-switch', false)
            ->assertSee(route('campaigns.index'), false)
            ->assertDontSee(route('saved-searches.index'), false)
            ->assertDontSee('data-profile-action="personal"', false);

        $this->actingAs($owner)
            ->post(route('profile.switch'), ['profile' => 'personal'])
            ->assertForbidden();
    }

    public function test_account_switch_is_hidden_while_a_private_user_manages_a_company(): void
    {
        $owner = User::factory()->create([
            'account_type' => AccountType::Company,
            'onboarding_completed_at' => now(),
        ]);
        $company = Company::query()->create([
            'user_id' => $owner->id,
            'name' => 'Managed Dealer',
            'slug' => 'managed-dealer',
        ]);
        $staff = User::factory()->create(['name' => 'Invited Manager', 'email' => 'manager@example.com']);
        CompanyMember::query()->create([
            'company_id' => $company->id,
            'email' => $staff->email,
            'user_id' => $staff->id,
            'role' => CompanyMember::ROLE_STAFF,
            'status' => CompanyMember::ACCEPTED,
            'invited_by' => $owner->id,
            'responded_at' => now(),
        ]);
        $other = User::factory()->create(['email' => 'second@example.com']);
        $accounts = [AuthenticatedAccounts::SESSION_KEY => [$staff->id, $other->id]];

        $this->actingAs($staff)
            ->withSession($accounts + [ActingProfile::SESSION_KEY => (string) $company->id])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('open-account-switch', false)
            ->assertSee('data-profile-action="personal">'.__('messages.profile_personal'), false);

        $this->actingAs($staff)
            ->withSession($accounts + [ActingProfile::SESSION_KEY => 'personal'])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('open-account-switch', false)
            ->assertSee('data-profile-action="company">'.__('messages.switch_to_company'), false)
            ->assertDontSee('data-profile-action="personal"', false);
    }

    public function test_one_account_can_add_a_profile_but_has_no_switch_button(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('settings'))
            ->assertOk()
            ->assertSee(__('messages.add_profile'))
            ->assertDontSee('open-account-switch', false);
    }

    private function sentCode(): string
    {
        $code = null;
        Mail::assertSent(LoginCodeMail::class, function (LoginCodeMail $mail) use (&$code) {
            $code = $mail->code;

            return true;
        });

        return (string) $code;
    }
}

<?php

namespace Tests\Feature;

use App\Mail\LoginCodeMail;
use App\Models\User;
use App\Support\AuthenticatedAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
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

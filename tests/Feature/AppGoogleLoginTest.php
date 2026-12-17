<?php

namespace Tests\Feature;

use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AppGoogleLoginTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function test_google_callback_returns_a_one_time_code_the_app_can_exchange(): void
    {
        Socialite::fake('google', SocialiteUser::fake([
            'id' => 'google-ada',
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.com',
            'avatar' => null,
        ]));

        $return = 'exp://127.0.0.1:8081/--/auth';

        $this->get('/auth/google?app_redirect='.urlencode($return))
            ->assertRedirect('https://socialite.fake/google/authorize');

        $location = $this->get('/auth/google/callback')->headers->get('Location');

        $this->assertIsString($location);
        $this->assertStringStartsWith($return.'?code=', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $code = $query['code'] ?? '';
        $this->assertIsString($code);
        $this->assertGreaterThanOrEqual(32, strlen($code));

        $this->assertDatabaseHas('users', [
            'email' => 'ada@example.com',
            'name' => 'Ada Lovelace',
        ]);
        $this->assertSame(1, SocialAccount::query()->where('provider', 'google')->where('provider_id', 'google-ada')->count());

        $token = $this->postJson('/api/app/login/google', ['code' => $code])
            ->assertOk()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('user.email', 'ada@example.com')
            ->json('token');

        $this->withToken($token)->getJson('/api/app/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'ada@example.com');

        $this->postJson('/api/app/login/google', ['code' => $code])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');
    }

    #[Test]
    public function test_google_callback_reuses_an_existing_social_account(): void
    {
        $user = User::factory()->create([
            'email' => 'ada@example.com',
            'name' => 'Ada',
        ]);
        $user->socialAccounts()->create([
            'provider' => 'google',
            'provider_id' => 'google-ada',
        ]);

        Socialite::fake('google', SocialiteUser::fake([
            'id' => 'google-ada',
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.com',
            'avatar' => null,
        ]));

        $this->withSession(['app.auth_redirect' => 'exp://127.0.0.1:8081/--/auth'])
            ->get('/auth/google/callback');

        $this->assertSame(1, User::query()->where('email', 'ada@example.com')->count());
    }

    #[Test]
    public function test_website_google_callback_still_opens_onboarding(): void
    {
        Socialite::fake('google', SocialiteUser::fake([
            'id' => 'google-ada',
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.com',
            'avatar' => null,
        ]));

        $this->get('/auth/google/callback')
            ->assertRedirect(route('onboarding.show'));

        $this->assertAuthenticatedAs(User::query()->where('email', 'ada@example.com')->first());
    }

    #[Test]
    public function test_website_google_login_continues_when_welcome_mail_fails(): void
    {
        Mail::shouldReceive('to')->once()->andReturnSelf();
        Mail::shouldReceive('send')->once()->andThrow(new \RuntimeException(
            'Request to Resend API failed. Reason: You can only send testing emails to your own email address.'
        ));

        Socialite::fake('google', SocialiteUser::fake([
            'id' => 'google-ada',
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.com',
            'avatar' => null,
        ]));

        $this->get('/auth/google/callback')
            ->assertRedirect(route('onboarding.show'));

        $this->assertAuthenticatedAs(User::query()->where('email', 'ada@example.com')->first());
    }

    #[Test]
    public function test_app_google_starts_when_the_browser_is_already_logged_into_the_site(): void
    {
        Socialite::fake('google', SocialiteUser::fake([
            'id' => 'google-ada',
            'email' => 'ada@example.com',
            'avatar' => null,
        ]));

        $user = User::factory()->create();
        $return = 'exp://127.0.0.1:8081/--/auth';

        $this->actingAs($user)
            ->get('/auth/google?app_redirect='.urlencode($return))
            ->assertRedirect('https://socialite.fake/google/authorize');

        $location = $this->actingAs($user)
            ->withSession(['app.auth_redirect' => $return])
            ->get('/auth/google/callback')
            ->headers->get('Location');

        $this->assertIsString($location);
        $this->assertStringStartsWith($return.'?code=', $location);
    }

    #[Test]
    public function test_logged_in_website_visit_does_not_start_google_again(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/auth/google')
            ->assertRedirect(route('dashboard'));
    }

    #[Test]
    public function test_app_redirect_rejects_web_addresses(): void
    {
        $this->get('/auth/google?app_redirect='.urlencode('https://evil.example/steal'))
            ->assertBadRequest();
    }
}

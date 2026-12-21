<?php

namespace Tests\Feature;

use App\Mail\LoginCodeMail;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class EmailLoginTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function test_a_new_email_signs_in_with_a_code_and_goes_to_onboarding(): void
    {
        Mail::fake();

        $this->post(route('login.store'), [
            'email' => 'Ada@Example.com',
        ])->assertRedirect(route('login.code.show'));

        $code = $this->sentCode();

        $this->post(route('login.code'), ['code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->post(route('login.code'), ['code' => $code])
            ->assertRedirect(route('onboarding.show'));

        $this->assertAuthenticated();
        $user = User::query()->where('email', 'ada@example.com')->first();
        $this->assertNotNull($user);
        $this->assertTrue($user->needsOnboarding());

        $this->post(route('onboarding.store'), [
            'account_type' => 'private',
            'phone' => '888123456',
        ])->assertRedirect(route('dashboard'));

        $this->assertFalse($user->fresh()->needsOnboarding());
        $this->assertSame('+359888123456', $user->fresh()->phone);
    }

    #[Test]
    public function test_an_onboarded_user_skips_onboarding_after_the_code(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'email' => 'ada@example.com',
            'onboarding_completed_at' => now(),
        ]);

        $this->post(route('login.store'), ['email' => 'ada@example.com']);
        $this->post(route('login.code'), ['code' => $this->sentCode()])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    #[Test]
    public function test_the_app_exchanges_an_email_code_and_completes_onboarding(): void
    {
        Mail::fake();

        $this->postJson('/api/app/login/email', [
            'email' => 'dealer@example.com',
        ])->assertOk();

        $token = $this->postJson('/api/app/login/email-code', [
            'email' => 'dealer@example.com',
            'code' => $this->sentCode(),
        ])->assertOk()
            ->assertJsonPath('user.email', 'dealer@example.com')
            ->assertJsonPath('user.needs_onboarding', true)
            ->json('token');

        $this->withToken($token)->postJson('/api/app/onboarding', [
            'account_type' => 'company',
            'company_name' => 'Ratola Motors',
            'company_phone' => '888123456',
            'company_city' => 'София',
            'company_address' => 'ул. Витоша 1',
            'company_eik' => '123456789',
            'company_vat_number' => 'bg123456789',
            'company_mol' => 'Иван',
        ])->assertOk()
            ->assertJsonPath('data.needs_onboarding', false)
            ->assertJsonPath('data.account_type', 'company')
            ->assertJsonPath('data.company.eik', '123456789')
            ->assertJsonPath('data.company.address', 'ул. Витоша 1');

        $company = Company::query()->where('name', 'Ratola Motors')->first();
        $this->assertNotNull($company);
        $this->assertSame('123456789', $company->eik);
        $this->assertSame('BG123456789', $company->vat_number);
        $this->assertSame('Иван', $company->mol);
    }

    private function sentCode(): string
    {
        $code = null;
        Mail::assertSent(LoginCodeMail::class, function (LoginCodeMail $mail) use (&$code) {
            $code = $mail->code;
            $mail->assertSeeInHtml($code);

            return true;
        });

        return (string) $code;
    }
}

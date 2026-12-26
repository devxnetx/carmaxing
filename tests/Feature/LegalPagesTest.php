<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AuthenticatedAccounts;
use App\Support\CookieConsent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_cookie_table_has_real_text_in_both_languages(): void
    {
        config(['services.adsense.client' => 'ca-pub-1234567890']);

        foreach (['bg', 'en'] as $locale) {
            $page = $this->get(route('legal.cookies', ['lang' => $locale]))->assertOk();

            $page->assertDontSee('cookie_inventory_')->assertDontSee('messages.')->assertDontSee(':hours');

            foreach (config('cookies.inventory') as $cookie) {
                $this->assertTrue(trans()->has('messages.'.$cookie['purpose_key'], $locale, false), $cookie['purpose_key']);
                $this->assertTrue(trans()->has('messages.'.$cookie['duration_key'], $locale, false), $cookie['duration_key']);
                $page->assertSee($cookie['name']);
            }
        }
    }

    public function test_every_cookie_the_site_sets_is_in_the_list(): void
    {
        $listed = array_column(config('cookies.inventory'), 'name');

        $this->assertContains(config('session.cookie'), $listed);
        $this->assertContains(config('cookies.consent_cookie'), $listed);
        $this->assertContains(AuthenticatedAccounts::COOKIE, $listed);
        $this->assertContains('XSRF-TOKEN', $listed);

        foreach ($this->get(route('home'))->headers->getCookies() as $cookie) {
            $this->assertContains($cookie->getName(), $listed);
        }
    }

    public function test_the_terms_name_the_email_code_as_a_way_to_sign_in(): void
    {
        $this->get(route('legal.terms', ['lang' => 'bg']))->assertSee('еднократен код, изпратен на имейла ви');
        $this->get(route('legal.terms', ['lang' => 'en']))->assertSee('one-time code sent to your email');
    }

    public function test_the_language_cookie_needs_consent_also_when_signed_in(): void
    {
        $user = User::factory()->create(['onboarding_completed_at' => now(), 'locale' => 'bg']);

        $this->actingAs($user)->get(route('locale.switch', 'en'))->assertCookieMissing('locale');
        $this->assertSame('en', $user->fresh()->locale);
        $this->put(route('settings.update'), ['locale' => 'bg'])->assertCookieMissing('locale');

        $consent = json_encode(CookieConsent::payload(true, false, false));

        $this->withCookie(config('cookies.consent_cookie'), $consent)
            ->put(route('settings.update'), ['locale' => 'en'])
            ->assertCookie('locale', 'en');
    }
}

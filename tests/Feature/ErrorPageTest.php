<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\CookieConsent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ErrorPageTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function test_missing_pages_use_the_branded_error_screen(): void
    {
        $this->get('/no-such-carmax-page')
            ->assertNotFound()
            ->assertSee('404', false)
            ->assertSee(__('errors.heading_404'))
            ->assertSee(config('app.name'), false)
            ->assertSee(__('messages.home'))
            ->assertSee(__('messages.dealers_nav'))
            ->assertSee(route('search.form'), false)
            ->assertSee(route('listings.newest'), false)
            ->assertSee(route('pages.contact'), false);

        foreach ([401, 403, 419, 429, 500, 503] as $code) {
            $this->view('errors.'.$code)
                ->assertSee((string) $code, false)
                ->assertSee(__('errors.heading_'.$code))
                ->assertSee(config('app.name'), false);
        }
    }

    #[Test]
    public function test_a_saved_bulgarian_choice_is_used_on_a_missing_page(): void
    {
        $this->withSession(['locale' => 'bg'])
            ->withHeader('Accept-Language', 'en')
            ->get('/no-such-carmax-page')
            ->assertNotFound()
            ->assertSee('Няма такава страница', false)
            ->assertSee('error-brand', false)
            ->assertDontSee('This page does not exist', false);
    }

    #[Test]
    public function test_a_bulgarian_cookie_is_used_on_a_missing_page(): void
    {
        $consent = json_encode(CookieConsent::payload(true, false, false));

        $this->withCookie(config('cookies.consent_cookie'), $consent)
            ->withCookie('locale', 'bg')
            ->withHeader('Accept-Language', 'en')
            ->get('/no-such-carmax-page')
            ->assertNotFound()
            ->assertSee('Няма такава страница', false);
    }

    #[Test]
    public function test_a_signed_in_bulgarian_account_sees_bulgarian_errors(): void
    {
        $user = User::factory()->create(['locale' => 'bg']);

        $this->withSession([auth()->guard('web')->getName() => $user->id])
            ->withHeader('Accept-Language', 'en')
            ->get('/no-such-carmax-page')
            ->assertNotFound()
            ->assertSee('Няма такава страница', false);
    }
}

<?php

namespace Tests\Feature;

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
}

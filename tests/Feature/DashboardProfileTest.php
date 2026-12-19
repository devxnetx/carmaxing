<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DashboardProfileTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function test_the_phone_profile_is_a_menu_and_listings_open_from_it(): void
    {
        $user = User::factory()->create([
            'name' => 'Profile Person',
            'onboarding_completed_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('profile-phone', false)
            ->assertSee('Profile Person')
            ->assertSee(__('messages.messages_nav'))
            ->assertSee(__('messages.payment_history'))
            ->assertSee(__('messages.my_listings'))
            ->assertSee(route('dashboard', ['section' => 'listings']), false);

        $this->actingAs($user)
            ->get(route('dashboard', ['section' => 'listings']))
            ->assertOk()
            ->assertSee(__('messages.profile_nav'))
            ->assertDontSee('profile-phone', false);
    }
}

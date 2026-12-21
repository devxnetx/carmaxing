<?php

namespace Tests\Feature;

use App\Enums\AccountType;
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

    #[Test]
    public function test_private_menus_keep_search_tools_and_companies_keep_campaigns_and_boosts(): void
    {
        $private = User::factory()->create(['onboarding_completed_at' => now()]);
        $company = User::factory()->create([
            'account_type' => AccountType::Company,
            'onboarding_completed_at' => now(),
        ]);

        $this->actingAs($private)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('saved-searches.index'), false)
            ->assertSee(route('subscriptions.index'), false)
            ->assertSee(route('search-history.index'), false)
            ->assertDontSee(route('campaigns.index'), false)
            ->assertDontSee(__('messages.boost_this_ad'))
            ->assertDontSee(__('messages.top_up'));

        $this->actingAs($company)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(__('messages.top_up'))
            ->assertSee(route('campaigns.index'), false)
            ->assertDontSee(route('saved-searches.index'), false)
            ->assertDontSee(route('subscriptions.index'), false)
            ->assertDontSee(route('search-history.index'), false);
    }
}

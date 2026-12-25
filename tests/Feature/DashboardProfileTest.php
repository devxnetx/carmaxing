<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Enums\ListingStatus;
use App\Models\Company;
use App\Models\Listing;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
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
            ->assertSee(route('dashboard', ['section' => 'listings']), false)
            ->assertDontSee('href="'.route('messages.index').'" class="profile-row"', false)
            ->assertDontSee('href="'.route('favorites.index').'" class="profile-row"', false)
            ->assertDontSee('href="'.route('compare.index').'" class="profile-row"', false);

        $this->actingAs($user)
            ->get(route('dashboard', ['section' => 'listings']))
            ->assertOk()
            ->assertSee(__('messages.profile_nav'))
            ->assertDontSee('profile-phone', false);
    }

    #[Test]
    public function test_private_menus_keep_search_tools_and_companies_keep_campaigns(): void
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
            ->assertSee(__('messages.top_up'));

        $this->actingAs($company)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(__('messages.top_up'))
            ->assertSee(route('campaigns.index'), false)
            ->assertDontSee(route('saved-searches.index'), false)
            ->assertDontSee(route('subscriptions.index'), false)
            ->assertDontSee(route('search-history.index'), false);
    }

    #[Test]
    public function test_desktop_dashboard_lists_cars_with_filters_and_no_page_heading(): void
    {
        $user = User::factory()->create([
            'name' => 'Desk Seller',
            'onboarding_completed_at' => now(),
        ]);
        $brand = VehicleBrand::query()->create(['name' => 'DeskBrand', 'slug' => 'desk-brand']);
        $model = VehicleModel::query()->create([
            'brand_id' => $brand->id,
            'name' => 'DeskModel',
            'slug' => 'desk-model',
        ]);
        $this->car($user, $brand, $model, 'Filter Active Car', ListingStatus::Published, 'fixed');
        $this->car($user, $brand, $model, 'Filter Auction Car', ListingStatus::Published, 'auction');
        $this->car($user, $brand, $model, 'Filter Talk Car', ListingStatus::Published, 'negotiable');
        $this->car($user, $brand, $model, 'Filter Sold Car', ListingStatus::Sold, 'fixed');
        $this->car($user, $brand, $model, 'Filter Archived Car', ListingStatus::Archived, 'fixed');

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Desk Seller')
            ->assertSee('desk-car-menu', false)
            ->assertSee(__('messages.dashboard_filter_active'))
            ->assertSee(__('messages.dashboard_filter_sold'))
            ->assertSee(__('messages.dashboard_filter_auctions'))
            ->assertSee(__('messages.pricing_negotiable'))
            ->assertSee('Filter Active Car')
            ->assertSee('Filter Auction Car')
            ->assertSee('Filter Talk Car')
            ->assertDontSee('Filter Sold Car')
            ->assertDontSee('Filter Archived Car')
            ->assertDontSee(__('messages.dashboard_subtitle'));

        $this->actingAs($user)
            ->get(route('dashboard', ['filter' => 'sold']))
            ->assertOk()
            ->assertSee('Filter Sold Car')
            ->assertSee('Filter Archived Car')
            ->assertDontSee('Filter Active Car')
            ->assertDontSee('Filter Auction Car')
            ->assertDontSee('Filter Talk Car');

        $this->actingAs($user)
            ->get(route('dashboard', ['filter' => 'auction']))
            ->assertOk()
            ->assertSee('Filter Auction Car')
            ->assertDontSee('Filter Active Car')
            ->assertDontSee('Filter Talk Car')
            ->assertDontSee('Filter Sold Car');

        $this->actingAs($user)
            ->get(route('dashboard', ['filter' => 'negotiable']))
            ->assertOk()
            ->assertSee('Filter Talk Car')
            ->assertDontSee('Filter Active Car')
            ->assertDontSee('Filter Auction Car')
            ->assertDontSee('Filter Sold Car');

        $companyUser = User::factory()->create([
            'account_type' => AccountType::Company,
            'onboarding_completed_at' => now(),
        ]);
        Company::query()->create([
            'user_id' => $companyUser->id,
            'name' => 'Desk Dealer Ltd',
            'slug' => 'desk-dealer-ltd',
            'member_since_year' => 2014,
            'description' => 'Desk dealer about copy',
            'city' => 'DeskCity',
        ]);

        $this->actingAs($companyUser)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Desk Dealer Ltd')
            ->assertSee('dealer-logo h-9', false)
            ->assertSee(route('company.show', 'desk-dealer-ltd'), false)
            ->assertSee(route('company.edit'), false)
            ->assertDontSee('data-profile-action="personal"', false)
            ->assertDontSee('data-profile-action="company"', false)
            ->assertDontSee(__('messages.switch_profile'))
            ->assertSee(__('messages.balance'))
            ->assertSee(__('messages.top_up'))
            ->assertSee(trans_choice('messages.dashboard_car_count', 0, ['count' => number_format(0)]))
            ->assertDontSee('aspect-[3/1]', false)
            ->assertDontSee(__('messages.dashboard_subtitle'))
            ->assertDontSee(__('messages.member_since'))
            ->assertDontSee('Desk dealer about copy')
            ->assertDontSee('DeskCity');

        $admin = User::factory()->admin()->create(['wallet_balance_cents' => 2500]);

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee(__('messages.balance'))
            ->assertDontSee(__('messages.top_up'));

        $this->actingAs($admin)
            ->get(route('wallet.show'))
            ->assertRedirect(route('dashboard'));
    }

    private function car(User $user, VehicleBrand $brand, VehicleModel $model, string $adName, ListingStatus $status, string $pricing): Listing
    {
        return Listing::query()->create([
            'user_id' => $user->id,
            'brand_id' => $brand->id,
            'model_id' => $model->id,
            'ad_name' => $adName,
            'title' => $adName,
            'slug' => str($adName)->slug().'-'.str()->lower(str()->random(4)),
            'status' => $status,
            'pricing_type' => $pricing,
            'price' => 12000,
            'currency' => 'EUR',
            'year' => 2021,
            'published_at' => now(),
        ]);
    }
}

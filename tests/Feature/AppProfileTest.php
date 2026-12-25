<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Models\Company;
use App\Models\SavedSearch;
use App\Models\SearchHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AppProfileTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function test_the_app_profile_menu_reads_and_updates_account_data(): void
    {
        $user = User::factory()->create([
            'name' => 'Ada Lovelace',
            'account_type' => AccountType::Company,
            'onboarding_completed_at' => now(),
            'subscribe_news' => false,
        ]);
        Company::query()->create([
            'user_id' => $user->id,
            'name' => 'Ratola Motors',
            'slug' => 'ratola-motors',
        ]);
        SavedSearch::query()->create([
            'user_id' => $user->id,
            'name' => 'BMW в София',
            'filters' => ['brand_id' => 1],
            'alert_enabled' => true,
        ]);
        SearchHistory::query()->create([
            'user_id' => $user->id,
            'label' => 'Audi A4',
            'filters' => ['q' => 'audi', 'fuel_type' => ['diesel']],
            'filters_hash' => hash('sha256', 'audi'),
            'searched_at' => now(),
        ]);

        Sanctum::actingAs($user);

        $this->getJson('/api/app/me')
            ->assertOk()
            ->assertJsonPath('data.name', 'Ada Lovelace')
            ->assertJsonPath('data.company.name', 'Ratola Motors')
            ->assertJsonPath('data.subscriptions.news', false);

        $this->getJson('/api/app/saved-searches')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'BMW в София');

        $this->getJson('/api/app/search-history')
            ->assertOk()
            ->assertJsonPath('data.0.label', 'audi · Дизел');

        $this->getJson('/api/app/my/listings')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        $this->putJson('/api/app/subscriptions', [
            'key' => 'subscribe_news',
            'enabled' => true,
        ])->assertOk()
            ->assertJsonPath('data.subscriptions.news', true);

        $this->putJson('/api/app/settings', [
            'locale' => 'en',
        ])->assertOk()
            ->assertJsonPath('data.locale', 'en');
    }
}

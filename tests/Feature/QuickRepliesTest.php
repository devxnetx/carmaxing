<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Enums\ListingStatus;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use App\Services\AccountData;
use App\Support\ActingProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class QuickRepliesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_company_saves_replies_and_finds_them_in_its_chats(): void
    {
        [$owner, $company, $thread] = $this->dealer();

        $this->actingAs($owner)
            ->putJson(route('messages.quick-replies'), ['replies' => ['  Да,   налична е. ', '', null, 'Цената е крайна.', 'Цената е крайна.']])
            ->assertOk()
            ->assertExactJson(['data' => ['Да, налична е.', 'Цената е крайна.']]);

        $this->get(route('messages.show', $thread))->assertOk()->assertSee('quickReplies(', false);
        $this->assertSame(['Да, налична е.', 'Цената е крайна.'], app(AccountData::class)->for($owner->fresh())['company']['quick_replies']);
        $this->assertArrayNotHasKey('quick_replies', $company->fresh()->toArray());

        $this->putJson(route('messages.quick-replies'), ['replies' => []])->assertOk();
        $this->assertSame([], $company->fresh()->quick_replies);
    }

    public function test_there_is_a_limit_on_how_many_and_how_long(): void
    {
        [$owner, $company] = $this->dealer();

        $this->actingAs($owner)->putJson(route('messages.quick-replies'), ['replies' => ['1', '2', '3', '4', '5', '6']])->assertJsonValidationErrors('replies');
        $this->putJson(route('messages.quick-replies'), ['replies' => [str_repeat('а', 301)]])->assertJsonValidationErrors('replies.0');
        $this->assertNull($company->fresh()->quick_replies);
    }

    public function test_a_private_person_has_none(): void
    {
        [, , $thread, $buyer] = $this->dealer();

        $this->actingAs($buyer)->putJson(route('messages.quick-replies'), ['replies' => ['Здравейте']])->assertForbidden();
        $this->get(route('messages.show', $thread))->assertOk()->assertDontSee('quickReplies(', false);

        Sanctum::actingAs($buyer);
        $this->getJson('/api/app/conversations/'.$thread->id)->assertOk()->assertJsonPath('quick_replies', null);
        $this->putJson('/api/app/conversations/quick-replies', ['replies' => ['Здравейте']])->assertForbidden();
    }

    public function test_staff_share_the_replies_of_the_company_in_the_app(): void
    {
        [$owner, $company, $thread] = $this->dealer();
        $staff = User::factory()->create();
        CompanyMember::query()->create([
            'company_id' => $company->id,
            'email' => $staff->email,
            'user_id' => $staff->id,
            'role' => CompanyMember::ROLE_STAFF,
            'status' => CompanyMember::ACCEPTED,
            'invited_by' => $owner->id,
            'responded_at' => now(),
        ]);

        Sanctum::actingAs($staff);
        $this->withHeader(ActingProfile::HEADER, (string) $company->id)
            ->putJson('/api/app/conversations/quick-replies', ['replies' => ['Елате в събота.']])
            ->assertOk();

        Sanctum::actingAs($owner);
        $this->getJson('/api/app/conversations/'.$thread->id)->assertOk()->assertJsonPath('quick_replies', ['Елате в събота.']);
    }

    /** @return array{0: User, 1: Company, 2: Conversation, 3: User} */
    private function dealer(): array
    {
        $owner = User::factory()->create(['account_type' => AccountType::Company]);
        $buyer = User::factory()->create();
        $company = Company::query()->create(['user_id' => $owner->id, 'name' => 'Company Ltd', 'slug' => 'company-ltd']);
        $brand = VehicleBrand::query()->create(['name' => 'Reply', 'slug' => 'reply-brand']);
        $model = VehicleModel::query()->create(['brand_id' => $brand->id, 'name' => 'Model', 'slug' => 'reply-model']);
        $listing = Listing::query()->create([
            'user_id' => $owner->id,
            'company_id' => $company->id,
            'brand_id' => $brand->id,
            'model_id' => $model->id,
            'title' => 'Car',
            'status' => ListingStatus::Published,
            'price' => 9000,
            'currency' => 'EUR',
            'year' => 2020,
            'published_at' => now(),
            'expires_at' => now()->addMonths(6),
        ]);
        $thread = Conversation::query()->create([
            'listing_id' => $listing->id,
            'buyer_id' => $buyer->id,
            'seller_id' => $owner->id,
            'last_message_at' => now(),
        ]);

        return [$owner, $company, $thread, $buyer];
    }
}

<?php

namespace Tests\Feature;

use App\Mail\ListingInquiryMail;
use App\Mail\SiteNewsMail;
use App\Mail\WelcomeMail;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\Region;
use App\Models\SiteNewsPost;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use App\Services\EmailLoginCode;
use App\Services\ListingChat;
use App\Services\SiteNewsService;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LanguageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_chat_follows_the_language_of_the_reader(): void
    {
        [$listing, $buyer, $seller] = $this->car();

        $this->actingAs($buyer)
            ->post(route('listings.messages.start', $listing), ['prompt' => 'available'])
            ->assertRedirect();

        $chat = Conversation::query()->sole();
        $this->assertSame('Is it still available?', $chat->messages()->value('body'));

        $page = $this->actingAs($buyer)->get(route('messages.show', $chat))->assertOk()->assertSee('Send');
        $main = strstr((string) $page->getContent(), '<div class="chat-shell"');
        $this->assertDoesNotMatchRegularExpression('/\p{Cyrillic}/u', strstr($main, '</section>', true));

        $this->actingAs($buyer)
            ->post(route('messages.store', $chat), ['body' => ''])
            ->assertSessionHasErrors(['body' => 'Write a message or attach a photo.']);

        $this->actingAs($seller)->get(route('messages.show', $chat))->assertOk()->assertSee('Изпрати');
    }

    public function test_the_app_gets_the_chat_in_the_language_it_asks_for(): void
    {
        [$listing, $buyer, $seller] = $this->car();
        $chat = app(ListingChat::class)->start($buyer, $listing, 'Hi');
        Sanctum::actingAs($seller);
        $this->getJson('/api/app/conversations/'.$chat->id)->assertOk();
        Sanctum::actingAs($buyer);

        $this->getJson('/api/app/conversations/'.$chat->id, ['Accept-Language' => 'en'])
            ->assertOk()
            ->assertJsonPath('data.seen', 'Seen now')
            ->assertJsonPath('data.messages.0.ago', 'now');
    }

    public function test_mail_uses_the_language_of_the_person_who_gets_it(): void
    {
        Mail::fake();
        [$listing, $buyer, $seller] = $this->car();
        User::query()->update(['subscribe_news' => true]);

        app(SiteNewsService::class)->send(SiteNewsPost::query()->create(['title' => 'News', 'body' => 'Text']));
        Mail::assertSent(SiteNewsMail::class, fn ($mail) => $mail->hasTo($buyer->email) && $mail->locale === 'en');
        Mail::assertSent(SiteNewsMail::class, fn ($mail) => $mail->hasTo($seller->email) && $mail->locale === 'bg');

        // The buyer reads English, the seller gets Bulgarian.
        $this->actingAs($buyer)->post(route('listings.contact', $listing), ['message' => 'Is the service book there?']);
        Mail::assertSent(ListingInquiryMail::class, fn ($mail) => $mail->hasTo($seller->email) && $mail->locale === 'bg');
    }

    public function test_a_new_account_keeps_the_language_of_the_visitor(): void
    {
        Mail::fake();
        $this->mock(EmailLoginCode::class)->shouldReceive('verify')->andReturnTrue();

        $this->postJson('/api/app/login/email-code', ['email' => 'new@example.com', 'code' => '123456'], ['Accept-Language' => 'en'])
            ->assertSuccessful();

        $this->assertSame('en', User::query()->where('email', 'new@example.com')->value('locale'));
        Mail::assertSent(WelcomeMail::class, fn ($mail) => $mail->locale === 'en');
    }

    public function test_form_errors_are_translated(): void
    {
        $user = User::factory()->create(['onboarding_completed_at' => null, 'locale' => 'bg']);

        $this->actingAs($user)
            ->post(route('onboarding.store'), ['account_type' => 'company'])
            ->assertSessionHasErrors(['company_name' => 'Попълнете полето „име на фирмата“.']);
    }

    /** @return array{Listing, User, User} */
    private function car(): array
    {
        $this->seed(CatalogSeeder::class);
        $seller = User::factory()->create(['onboarding_completed_at' => now(), 'locale' => 'bg']);
        $buyer = User::factory()->create(['name' => 'Ada', 'onboarding_completed_at' => now(), 'locale' => 'en']);
        $seller->update(['name' => 'Seller']);
        $listing = Listing::query()->create([
            'user_id' => $seller->id,
            'brand_id' => (int) VehicleBrand::query()->value('id'),
            'model_id' => (int) VehicleModel::query()->value('id'),
            'region_id' => (int) Region::query()->value('id'),
            'title' => 'Test car',
            'slug' => 'test-car',
            'status' => 'published',
            'price' => 12000,
            'year' => 2018,
            'published_at' => now(),
            'expires_at' => now()->addMonths(6),
        ]);

        return [$listing, $buyer, $seller];
    }
}

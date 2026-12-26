<?php

namespace Tests\Feature;

use App\Enums\ListingStatus;
use App\Mail\FavoriteListingPriceChangeMail;
use App\Mail\LeadInviteMail;
use App\Mail\MarketingEmail;
use App\Mail\SiteNewsMail;
use App\Models\EmailConsent;
use App\Models\EmailStop;
use App\Models\Lead;
use App\Models\Listing;
use App\Models\ListingPriceChange;
use App\Models\SavedSearch;
use App\Models\SiteNewsPost;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Services\AccountData;
use App\Services\AccountDeletion;
use App\Services\Emails\BulkMail;
use App\Services\Emails\StopLink;
use App\Services\FavoriteNotificationService;
use App\Services\SiteNewsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Sleep;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class EmailStopTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_link_in_the_news_and_the_profile_change_the_same_setting(): void
    {
        $user = User::factory()->create(['subscribe_news' => false, 'locale' => 'bg']);

        $this->actingAs($user)->patchJson(route('subscriptions.update'), ['key' => 'subscribe_news', 'enabled' => true])->assertOk();
        $this->assertTrue($user->fresh()->subscribe_news);
        auth()->logout();

        $link = StopLink::forUser($user, 'news');

        // Mail programs open links to check them, so opening must not change anything.
        $this->get($link)->assertOk()->assertSee('Да спрем ли тези имейли?')->assertSee($user->email);
        $this->assertTrue($user->fresh()->subscribe_news);

        $this->post($link, ['enabled' => 0])->assertRedirect($link);
        $this->assertFalse($user->fresh()->subscribe_news);
        $this->assertTrue(EmailStop::has($user->email));
        $this->get($link)->assertOk()->assertSee('Готово, спряхме ги');

        Sanctum::actingAs($user->fresh());
        $this->putJson('/api/app/subscriptions', ['key' => 'subscribe_news', 'enabled' => true])
            ->assertOk()->assertJsonPath('data.subscriptions.news', true);
        $this->assertFalse(EmailStop::has($user->email));

        $this->assertSame(
            [['website', true], ['email', false], ['app', true]],
            EmailConsent::query()->orderBy('id')->get()->map(fn ($row) => [$row->source, $row->granted])->all(),
        );
    }

    public function test_one_click_from_the_mail_program_works_without_a_session(): void
    {
        $user = User::factory()->create(['subscribe_price_digest' => true]);

        $this->post(StopLink::forUser($user, 'price-digest'), ['List-Unsubscribe' => 'One-Click'])->assertOk();

        $this->assertFalse($user->fresh()->subscribe_price_digest);
    }

    public function test_a_changed_link_is_refused(): void
    {
        $user = User::factory()->create(['subscribe_news' => true]);
        $other = User::factory()->create(['subscribe_news' => true]);
        $link = str_replace('/news/'.$user->id.'/', '/news/'.$other->id.'/', StopLink::forUser($user, 'news'));

        $this->get($link)->assertNotFound();
        $this->post($link)->assertNotFound();
        $this->post(str_replace('/news/', '/price-digest/', StopLink::forUser($user, 'news')))->assertNotFound();
        $this->assertTrue($other->fresh()->subscribe_news);
    }

    public function test_a_saved_search_stops_alone_or_with_the_others(): void
    {
        $user = User::factory()->create();
        [$first, $second, $third] = array_map(
            fn ($name) => SavedSearch::query()->create(['user_id' => $user->id, 'name' => $name, 'filters' => ['price_to' => 1], 'alert_enabled' => true]),
            ['A', 'B', 'C'],
        );
        $foreign = SavedSearch::query()->create(['user_id' => User::factory()->create()->id, 'name' => 'D', 'filters' => ['price_to' => 1], 'alert_enabled' => true]);
        $link = StopLink::forSearch($first);

        $this->post($link, ['enabled' => 0]);
        $this->assertSame([false, true, true], [$first->fresh()->alert_enabled, $second->fresh()->alert_enabled, $third->fresh()->alert_enabled]);

        $this->post($link, ['enabled' => 0, 'all' => 1]);
        $this->assertSame([false, false], [$second->fresh()->alert_enabled, $third->fresh()->alert_enabled]);
        $this->assertTrue($foreign->fresh()->alert_enabled);

        $first->delete();
        $this->get($link)->assertStatus(410);
    }

    public function test_a_sample_link_changes_nothing(): void
    {
        $link = StopLink::forUser(new User, 'news');

        $this->get($link)->assertOk();
        $this->post($link)->assertRedirect($link);
        $this->assertSame(0, EmailConsent::query()->count());
    }

    public function test_news_never_reach_a_person_who_did_not_agree(): void
    {
        Mail::fake();
        $admin = User::factory()->admin()->create(['subscribe_news' => false]);
        $yes = User::factory()->create(['subscribe_news' => true]);
        User::factory()->create(['subscribe_news' => false]);

        foreach (['non_subscribers', 'all'] as $old) {
            $this->actingAs($admin)->post(route('admin.site-news.store'), ['title' => 'T', 'body' => 'B', 'recipient_target' => $old])
                ->assertSessionHasErrors('recipient_target');
        }

        $this->actingAs($admin)->post(route('admin.site-news.store'), ['title' => 'T', 'body' => 'B', 'recipient_target' => 'subscribers']);
        Mail::assertSentCount(1);
        Mail::assertSent(SiteNewsMail::class, fn ($mail) => $mail->hasTo($yes->email) && $mail->stopUrl !== null);
    }

    public function test_an_important_message_reaches_everyone_without_a_stop_link(): void
    {
        Mail::fake();
        User::factory()->create(['subscribe_news' => false]);
        User::factory()->create(['subscribe_news' => true]);

        $post = SiteNewsPost::query()->create(['title' => 'T', 'body' => 'B', 'recipient_target' => SiteNewsService::TARGET_IMPORTANT]);

        $this->assertSame(2, app(SiteNewsService::class)->send($post));
        Mail::assertSent(SiteNewsMail::class, fn ($mail) => $mail->stopUrl === null);
    }

    public function test_an_address_that_refused_gets_no_offers_and_no_invitations(): void
    {
        Mail::fake();
        $admin = User::factory()->admin()->create();
        $lead = Lead::query()->create(['mobile_bg_url' => 'https://a.mobile.bg', 'name' => 'A', 'slug' => 'a', 'email' => 'dealer@example.com']);

        $this->post(StopLink::forAddress('Dealer@example.com'))->assertRedirect();

        $this->actingAs($admin)->post(route('admin.leads.send-invite', $lead))->assertSessionHas('error');
        Mail::assertNotSent(LeadInviteMail::class);

        $this->actingAs($admin)->post(route('admin.emailer.store'), [
            'title' => 'T', 'kind' => 'offer', 'to' => ['dealer@example.com', 'new@example.com'], 'body' => '<p>B</p>',
        ])->assertSessionHas('error')->assertSessionHas('success');
        Mail::assertSentCount(1);
        Mail::assertSent(MarketingEmail::class, fn ($mail) => $mail->hasTo('new@example.com'));

        // An answer to a question is not an offer.
        $this->actingAs($admin)->post(route('admin.emailer.store'), [
            'title' => 'T', 'kind' => 'personal', 'to' => ['dealer@example.com'], 'body' => '<p>B</p>',
        ])->assertSessionMissing('error');
        Mail::assertSent(MarketingEmail::class, fn ($mail) => $mail->hasTo('dealer@example.com') && $mail->stopUrl === null);
    }

    public function test_favorite_emails_can_be_switched_off(): void
    {
        Mail::fake();
        $brand = VehicleBrand::query()->create(['name' => 'BMW', 'slug' => 'bmw']);
        $listing = Listing::query()->create([
            'user_id' => User::factory()->create()->id,
            'brand_id' => $brand->id,
            'model_id' => $brand->models()->create(['name' => '320', 'slug' => '320'])->id,
            'title' => 'BMW 320d',
            'status' => ListingStatus::Published,
            'price' => 9000,
            'year' => 2020,
        ]);
        $on = User::factory()->create();
        $off = User::factory()->create(['notify_favorites' => false]);
        $on->favorites()->create(['listing_id' => $listing->id]);
        $off->favorites()->create(['listing_id' => $listing->id]);

        app(FavoriteNotificationService::class)->notifyPriceChange($listing, new ListingPriceChange(['old_price' => 10000, 'new_price' => 9000]));

        Mail::assertSentCount(1);
        Mail::assertSent(FavoriteListingPriceChangeMail::class, fn ($mail) => $mail->hasTo($on->email));
    }

    public function test_a_bad_address_does_not_stop_the_list_and_a_fast_one_is_tried_again(): void
    {
        Sleep::fake();
        $tries = 0;
        $mail = function (string $error, int $failures) use (&$tries) {
            return function () use ($error, $failures, &$tries) {
                if (++$tries <= $failures) {
                    throw new RuntimeException($error);
                }

                return new MarketingEmail('T', '<p>B</p>', '');
            };
        };

        $this->assertTrue(BulkMail::send('a@example.com', $mail('Too many requests', 1)));
        $this->assertSame(2, $tries);

        $tries = 0;
        $this->assertFalse(BulkMail::send('a@example.com', $mail('Invalid address', 5)));
        $this->assertSame(1, $tries);
    }

    public function test_the_choices_are_in_the_data_file_and_go_with_the_account(): void
    {
        $user = User::factory()->create(['subscribe_news' => false]);
        $this->actingAs($user)->patchJson(route('subscriptions.update'), ['key' => 'subscribe_news', 'enabled' => true]);

        $this->assertSame('news', app(AccountData::class)->for($user->fresh())['email_choices'][0]['kind']);

        app(AccountDeletion::class)->delete($user->fresh());
        $this->assertSame(0, EmailConsent::query()->count());
    }
}

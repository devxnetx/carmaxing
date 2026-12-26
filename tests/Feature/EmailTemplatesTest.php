<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Emails\EmailSamples;
use App\Services\Emails\StopLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class EmailTemplatesTest extends TestCase
{
    use RefreshDatabase;

    /** The emails a person can switch off. All the others are needed, so they have no unsubscribe link. */
    private const CAN_BE_STOPPED = [
        'saved_search', 'saved_search_auctions', 'price_digest', 'new_listings', 'favorite_price', 'favorite_gone', 'quiet', 'news', 'lead', 'letter',
    ];

    public function test_every_email_is_designed_and_only_optional_ones_can_be_stopped(): void
    {
        foreach (['bg', 'en'] as $locale) {
            foreach (EmailSamples::keys() as $key) {
                Mail::to('person@example.com')->send(app(EmailSamples::class)->make($key, 'person@example.com', $locale));
                $message = Mail::mailer()->getSymfonyTransport()->messages()->last()->getOriginalMessage();
                $where = $key.' '.$locale;

                $this->assertStringContainsString('email/logo.png', $message->getHtmlBody(), $where);
                $this->assertDoesNotMatchRegularExpression('/(emails|messages|admin|pages|tenders)\.[a-z_]+\.?[a-z_]*(?![a-z_.]*(png|space|com))/', strip_tags($message->getHtmlBody()), $where);
                $this->assertDoesNotMatchRegularExpression('/:(name|vehicle|amount|count|date|app|number|company)\b/', strip_tags($message->getHtmlBody()).$message->getSubject(), $where);
                $this->assertNotEmpty($message->getSubject(), $where);
                $this->assertGreaterThan(80, mb_strlen((string) $message->getTextBody()), $where);
                $this->assertStringNotContainsString('<', (string) $message->getTextBody(), $where);

                $stop = in_array($key, self::CAN_BE_STOPPED, true);
                $this->assertSame($stop, $message->getHeaders()->has('List-Unsubscribe'), $where);
                $this->assertSame($stop, str_contains($message->getHtmlBody(), '/emails/stop/'), $where);

                if ($stop) {
                    $this->assertSame('List-Unsubscribe=One-Click', $message->getHeaders()->get('List-Unsubscribe-Post')->getBodyAsString());
                }
            }
        }
    }

    public function test_every_email_class_has_a_sample(): void
    {
        $used = array_values(array_unique(array_map(
            fn (string $key) => class_basename(app(EmailSamples::class)->make($key, 'person@example.com', 'bg')),
            EmailSamples::keys(),
        )));
        sort($used);
        $all = array_map(fn ($file) => $file->getFilenameWithoutExtension(), File::files(app_path('Mail')));
        sort($all);

        $this->assertSame($all, $used, 'Add a sample of the new email to EmailSamples.');
    }

    public function test_an_admin_sees_the_list_and_sends_a_sample_only_to_the_typed_address(): void
    {
        $admin = User::factory()->admin()->create(['locale' => 'bg']);
        $member = User::factory()->create(['email' => 'member@example.com', 'locale' => 'bg']);

        $this->actingAs($member)->get(route('admin.emails.index'))->assertForbidden();
        $this->actingAs($member)->postJson(route('admin.emails.send', 'news'), ['email' => 'x@example.com', 'locale' => 'bg'])->assertForbidden();

        $this->actingAs($admin)->get(route('admin.emails.index'))->assertOk()->assertSee('Код за вход')->assertSee('Счетоводен пакет');
        $this->actingAs($admin)->get(route('admin.emails.show', ['key' => 'login_code', 'locale' => 'en']))->assertOk()->assertSee('Your sign-in code');
        $this->actingAs($admin)->get(route('admin.emails.show', 'nothing'))->assertNotFound();
        $this->actingAs($admin)->postJson(route('admin.emails.send', 'news'), ['email' => 'no', 'locale' => 'bg'])->assertStatus(422);

        $this->actingAs($admin)->postJson(route('admin.emails.send', 'news'), ['email' => 'member@example.com', 'locale' => 'bg'])->assertOk();

        $sent = Mail::mailer()->getSymfonyTransport()->messages();
        $this->assertCount(1, $sent);
        $message = $sent->first()->getOriginalMessage();
        $this->assertSame('member@example.com', $message->getTo()[0]->getAddress());
        $this->assertStringStartsWith('[Пример '.EmailSamples::number('news').'] ', $message->getSubject());
        // The link in the sample is the real one of the account with this address.
        $this->assertStringContainsString(StopLink::forUser($member, 'news'), $message->getHtmlBody());
    }

    public function test_the_text_part_keeps_links_and_typed_line_breaks(): void
    {
        Mail::to('person@example.com')->send(app(EmailSamples::class)->make('news', 'person@example.com', 'en'));
        $text = Mail::mailer()->getSymfonyTransport()->messages()->last()->getOriginalMessage()->getTextBody();

        $this->assertStringContainsString("side by side.\n\nIt works in the app too.", $text);
        $this->assertStringContainsString('Go to the website: '.route('home'), $text);
        $this->assertStringContainsString('Stop these emails: '.url('/emails/stop/news'), $text);
    }
}

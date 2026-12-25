<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Mail\MarketingEmail;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdminEmailerTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_and_members_cannot_open_the_emailer(): void
    {
        $this->get(route('admin.emailer.create'))->assertRedirect(route('login'));

        $member = User::factory()->create([
            'account_type' => AccountType::Private,
            'onboarding_completed_at' => now(),
        ]);

        $this->actingAs($member)
            ->get(route('admin.emailer.create'))
            ->assertForbidden();
    }

    public function test_marketing_sidebar_links_the_emailer(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('admin.emailer.create'))
            ->assertOk()
            ->assertSee(__('admin.nav_emailer'))
            ->assertSee(__('admin.emailer_receiver'))
            ->assertSee(__('admin.emailer_cc'))
            ->assertSee(__('admin.emailer_bcc'))
            ->assertSee('select2.min.js', false)
            ->assertSee('tokenSeparators', false)
            ->assertSee('richTextEditor', false)
            ->assertSee('emailer\/leads', false)
            ->assertSee(route('admin.leads.index'), false);

        $this->actingAs($admin)
            ->get(route('admin.listings.index'))
            ->assertOk()
            ->assertSeeInOrder([
                __('admin.area_marketing'),
                route('admin.emailer.create'),
                __('admin.nav_emailer'),
                __('admin.area_developer'),
            ]);
    }

    public function test_lead_suggestions_match_name_or_email(): void
    {
        $admin = User::factory()->admin()->create();
        Lead::query()->create([
            'mobile_bg_url' => 'https://auto-house.mobile.bg',
            'name' => 'Auto House',
            'slug' => 'auto-house',
            'email' => 'auto@example.com',
        ]);
        Lead::query()->create([
            'mobile_bg_url' => 'https://quiet-motors.mobile.bg',
            'name' => 'Quiet Motors',
            'slug' => 'quiet-motors',
            'email' => 'quiet@example.com',
        ]);
        Lead::query()->create([
            'mobile_bg_url' => 'https://no-mail.mobile.bg',
            'name' => 'Auto Without Mail',
            'slug' => 'auto-without-mail',
        ]);

        $this->actingAs($admin)
            ->getJson(route('admin.emailer.leads', ['q' => 'auto']))
            ->assertOk()
            ->assertJsonCount(1, 'results')
            ->assertJsonPath('results.0.id', 'auto@example.com')
            ->assertJsonPath('results.0.text', 'Auto House — auto@example.com');

        $this->actingAs($admin)
            ->getJson(route('admin.emailer.leads', ['q' => '']))
            ->assertOk()
            ->assertJsonCount(0, 'results');
    }

    public function test_admin_sends_one_email_with_copies_and_a_clean_body(): void
    {
        Mail::fake();

        $admin = User::factory()->admin()->create([
            'email' => 'admin@example.com',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.emailer.store'), [
                'title' => 'Оферта за Автокъща',
                'to' => ['Dealer@example.com'],
                'cc' => ['copy@example.com', 'dealer@example.com'],
                'bcc' => ['hidden@example.com'],
                'body' => '<p>Здравейте <strong>екип</strong></p><script>alert(1)</script>',
            ])
            ->assertRedirect(route('admin.emailer.create'))
            ->assertSessionHas('success');

        Mail::assertSent(MarketingEmail::class, function (MarketingEmail $mail) {
            $html = $mail->render();
            $reply = $mail->envelope()->replyTo;

            return $mail->hasTo('dealer@example.com')
                && $mail->hasCc('copy@example.com')
                && ! $mail->hasCc('dealer@example.com')
                && $mail->hasBcc('hidden@example.com')
                && $mail->envelope()->subject === 'Оферта за Автокъща'
                && $reply[0]->address === 'admin@example.com'
                && str_contains($html, 'Здравейте')
                && str_contains($html, '<strong>екип</strong>')
                && ! str_contains($html, 'alert(1)');
        });
    }

    public function test_a_missing_receiver_sends_nothing(): void
    {
        Mail::fake();

        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->from(route('admin.emailer.create'))
            ->post(route('admin.emailer.store'), [
                'title' => 'Hello',
                'to' => ['not-an-email'],
                'cc' => [],
                'bcc' => [],
                'body' => '<p>Hello</p>',
            ])
            ->assertRedirect(route('admin.emailer.create'))
            ->assertSessionHasErrors('to.0');

        Mail::assertNothingSent();
    }
}

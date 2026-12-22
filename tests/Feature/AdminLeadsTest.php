<?php

namespace Tests\Feature;

use App\Enums\LeadContactedStatus;
use App\Jobs\SyncLeadListingCounts;
use App\Mail\LeadInviteMail;
use App\Models\Company;
use App\Models\Lead;
use App\Models\LeadExtractionRun;
use App\Models\Role;
use App\Models\User;
use App\Services\Leads\LeadExtractionService;
use App\Services\MobileBg\MobileBgProfileData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AdminLeadsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::query()->firstOrCreate(['slug' => Role::ADMIN], ['name' => 'Administrator']);
        Role::query()->firstOrCreate(['slug' => Role::MEMBER], ['name' => 'Member']);
    }

    public function test_guest_cannot_access_leads(): void
    {
        $this->get(route('admin.leads.index'))->assertRedirect(route('login'));
    }

    public function test_leads_default_sort_is_most_cars_first(): void
    {
        $admin = User::factory()->admin()->create();

        Lead::query()->create([
            'mobile_bg_url' => 'https://small.mobile.bg',
            'name' => 'Small Dealer',
            'slug' => 'small-dealer',
            'listings_count' => 5,
        ]);
        Lead::query()->create([
            'mobile_bg_url' => 'https://big.mobile.bg',
            'name' => 'Big Dealer',
            'slug' => 'big-dealer',
            'listings_count' => 120,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.leads.index'));

        $response->assertOk();
        $this->assertTrue(
            strpos($response->getContent(), 'Big Dealer') < strpos($response->getContent(), 'Small Dealer')
        );
    }

    public function test_admin_can_view_leads_index(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('admin.leads.index'))
            ->assertOk()
            ->assertSee(__('admin.nav_leads'))
            ->assertSee(__('admin.nav_contact_messages'))
            ->assertSee(__('admin.nav_site_news'))
            ->assertSee(route('admin.contact-messages.index'), false)
            ->assertSee(route('admin.site-news.index'), false)
            ->assertSee(route('admin.leads.create'), false)
            ->assertDontSee('id="lead_name"', false)
            ->assertDontSee(__('admin.nav_email_campaigns'))
            ->assertSee('Пловдив');
    }

    public function test_admin_lead_form_is_its_own_page(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('admin.leads.create'))
            ->assertOk()
            ->assertSee(__('admin.add_lead'))
            ->assertSee('text-red-600', false)
            ->assertSee('Пловдив')
            ->assertSee('София');
    }

    public function test_leads_city_filter_matches_the_catalog_city(): void
    {
        $admin = User::factory()->admin()->create();

        Lead::query()->create([
            'name' => 'Plovdiv Yard',
            'slug' => 'plovdiv-yard',
            'city' => 'Пловдив',
            'email' => 'plovdiv@dealer.test',
        ]);
        Lead::query()->create([
            'name' => 'Varna Yard',
            'slug' => 'varna-yard',
            'city' => 'Варна',
            'email' => 'varna@dealer.test',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.leads.index', ['city' => 'Пловдив']))
            ->assertOk()
            ->assertSee('Plovdiv Yard')
            ->assertDontSee('Varna Yard');
    }

    public function test_admin_can_update_lead_email(): void
    {
        $admin = User::factory()->admin()->create();
        $lead = Lead::query()->create([
            'mobile_bg_url' => 'https://demo-dealer.mobile.bg',
            'name' => 'Demo Dealer',
            'slug' => 'demo-dealer',
        ]);

        $this->actingAs($admin)
            ->put(route('admin.leads.update', $lead), [
                'email' => 'dealer@example.com',
            ])
            ->assertRedirect();

        $this->assertSame('dealer@example.com', $lead->fresh()->email);
    }

    public function test_admin_can_send_lead_invite_email(): void
    {
        Mail::fake();

        $admin = User::factory()->admin()->create();
        $lead = Lead::query()->create([
            'mobile_bg_url' => 'https://demo-dealer.mobile.bg',
            'name' => 'Demo Dealer',
            'slug' => 'demo-dealer',
            'email' => 'dealer@example.com',
            'contacted_status' => LeadContactedStatus::PendingInvite,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.leads.send-invite', $lead))
            ->assertRedirect();

        Mail::assertSent(LeadInviteMail::class, function (LeadInviteMail $mail) use ($lead) {
            return $mail->hasTo('dealer@example.com') && $mail->lead->is($lead);
        });

        $lead->refresh();
        $this->assertSame(LeadContactedStatus::EmailSent, $lead->contacted_status);
        $this->assertNotNull($lead->contacted_at);
    }

    public function test_admin_can_trigger_car_count_refresh(): void
    {
        Queue::fake();

        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('admin.leads.refresh-counts'))
            ->assertRedirect();

        Queue::assertPushed(SyncLeadListingCounts::class);
    }

    public function test_send_invite_requires_email(): void
    {
        Mail::fake();

        $admin = User::factory()->admin()->create();
        $lead = Lead::query()->create([
            'mobile_bg_url' => 'https://no-email.mobile.bg',
            'name' => 'No Email Dealer',
            'slug' => 'no-email-dealer',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.leads.send-invite', $lead))
            ->assertRedirect()
            ->assertSessionHas('error');

        Mail::assertNothingSent();
    }

    public function test_admin_can_add_a_lead_by_hand(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('admin.leads.store-manual'), [
                'name' => 'Ръчна автокъща',
                'email' => 'manual@dealer.test',
                'phone' => '0888123456',
                'city' => 'Пловдив',
                'website' => 'dealer.test',
                'description' => 'Met at the yard.',
            ])
            ->assertRedirect(route('admin.leads.index'))
            ->assertSessionHas('success');

        $lead = Lead::query()->where('email', 'manual@dealer.test')->first();

        $this->assertNotNull($lead);
        $this->assertNull($lead->mobile_bg_url);
        $this->assertSame('https://dealer.test', $lead->website);
        $this->assertSame('Пловдив', $lead->city);
        $this->assertSame(LeadContactedStatus::PendingInvite, $lead->contacted_status);

        $this->actingAs($admin)
            ->post(route('admin.leads.store-manual'), [
                'name' => 'Друга',
                'email' => 'manual@dealer.test',
            ])
            ->assertSessionHasErrors('email');

        $this->actingAs($admin)
            ->post(route('admin.leads.store-manual'), [
                'name' => 'Друга',
                'email' => 'other@dealer.test',
                'city' => 'Not A City',
            ])
            ->assertSessionHasErrors('city');
    }

    public function test_lead_matches_existing_company_as_onboarded(): void
    {
        $owner = User::factory()->create(['onboarding_completed_at' => now()]);
        $company = Company::query()->create([
            'user_id' => $owner->id,
            'name' => 'Existing Dealer',
            'slug' => 'existing-dealer',
            'mobile_bg_url' => 'https://existing-dealer.mobile.bg',
        ]);

        $run = LeadExtractionRun::query()->create([
            'source_url' => 'https://www.mobile.bg/dealers/location-grad-sofiya',
            'city_slug' => 'grad-sofiya',
            'city_label' => 'Sofiya',
            'status' => 'running',
        ]);

        $service = app(LeadExtractionService::class);
        $reflection = new \ReflectionClass($service);
        $method = $reflection->getMethod('upsertLead');
        $method->setAccessible(true);

        $profile = new MobileBgProfileData(
            sourceUrl: 'https://existing-dealer.mobile.bg',
            name: 'Existing Dealer',
            phone: '0888123456',
            city: 'София',
        );

        $method->invoke($service, $run, $profile);

        $lead = Lead::query()->where('mobile_bg_url', 'https://existing-dealer.mobile.bg')->first();

        $this->assertNotNull($lead);
        $this->assertSame($company->id, $lead->company_id);
        $this->assertTrue($lead->isOnboarded());
    }
}

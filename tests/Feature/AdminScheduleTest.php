<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\ScheduleEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminScheduleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::query()->firstOrCreate(['slug' => Role::ADMIN], ['name' => 'Administrator']);
        Role::query()->firstOrCreate(['slug' => Role::MEMBER], ['name' => 'Member']);
    }

    public function test_guest_cannot_open_the_schedule(): void
    {
        $this->get(route('admin.schedule.index'))->assertRedirect(route('login'));
    }

    public function test_schedule_is_on_the_dashboard_and_lists_month_week_and_list(): void
    {
        $admin = User::factory()->admin()->create();

        $dashboard = $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('id="schedule-calendar"', false)
            ->assertSee('dayGridMonth', false)
            ->assertSee('dayGridWeek', false)
            ->assertSee('summary', false)
            ->assertSee('is-summary', false)
            ->assertDontSee('listMonth', false)
            ->assertSee('schedule-modal-body', false)
            ->assertSee('schedule-total-paid', false)
            ->assertSee(route('admin.schedule.index'), false);

        $html = $dashboard->getContent();
        $scheduleLink = strpos($html, route('admin.schedule.index'));
        $usersLink = strpos($html, route('admin.users.index'));
        $apiUsage = strpos($html, e(__('admin.api_usage')));
        $calendar = strpos($html, 'id="schedule-calendar"');
        $recent = strpos($html, e(__('admin.recent_listings')));

        $this->assertNotFalse($scheduleLink);
        $this->assertSame(1, substr_count($html, route('admin.schedule.index')));
        $this->assertTrue($scheduleLink < $usersLink);
        $this->assertTrue($apiUsage < $calendar);
        $this->assertTrue($calendar < $recent);

        $this->actingAs($admin)
            ->get(route('admin.schedule.index'))
            ->assertOk()
            ->assertSee(__('admin.schedule_heading'))
            ->assertSee('flex:0 0 16rem', false)
            ->assertSee(__('admin.schedule_event'))
            ->assertSee(__('admin.schedule_expense'))
            ->assertSee(route('admin.schedule.index'), false);
    }

    public function test_visible_range_totals_each_item_once_and_keeps_currencies_apart(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->getJson(route('admin.schedule.events', [
                'start' => '2026-12-01',
                'end' => '2027-02-01',
            ]))
            ->assertOk()
            ->assertJsonPath('totals_label', '€257.00 · $125.00')
            ->assertJsonCount(9, 'events')
            ->assertJsonFragment(['name' => 'Register LTD', 'type' => 'expense', 'amount' => '120.00', 'currency' => 'EUR', 'color' => '#1d4ed8'])
            ->assertJsonFragment(['name' => 'Hosting contabo', 'type' => 'expense', 'repeatsMonthly' => true, 'color' => '#0f766e'])
            ->assertJsonFragment(['name' => 'Apple store registration', 'currency' => 'USD', 'amount' => '100.00'])
            ->assertJsonFragment(['name' => 'Google play store', 'currency' => 'USD', 'amount' => '25.00'])
            ->assertJsonFragment(['name' => 'Grok AI', 'amount' => '36.00'])
            ->assertJsonFragment(['name' => 'Register .bg domain', 'amount' => '30.00'])
            ->assertJsonFragment(['name' => 'Google play testing', 'type' => 'event', 'amount' => '15.00', 'currency' => 'EUR']);

        $this->actingAs($admin)
            ->getJson(route('admin.schedule.events', [
                'start' => '2027-01-04',
                'end' => '2027-01-11',
                'view' => 'week',
            ]))
            ->assertOk()
            ->assertJsonPath('totals_label', '€181.00 · $125.00');
    }

    public function test_month_totals_follow_the_start_month_and_paid_is_only_what_is_complete(): void
    {
        $admin = User::factory()->admin()->create();
        $ltd = ScheduleEntry::query()->where('title', 'Register LTD')->firstOrFail();
        $hosting = ScheduleEntry::query()->where('title', 'Hosting contabo')->firstOrFail();

        $this->actingAs($admin)
            ->getJson(route('admin.schedule.events', [
                'start' => '2026-11-30',
                'end' => '2027-02-08',
                'count_start' => '2026-12-01',
                'count_end' => '2027-01-01',
                'view' => 'month',
            ]))
            ->assertOk()
            ->assertJsonPath('totals_label', '€196.00')
            ->assertJsonPath('paid_label', '€0.00')
            ->assertJsonFragment(['name' => 'Register LTD', 'counts' => true, 'completed' => false])
            ->assertJsonFragment(['name' => 'Apple store registration', 'counts' => false]);

        $this->actingAs($admin)
            ->getJson(route('admin.schedule.events', [
                'start' => '2026-12-28',
                'end' => '2027-02-01',
                'count_start' => '2027-01-01',
                'count_end' => '2027-02-01',
                'view' => 'month',
            ]))
            ->assertOk()
            ->assertJsonPath('totals_label', '€61.00 · $125.00')
            ->assertJsonPath('paid_label', '€0.00')
            ->assertJsonFragment(['name' => 'Register LTD', 'counts' => false, 'startsOn' => '2026-12-25']);

        $this->actingAs($admin)
            ->postJson(route('admin.schedule.complete', $ltd), [
                'occurrence_on' => '2026-12-25',
                'completed' => true,
            ])
            ->assertOk();

        $this->actingAs($admin)
            ->postJson(route('admin.schedule.complete', $hosting), [
                'occurrence_on' => '2026-12-01',
                'completed' => true,
            ])
            ->assertOk();

        $this->actingAs($admin)
            ->getJson(route('admin.schedule.events', [
                'start' => '2026-12-01',
                'end' => '2027-01-01',
                'count_start' => '2026-12-01',
                'count_end' => '2027-01-01',
                'view' => 'month',
            ]))
            ->assertOk()
            ->assertJsonPath('totals_label', '€196.00')
            ->assertJsonPath('paid_label', '€130.00')
            ->assertJsonFragment(['name' => 'Register LTD', 'completed' => true, 'counts' => true])
            ->assertJsonFragment(['name' => 'Hosting contabo', 'startsOn' => '2026-12-01', 'completed' => true]);

        $this->actingAs($admin)
            ->getJson(route('admin.schedule.events', [
                'start' => '2027-01-01',
                'end' => '2027-02-01',
                'count_start' => '2027-01-01',
                'count_end' => '2027-02-01',
                'view' => 'month',
            ]))
            ->assertOk()
            ->assertJsonPath('totals_label', '€61.00 · $125.00')
            ->assertJsonPath('paid_label', '€0.00')
            ->assertJsonFragment(['name' => 'Hosting contabo', 'startsOn' => '2027-01-01', 'completed' => false]);
    }

    public function test_admin_can_create_an_event_with_a_price_and_an_expense(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->postJson(route('admin.schedule.store'), [
                'type' => 'event',
                'title' => 'Launch',
                'description' => 'Ship the build',
                'amount' => '15.50',
                'currency' => 'EUR',
                'starts_on' => '2027-03-16',
                'ends_on' => '2027-03-18',
                'repeats_monthly' => false,
            ])
            ->assertCreated();

        $this->actingAs($admin)
            ->postJson(route('admin.schedule.store'), [
                'type' => 'expense',
                'title' => 'Domain renewal',
                'amount' => null,
                'starts_on' => '2027-03-01',
                'ends_on' => '2027-03-01',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('amount');

        $this->actingAs($admin)
            ->postJson(route('admin.schedule.store'), [
                'type' => 'event',
                'title' => 'Note',
                'amount' => null,
                'starts_on' => '2027-04-01',
                'ends_on' => '2027-04-02',
            ])
            ->assertCreated();

        $this->actingAs($admin)
            ->getJson(route('admin.schedule.events', [
                'start' => '2027-03-16',
                'end' => '2027-03-21',
            ]))
            ->assertOk()
            ->assertJsonFragment(['name' => 'Launch', 'type' => 'event', 'amount' => '15.50'])
            ->assertJsonPath('totals_label', '€15.50');
    }

    public function test_monthly_item_cannot_cross_months_and_edits_apply_to_every_month(): void
    {
        $admin = User::factory()->admin()->create();
        $hosting = ScheduleEntry::query()->where('title', 'Hosting contabo')->firstOrFail();

        $this->actingAs($admin)
            ->postJson(route('admin.schedule.store'), [
                'type' => 'expense',
                'title' => 'Too wide',
                'amount' => '5',
                'currency' => 'EUR',
                'starts_on' => '2027-03-28',
                'ends_on' => '2027-04-02',
                'repeats_monthly' => true,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ends_on');

        $this->actingAs($admin)
            ->putJson(route('admin.schedule.update', $hosting), [
                'type' => 'expense',
                'title' => 'Hosting contabo',
                'description' => 'VPS',
                'amount' => '12',
                'currency' => 'EUR',
                'starts_on' => '2026-12-01',
                'ends_on' => '2026-12-09',
                'repeats_monthly' => true,
            ])
            ->assertOk();

        $this->actingAs($admin)
            ->getJson(route('admin.schedule.events', [
                'start' => '2026-12-01',
                'end' => '2027-02-01',
            ]))
            ->assertOk()
            ->assertJsonPath('totals_label', '€261.00 · $125.00')
            ->assertJsonFragment(['name' => 'Hosting contabo', 'description' => 'VPS', 'amount' => '12.00']);

        $this->actingAs($admin)
            ->deleteJson(route('admin.schedule.destroy', $hosting))
            ->assertOk();

        $this->assertNull($hosting->fresh());
    }
}

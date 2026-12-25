<?php

namespace Tests\Feature;

use App\Mail\BidCarsImportOverdueMail;
use App\Models\AuctionLot;
use App\Models\BidCarsImportRun;
use App\Models\Role;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Services\BidCars\BidCarsLotImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class UsAuctionLotTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_list_hides_ended_and_unseen_cars(): void
    {
        $this->freezeSecond();

        $this->lot('1-open', '2018 BMW 320', ['time_left' => 7200]);
        $this->lot('1-unknown', '2018 BMW 330', []);
        $this->lot('1-ended', '2018 BMW 340', ['time_left' => 600]);
        $this->lot('1-archived', '2018 BMW 325', ['search_status' => 'Archived']);
        $this->lot('1-unseen', '2018 BMW 318', ['time_left' => 864000]);
        AuctionLot::query()->where('external_lot', '1-unseen')->update(['last_seen_at' => now()->subDays(4)]);

        $this->travel(1)->hours();

        $this->get(route('search.imports'))
            ->assertOk()
            ->assertSee('1-open')
            ->assertSee('1-unknown')
            ->assertDontSee('1-ended')
            ->assertDontSee('1-archived')
            ->assertDontSee('1-unseen')
            ->assertSee(__('messages.auction_time_left', ['time' => '1h']));

        $brand = VehicleBrand::query()->where('name', 'BMW')->firstOrFail();
        $this->getJson("/api/brands/{$brand->id}/models")->assertOk();
    }

    public function test_an_ended_car_keeps_its_page_and_says_so(): void
    {
        $this->lot('1-ended', '2018 BMW 340', ['time_left' => 600]);
        $this->lot('1-other', '2019 BMW 320', ['time_left' => 864000]);

        $this->get(route('us-auctions.show', '1-ended'))
            ->assertOk()
            ->assertDontSee(__('messages.auction_ended_label'))
            ->assertDontSee('noindex')
            ->assertSee('https://bid.cars/en/lot/1-ended', false);

        $this->travel(1)->hours();

        $this->get(route('us-auctions.show', '1-ended'))
            ->assertOk()
            ->assertSee(__('messages.auction_ended_label'))
            ->assertSee('noindex')
            ->assertSee('1-other')
            ->assertDontSee('https://bid.cars/en/lot/1-ended', false);
    }

    public function test_an_import_without_a_time_keeps_the_known_end_and_a_new_time_replaces_it(): void
    {
        $lot = $this->lot('1-a', '2018 BMW 320', ['time_left' => 7200]);
        $end = $lot->auction_ends_at->timestamp;

        $this->travel(1)->hours();
        $this->assertSame($end, $this->lot('1-a', '2018 BMW 320', ['time_left' => 0])->fresh()->auction_ends_at->timestamp);
        $this->assertSame(now()->addDay()->timestamp, $this->lot('1-a', '2018 BMW 320', ['time_left' => 86400])->fresh()->auction_ends_at->timestamp);
    }

    public function test_old_ended_cars_are_deleted(): void
    {
        $this->lot('1-old', '2018 BMW 320', ['time_left' => 600]);
        $this->travel(29)->days();
        $this->artisan('us-auctions:prune')->assertSuccessful();
        $this->assertDatabaseCount('auction_lots', 1);

        $this->travel(2)->days();
        $this->lot('1-new', '2018 BMW 320', ['time_left' => 600]);
        $this->artisan('us-auctions:prune')->assertSuccessful();
        $this->assertSame(['1-new'], AuctionLot::query()->pluck('external_lot')->all());
    }

    public function test_admins_get_one_email_when_the_import_stops(): void
    {
        Mail::fake();
        Role::query()->firstOrCreate(['slug' => Role::ADMIN], ['name' => 'Administrator']);
        $admin = User::factory()->admin()->create(['onboarding_completed_at' => now()]);
        User::factory()->create();

        $this->artisan('us-auctions:check-import');
        BidCarsImportRun::query()->create(['status' => 'completed', 'completed_at' => now()]);
        $this->artisan('us-auctions:check-import');
        Mail::assertNothingOutgoing();

        $this->travel(25)->hours();
        $this->artisan('us-auctions:check-import');
        $this->artisan('us-auctions:check-import');
        Mail::assertSentCount(1);
        Mail::assertSent(BidCarsImportOverdueMail::class, fn ($mail) => $mail->hasTo($admin->email));
        $this->actingAs($admin)->get(route('admin.imports.index'))->assertSee(__('admin.us_import_mail_subject'));

        BidCarsImportRun::query()->create(['status' => 'completed', 'completed_at' => now()]);
        $this->actingAs($admin)->get(route('admin.imports.index'))->assertDontSee(__('admin.us_import_mail_subject'));
    }

    /** @param  array<string, mixed>  $extra */
    private function lot(string $lot, string $name, array $extra): AuctionLot
    {
        return app(BidCarsLotImporter::class)->upsert([
            'lot' => $lot,
            'name_long' => $name,
            'search_status' => 'active',
            ...$extra,
        ]);
    }
}

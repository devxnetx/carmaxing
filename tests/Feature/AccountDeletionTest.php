<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Enums\ListingStatus;
use App\Mail\AccountDeletedMail;
use App\Mail\AccountDeletionCodeMail;
use App\Mail\AuctionNoticeMail;
use App\Mail\LoginCodeMail;
use App\Mail\WithdrawalMail;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Conversation;
use App\Models\Invoice;
use App\Models\Listing;
use App\Models\Region;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use App\Models\WalletRefund;
use App\Models\WalletTopup;
use App\Models\WalletTransaction;
use App\Services\AccountDeletion;
use App\Services\Accounting\WalletMovements;
use App\Services\EmailLoginCode;
use App\Services\Wallet\WalletCheckoutGateway;
use App\Services\Wallet\WalletRefundDesk;
use App\Services\Wallet\WalletTopupService;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeWalletGateway;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    private FakeWalletGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('public');
        Storage::fake('originals');
        $this->seed(CatalogSeeder::class);
        config(['services.stripe.secret' => 'sk_live_fake']);
        $this->gateway = new FakeWalletGateway;
        $this->app->instance(WalletCheckoutGateway::class, $this->gateway);
    }

    public function test_a_guest_can_read_the_page_and_is_sent_to_login(): void
    {
        $this->get('/account/delete')->assertOk()
            ->assertSee(config('app.name'))
            ->assertSee(route('login', ['redirect' => '/account/delete']));
        $this->delete('/account/delete')->assertRedirect(route('login'));
        $this->get('/account/data')->assertRedirect(route('login'));
    }

    public function test_an_account_without_payments_is_deleted_with_everything_in_it(): void
    {
        $user = User::factory()->create(['email' => 'ivan@example.com', 'avatar' => 'avatars/ivan.jpg']);
        $other = User::factory()->create();
        Storage::disk('public')->put('avatars/ivan.jpg', 'x');
        Storage::disk('public')->put('cars/one.webp', 'x');
        Storage::disk('public')->put('messages/one.jpg', 'x');
        Storage::disk('originals')->put('one.webp', 'x');

        $own = $this->listing($user, ['pricing_type' => 'auction', 'auction_start_price' => 5000, 'auction_ends_at' => now()->addDays(3)]);
        $own->images()->create(['path' => 'cars/one.webp', 'path_original' => 'one.webp', 'sort_order' => 0]);
        $own->bids()->create(['user_id' => $other->id, 'amount' => 5100]);

        $auction = $this->listing($other, ['price' => 9000, 'pricing_type' => 'auction', 'auction_start_price' => 5000, 'auction_ends_at' => now()->addDays(3)]);
        $auction->bids()->create(['user_id' => User::factory()->create()->id, 'amount' => 6000]);
        $auction->bids()->create(['user_id' => $user->id, 'amount' => 9000]);

        $chat = Conversation::query()->create(['listing_id' => $auction->id, 'buyer_id' => $user->id, 'seller_id' => $other->id]);
        $chat->messages()->create(['user_id' => $user->id, 'body' => 'Здравейте'])
            ->attachments()->create(['path' => 'messages/one.jpg', 'kind' => 'image', 'mime' => 'image/jpeg', 'name' => 'one.jpg']);
        $user->socialAccounts()->create(['provider' => 'google', 'provider_id' => '1']);
        $user->favorites()->create(['listing_id' => $auction->id]);
        $user->createToken('app');

        $this->actingAs($user)->get(route('settings'))->assertOk()->assertSee(route('account.delete'));
        $this->get('/account/delete')->assertOk()->assertSee('ivan@example.com');
        $this->post('/account/delete/code')->assertRedirect('/account/delete');
        $code = $this->sentCode();
        $this->get('/account/delete')->assertOk()->assertSee('name="code"', false);

        $wrong = $code === '000000' ? '000001' : '000000';
        $this->delete('/account/delete', ['code' => $wrong, 'understood' => 1])->assertSessionHasErrors('code');
        $this->delete('/account/delete', ['code' => $code])->assertSessionHasErrors('understood');
        $this->assertModelExists($user);

        $this->delete('/account/delete', ['code' => $code, 'understood' => 1])->assertRedirect(route('home'));
        $this->assertGuest();

        $this->assertModelMissing($user);
        $this->assertModelMissing($own);
        $this->assertModelMissing($chat);
        $this->assertSame(0, DB::table('social_accounts')->count());
        $this->assertSame(0, DB::table('favorite_listings')->count());
        $this->assertSame(0, DB::table('personal_access_tokens')->count());
        Storage::disk('public')->assertMissing(['avatars/ivan.jpg', 'cars/one.webp', 'messages/one.jpg']);
        Storage::disk('originals')->assertMissing('one.webp');

        $this->assertSame(6000, (int) $auction->fresh()->price);
        $this->assertSame(6000, $auction->fresh()->currentPriceAmount());
        Mail::assertSent(AuctionNoticeMail::class, fn ($mail) => $mail->kind === 'cancelled' && $mail->hasTo($other->email));
        Mail::assertSent(AccountDeletedMail::class, fn ($mail) => $mail->hasTo('ivan@example.com') && ! $mail->keepsInvoices);
    }

    public function test_a_finished_deal_keeps_its_price_when_the_winner_leaves(): void
    {
        $winner = User::factory()->create(['password' => 'secret-pass-1']);
        $auction = $this->listing(User::factory()->create(), ['price' => 7000, 'pricing_type' => 'auction', 'auction_start_price' => 5000, 'auction_ends_at' => now()->subDay(), 'status' => ListingStatus::Sold]);
        $bid = $auction->bids()->create(['user_id' => $winner->id, 'amount' => 7000, 'accepted_at' => now()]);
        $auction->update(['accepted_bid_id' => $bid->id]);

        $this->appDelete($winner)->assertOk();

        $this->assertSame(7000, $auction->fresh()->currentPriceAmount());
        $this->get(route('listings.show', $auction))->assertOk();
    }

    public function test_invoices_stay_and_a_recent_topup_goes_back(): void
    {
        $user = User::factory()->create(['email' => 'maria@example.com', 'account_type' => AccountType::Private, 'password' => 'secret-pass-1', 'wallet_balance_cents' => 2500]);
        $old = $this->invoice($user, 1000, now()->subDays(40));
        $recent = $this->invoice($user, 2000, now()->subDay());
        $this->entry($user, 1000);
        $this->entry($user, 2000);
        $this->entry($user, 500, WalletTransaction::DEBIT);

        $token = $user->createToken('app')->plainTextToken;
        $this->withToken($token)->getJson('/api/app/account/deletion')->assertOk()
            ->assertJsonPath('data.method', 'password')
            ->assertJsonPath('data.refund_label', '€20.00')
            ->assertJsonPath('data.lost_label', '€5.00')
            ->assertJsonPath('data.keeps_invoices', true);

        // Normal use of the app before this must not use up the few tries.
        for ($i = 0; $i < 12; $i++) {
            $this->withToken($token)->getJson('/api/app/me')->assertOk();
        }

        $this->withToken($token)->deleteJson('/api/app/account', ['password' => 'wrong'])->assertJsonValidationErrors('password');
        $this->withToken($token)->deleteJson('/api/app/account', ['password' => 'secret-pass-1'])->assertOk();

        $row = $user->fresh();
        $this->assertNotNull($row->account_deleted_at);
        $this->assertNull($row->email);
        $this->assertNull($row->phone);
        $this->assertNull($row->password);
        $this->assertSame(0, $row->tokens()->count());
        $this->assertSame(2000, $row->wallet_balance_cents);
        $this->assertSame(2000, $row->wallet_hold_cents);
        $this->assertSame('Мария Иванова', $old->fresh()->customer_name);
        Mail::assertSent(AccountDeletedMail::class, fn ($mail) => $mail->hasTo('maria@example.com') && $mail->keepsInvoices && $mail->refundCents === 2000);

        Mail::assertSent(WithdrawalMail::class, fn ($mail) => $mail->hasTo('maria@example.com'));

        // The admin still finds the refund, sends it, and nothing is left behind.
        $admin = User::factory()->admin()->create();
        $refund = WalletRefund::query()->sole();
        $this->assertSame($recent->id, $refund->invoice_id);
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin)->get(route('admin.users.show', $row))->assertOk()->assertDontSee(route('admin.users.restore', $row));
        $this->get(route('admin.billing.show', $recent))->assertOk()->assertSee('Мария Иванова');
        app(WalletRefundDesk::class)->complete($refund, $admin);
        $this->assertSame(2000, $this->gateway->refunds[0]['cents']);
        $this->assertSame(0, $row->fresh()->wallet_balance_cents);

        $movement = app(WalletMovements::class)->between(now()->startOfMonth(), now()->addDay())->sole();
        $this->assertSame('Мария Иванова', $movement['customer']);
        $this->assertSame(0, $movement['closing']);

        // The same email can start again with a new, empty account.
        $this->app['auth']->forgetGuards();
        app(EmailLoginCode::class)->send('maria@example.com');
        $this->assertDatabaseMissing('users', ['email' => 'maria@example.com']);
    }

    public function test_an_open_session_on_another_device_ends(): void
    {
        $user = User::factory()->create();
        $this->invoice($user, 1000, now()->subDays(40));
        app(AccountDeletion::class)->delete($user);

        $this->actingAs($user->fresh())->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_a_company_goes_with_its_ads_and_staff_access(): void
    {
        $owner = User::factory()->create(['account_type' => AccountType::Company, 'password' => 'secret-pass-1']);
        $staff = User::factory()->create(['password' => 'secret-pass-1']);
        Storage::disk('public')->put('logos/a.png', 'x');
        $company = Company::query()->create(['user_id' => $owner->id, 'name' => 'Авто ЕООД', 'slug' => 'avto', 'logo' => 'logos/a.png']);
        CompanyMember::query()->create(['company_id' => $company->id, 'user_id' => $staff->id, 'email' => $staff->email, 'status' => CompanyMember::ACCEPTED]);
        $listing = $this->listing($owner, ['company_id' => $company->id]);

        // Staff leaving takes nothing of the company with it.
        $this->appDelete($staff)->assertOk();
        $this->assertModelMissing($staff);
        $this->assertModelExists($company);
        $this->assertModelExists($listing);
        $this->assertSame(0, CompanyMember::query()->count());

        $this->appDelete($owner)->assertOk();
        $this->assertModelMissing($owner);
        $this->assertModelMissing($company);
        $this->assertModelMissing($listing);
        Storage::disk('public')->assertMissing('logos/a.png');
    }

    public function test_an_open_payment_is_finished_or_closed_first(): void
    {
        $paid = User::factory()->create(['account_type' => AccountType::Private]);
        $this->topup($paid, 'cs_paid');
        app(AccountDeletion::class)->delete($paid);
        $this->assertSame(1, Invoice::query()->where('user_id', $paid->id)->count());
        $this->assertSame(1, WalletRefund::query()->where('user_id', $paid->id)->count());

        $this->gateway->sessionStatus = 'unpaid';
        $open = User::factory()->create(['account_type' => AccountType::Private]);
        $topup = $this->topup($open, 'cs_open');
        app(AccountDeletion::class)->delete($open);
        $this->assertSame(['cs_open'], $this->gateway->canceled);
        $this->assertSame(WalletTopup::CANCELED, $topup->fresh()->status);

        // A payment that arrives late still gets its invoice.
        $this->gateway->sessionStatus = 'paid';
        app(WalletTopupService::class)->confirm('cs_open');
        $this->assertSame(1000, $open->fresh()->wallet_balance_cents);

        // An unpaid order is forgotten after a month.
        $this->gateway->sessionStatus = 'unpaid';
        $never = User::factory()->create(['account_type' => AccountType::Private]);
        $topup = $this->topup($never, 'cs_never');
        app(AccountDeletion::class)->delete($never);
        $this->assertSame(0, app(WalletTopupService::class)->forgetUnpaidOfDeletedAccounts());
        $this->travel(32)->days();
        $this->assertSame(1, app(WalletTopupService::class)->forgetUnpaidOfDeletedAccounts());
        $this->assertModelMissing($topup);
    }

    public function test_an_admin_account_is_refused(): void
    {
        $admin = User::factory()->admin()->create(['password' => 'secret-pass-1']);

        $this->appDelete($admin)->assertJsonValidationErrors('account');
        $this->assertModelExists($admin);
    }

    public function test_a_sign_in_code_does_not_delete_an_account(): void
    {
        $user = User::factory()->create();
        app(EmailLoginCode::class)->send($user->email);
        $code = Mail::sent(LoginCodeMail::class)->first()->code;

        $this->withToken($user->createToken('app')->plainTextToken)
            ->deleteJson('/api/app/account', ['code' => $code])
            ->assertJsonValidationErrors('code');
    }

    public function test_a_person_downloads_only_their_own_data(): void
    {
        $user = User::factory()->create(['name' => 'Петър', 'account_type' => AccountType::Private]);
        $other = User::factory()->create();
        $listing = $this->listing($user, ['description' => 'Запазен автомобил']);
        $chat = Conversation::query()->create(['listing_id' => $listing->id, 'buyer_id' => $other->id, 'seller_id' => $user->id]);
        $chat->messages()->create(['user_id' => $user->id, 'body' => 'Моят отговор']);
        $chat->messages()->create(['user_id' => $other->id, 'body' => 'Чужд въпрос']);
        $this->invoice($user, 1000, now());

        $json = $this->actingAs($user)->get('/account/data')->assertOk()->streamedContent();
        $data = json_decode($json, true);
        $this->assertSame('Петър', $data['profile']['name']);
        $this->assertSame('Запазен автомобил', $data['listings'][0]['description']);
        $this->assertCount(1, $data['invoices']);
        $this->assertStringContainsString('Моят отговор', $json);
        $this->assertStringNotContainsString('Чужд въпрос', $json);
        $this->assertStringNotContainsString('remember_token', $json);

        $this->app['auth']->forgetGuards();
        $url = $this->withToken($user->createToken('app')->plainTextToken)->postJson('/api/app/account/data')->assertOk()->json('url');
        $path = parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY);
        $this->get($path)->assertOk();
        $this->get(str_replace('/data/'.$user->id, '/data/'.$other->id, $path))->assertForbidden();
        $this->travel(11)->minutes();
        $this->get($path)->assertForbidden();
    }

    private function appDelete(User $user)
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('app')->plainTextToken)
            ->deleteJson('/api/app/account', ['password' => 'secret-pass-1']);
    }

    private function sentCode(): string
    {
        return Mail::sent(AccountDeletionCodeMail::class)->last()->code;
    }

    private function entry(User $user, int $cents, string $direction = WalletTransaction::CREDIT): void
    {
        WalletTransaction::query()->create([
            'user_id' => $user->id,
            'direction' => $direction,
            'amount_cents' => $cents,
            'balance_after_cents' => 0,
            'reason' => $direction === WalletTransaction::CREDIT ? WalletTransaction::TOPUP : WalletTransaction::BUMP,
            'description' => 'test',
            'created_at' => now(),
        ]);
    }

    private function invoice(User $user, int $cents, $issued): Invoice
    {
        static $number = 0;
        $number++;

        return Invoice::query()->create([
            'user_id' => $user->id,
            'number' => str_pad((string) $number, 10, '0', STR_PAD_LEFT),
            'issue_date' => $issued->toDateString(),
            'tax_event_date' => $issued->toDateString(),
            'issued_at' => $issued,
            'net_cents' => $cents,
            'vat_rate' => 0,
            'vat_cents' => 0,
            'gross_cents' => $cents,
            'customer_type' => 'b2c',
            'customer_name' => 'Мария Иванова',
            'customer_email' => (string) $user->email,
            'stripe_payment_intent_id' => 'pi_'.$number,
            'stripe_charge_id' => 'ch_'.$number,
        ]);
    }

    private function topup(User $user, string $session): WalletTopup
    {
        return WalletTopup::query()->create([
            'user_id' => $user->id,
            'net_cents' => 1000,
            'vat_rate' => 0,
            'vat_cents' => 0,
            'gross_cents' => 1000,
            'status' => WalletTopup::PENDING,
            'payment_method' => WalletTopup::CARD,
            'order_number' => 'W'.$session,
            'stripe_checkout_session_id' => $session,
            'customer_type' => 'b2c',
            'customer_name' => 'Мария Иванова',
            'customer_address' => 'София',
        ]);
    }

    private function listing(User $seller, array $extra = []): Listing
    {
        return Listing::query()->create(array_merge([
            'user_id' => $seller->id,
            'brand_id' => (int) VehicleBrand::query()->value('id'),
            'model_id' => (int) VehicleModel::query()->value('id'),
            'region_id' => (int) Region::query()->value('id'),
            'title' => 'Car',
            'slug' => 'car-'.str()->lower(str()->random(8)),
            'status' => ListingStatus::Published,
            'price' => 12000,
            'year' => 2018,
            'published_at' => now(),
            'expires_at' => now()->addMonths(6),
        ], $extra));
    }
}

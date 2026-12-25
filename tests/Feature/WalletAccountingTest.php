<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Enums\ListingStatus;
use App\Http\Controllers\StripeWebhookController;
use App\Mail\AccountingPackageMail;
use App\Mail\FiscalDocumentMail;
use App\Models\BillingProfile;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\Listing;
use App\Models\ListingPromotion;
use App\Models\PromotionPlan;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use App\Models\WalletDispute;
use App\Models\WalletTopup;
use App\Models\WalletTransaction;
use App\Services\Accounting\AccountingPackage;
use App\Services\Accounting\FiscalDocument;
use App\Services\Promotions\PromotionCheckoutException;
use App\Services\Wallet\WalletCheckoutGateway;
use App\Services\Wallet\WalletDisputeService;
use App\Services\Wallet\WalletLedger;
use App\Services\Wallet\WalletRefundService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class WalletAccountingTest extends TestCase
{
    use RefreshDatabase;

    private FakeWalletGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.stripe.secret' => 'sk_test_fake']);
        $this->gateway = new FakeWalletGateway;
        $this->app->instance(WalletCheckoutGateway::class, $this->gateway);
    }

    public function test_company_settings_live_in_the_database(): void
    {
        $this->saveCompany();

        $this->assertDatabaseHas('company_settings', [
            'company_name' => 'Кармаксинг ЕООД',
            'company_eik' => '123456789',
            'company_vat_number' => 'BG123456789',
            'accountant_email' => 'books@example.com',
            'nra_eshop_number' => 'RF123',
            'virtual_pos_number' => '01-STR-EUR',
            'company_iban' => 'BG80BNBG96611020345678',
            'vat_enabled' => 1,
            'vat_rate' => 20,
        ]);
    }

    public function test_the_quote_shows_vat_before_stripe(): void
    {
        $this->saveCompany();
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/app/wallet/quote?amount_cents=10000');

        $response->assertOk()
            ->assertJsonPath('data.net', 10000)
            ->assertJsonPath('data.vat', 2000)
            ->assertJsonPath('data.gross', 12000);
        $this->assertStringContainsString('20%', (string) $response->json('data.label'));
        $this->assertStringContainsString('120.00', (string) $response->json('data.label'));
    }

    public function test_a_topup_below_thirty_euros_is_rejected(): void
    {
        $user = User::factory()->create();
        $this->asCompany($user);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/app/wallet/quote?amount=29')
            ->assertStatus(422)
            ->assertJsonPath('code', 'wallet_amount');

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/app/wallet/checkout', ['amount_cents' => 2900])
            ->assertStatus(422)
            ->assertJsonPath('code', 'wallet_amount');

        $this->assertSame(0, WalletTopup::query()->count());
    }

    public function test_a_paid_topup_credits_the_net_and_issues_one_invoice(): void
    {
        Mail::fake();
        $this->saveCompany();
        $user = User::factory()->create();
        $topup = $this->startTopup($user, 10000);

        $this->assertSame([
            ['name' => 'Wallet Balance Top-Up', 'amount' => 10000],
            ['name' => 'VAT 20%', 'amount' => 2000],
        ], $this->gateway->lines);
        $this->assertStringContainsString('session_id={CHECKOUT_SESSION_ID}', (string) $this->gateway->successUrl);
        $this->assertStringNotContainsString('%7BCHECKOUT_SESSION_ID%7D', (string) $this->gateway->successUrl);

        $this->confirm($topup);
        $this->confirm($topup);

        $this->assertSame(10000, $user->fresh()->wallet_balance_cents);
        $invoice = Invoice::query()->first();
        $this->assertSame('0000000001', $invoice->number);
        $this->assertSame(10000, $invoice->net_cents);
        $this->assertSame(2000, $invoice->vat_cents);
        $this->assertSame(12000, $invoice->gross_cents);
        $this->assertFalse($invoice->is_sample);

        $html = app(FiscalDocument::class)->invoiceHtml($invoice);
        $this->assertStringContainsString('0000000001', $html);
        $this->assertStringContainsString(FiscalDocument::LINE, $html);
        $this->assertStringContainsString('120.00', $html);
        $this->assertMatchesRegularExpression(
            '/^RF123\*0000000001\*\d{4}-\d{2}-\d{2}\*\d{2}:\d{2}:\d{2}\*120\.00$/',
            $invoice->qrPayload(CompanySetting::current()),
        );
        Mail::assertSent(FiscalDocumentMail::class, 1);

        $second = $this->startTopup($user, 5000);
        $this->confirm($second);
        $this->assertSame('0000000002', Invoice::query()->orderByDesc('id')->value('number'));
        $this->assertSame(15000, $user->fresh()->wallet_balance_cents);
        Mail::assertSent(FiscalDocumentMail::class, 2);
    }

    public function test_vat_off_charges_the_net_and_prints_the_exemption(): void
    {
        Mail::fake();
        $this->saveCompany(false);
        $user = User::factory()->create();
        $topup = $this->startTopup($user, 3000);

        $this->assertCount(1, $this->gateway->lines);
        $this->assertSame(3000, $this->gateway->lines[0]['amount']);

        $this->confirm($topup);

        $invoice = Invoice::query()->first();
        $this->assertSame(0, $invoice->vat_cents);
        $this->assertSame(3000, $invoice->gross_cents);
        $this->assertSame(3000, $user->fresh()->wallet_balance_cents);
        $this->assertStringContainsString(FiscalDocument::NO_VAT, app(FiscalDocument::class)->invoiceHtml($invoice));
    }

    public function test_checkout_keeps_an_app_return_and_drops_a_web_return(): void
    {
        $user = User::factory()->create();
        $return = 'exp://127.0.0.1:8081/--/sponsor-return';
        $this->startTopup($user, 3000, $return);

        $this->assertStringContainsString('app_return='.rawurlencode($return), (string) $this->gateway->successUrl);
        $this->assertStringContainsString('{CHECKOUT_SESSION_ID}', (string) $this->gateway->successUrl);
        $this->assertStringNotContainsString('%7BCHECKOUT_SESSION_ID%7D', (string) $this->gateway->successUrl);

        $this->actingAs($user, 'sanctum')->postJson('/api/app/wallet/checkout', [
            'amount_cents' => 3000,
            'return_url' => 'https://evil.example/steal',
        ])->assertOk();

        $this->assertStringNotContainsString('evil.example', (string) $this->gateway->successUrl);
        $this->assertStringNotContainsString('app_return=', (string) $this->gateway->successUrl);
    }

    public function test_a_company_invoice_uses_the_saved_company_profile(): void
    {
        $user = User::factory()->create(['account_type' => AccountType::Company]);
        Company::query()->create([
            'user_id' => $user->id,
            'name' => 'Фирма ЕООД',
            'slug' => 'firma-eood',
            'address' => 'София',
            'eik' => '123456789',
            'vat_number' => 'BG123456789',
            'mol' => 'МОЛ',
        ]);

        $this->actingAs($user)->post(route('wallet.checkout'), [
            'amount' => '50',
            'eik' => '999999999',
            'customer_name' => 'Друга фирма',
        ])->assertRedirect('https://checkout.stripe.test/wallet');

        $profile = BillingProfile::query()->where('user_id', $user->id)->first();
        $this->assertSame('b2b', $profile->customer_type);
        $this->assertSame('Фирма ЕООД', $profile->customer_name);
        $this->assertSame('123456789', $profile->eik);
        $this->assertSame('BG123456789', $profile->vat_number);
        $this->assertSame('София', $profile->address);
        $this->assertSame('123456789', WalletTopup::query()->where('user_id', $user->id)->value('customer_eik'));

        $incomplete = User::factory()->create(['account_type' => AccountType::Company]);
        Company::query()->create([
            'user_id' => $incomplete->id,
            'name' => 'Без ЕИК',
            'slug' => 'bez-eik',
        ]);

        $this->actingAs($incomplete)->post(route('wallet.checkout'), [
            'amount' => '50',
            'eik' => '123456789',
            'address' => 'София',
        ])->assertRedirect(route('company.edit'))
            ->assertSessionHas('error', __('messages.wallet_billing'));

        $this->assertSame(1, WalletTopup::query()->count());

        $private = User::factory()->create(['account_type' => AccountType::Private]);

        $this->actingAs($private)->get(route('wallet.show', ['amount' => 50]))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('error', __('messages.wallet_company_only'));

        $this->actingAs($private)->post(route('wallet.checkout'), [
            'amount' => '50',
        ])->assertRedirect(route('dashboard'))
            ->assertSessionHas('error', __('messages.wallet_company_only'));

        $this->actingAs($private, 'sanctum')
            ->postJson('/api/app/wallet/checkout', ['amount_cents' => 5000])
            ->assertForbidden()
            ->assertJsonPath('code', 'wallet_company_only');

        $this->assertNull(BillingProfile::query()->where('user_id', $private->id)->first());
    }

    public function test_a_boost_uses_the_balance_and_shows_up_as_spending(): void
    {
        [$owner, $listing] = $this->ownerListing();
        $owner->forceFill(['account_type' => AccountType::Company])->save();
        $plan = PromotionPlan::query()->create([
            'name' => 'Platinum',
            'price_cents' => 1900,
            'currency' => 'EUR',
            'duration_days' => 14,
            'border_color' => '#E5E4E2',
            'priority' => 20,
            'is_active' => true,
        ]);

        $this->actingAs($owner)
            ->post(route('listings.promote', $listing), ['plan_id' => $plan->id])
            ->assertRedirect(route('wallet.show'))
            ->assertSessionHas('error', __('messages.wallet_insufficient'));

        $this->assertSame(0, ListingPromotion::query()->count());

        $owner->forceFill(['wallet_balance_cents' => 5000])->save();

        $this->actingAs($owner)
            ->post(route('listings.promote', $listing), ['plan_id' => $plan->id])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('toast', __('messages.boost_started'));

        $promotion = ListingPromotion::query()->first();
        $this->assertSame(ListingPromotion::ACTIVE, $promotion->status);
        $this->assertNull($promotion->invoice_number);
        $this->assertSame(3100, $owner->fresh()->wallet_balance_cents);
        $this->assertSame(0, Invoice::query()->count());

        $this->actingAs($owner)
            ->get(route('payments.index'))
            ->assertOk()
            ->assertDontSee('Platinum');

        $this->actingAs($owner)
            ->get(route('spending.index'))
            ->assertOk()
            ->assertSee('Platinum')
            ->assertSee('BMW 3 Series');

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/app/my/payments')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/app/my/spending')
            ->assertOk()
            ->assertJsonPath('data.0.reason', WalletTransaction::BOOST)
            ->assertJsonPath('data.0.listing_title', 'BMW 3 Series');
    }

    public function test_a_refund_debits_the_wallet_and_issues_the_next_number(): void
    {
        Mail::fake();
        $this->saveCompany();
        $user = User::factory()->create();
        $topup = $this->startTopup($user, 10000);
        $this->confirm($topup);

        DB::transaction(function () use ($user) {
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->first();
            app(WalletLedger::class)->debit($locked, 10000, WalletTransaction::BOOST, 'Spent');
        });

        $invoice = Invoice::query()->first();
        $refunds = app(WalletRefundService::class);
        $refunds->apply($invoice->stripe_charge_id, (int) $invoice->gross_cents, 're_test_1');
        $refunds->apply($invoice->stripe_charge_id, (int) $invoice->gross_cents, 're_test_1');

        $this->assertSame(-10000, $user->fresh()->wallet_balance_cents);
        $this->assertSame(1, CreditNote::query()->count());
        $note = CreditNote::query()->first();
        $this->assertSame('0000000002', $note->number);
        $this->assertStringContainsString(
            'към фактура '.$invoice->number.' от '.$invoice->issue_date->format('d.m.Y'),
            app(FiscalDocument::class)->creditNoteHtml($note),
        );
        Mail::assertSent(FiscalDocumentMail::class, 2);
    }

    public function test_webhooks_credit_a_topup_once_and_still_activate_an_old_boost(): void
    {
        $this->saveCompany(false);
        $user = User::factory()->create();
        $topup = $this->startTopup($user, 3000);
        [$owner, $listing] = $this->ownerListing();
        ListingPromotion::query()->create([
            'listing_id' => $listing->id,
            'user_id' => $owner->id,
            'plan_name' => 'Gold',
            'price_cents' => 950,
            'currency' => 'EUR',
            'duration_days' => 7,
            'border_color' => '#D4AF37',
            'priority' => 10,
            'status' => ListingPromotion::PENDING,
            'stripe_checkout_session_id' => 'cs_old',
        ]);

        app(StripeWebhookController::class)->handle($this->event('checkout.session.completed', [
            'id' => $topup->stripe_checkout_session_id,
            'payment_status' => 'paid',
            'metadata' => ['purpose' => 'wallet_topup'],
        ]));
        app(StripeWebhookController::class)->handle($this->event('payment_intent.succeeded', [
            'id' => 'pi_'.$topup->stripe_checkout_session_id,
            'metadata' => [
                'purpose' => 'wallet_topup',
                'wallet_topup_id' => (string) $topup->id,
            ],
        ]));

        $this->assertSame(3000, $user->fresh()->wallet_balance_cents);
        $this->assertSame(1, Invoice::query()->count());

        app(StripeWebhookController::class)->handle($this->event('checkout.session.completed', [
            'id' => 'cs_old',
            'payment_status' => 'paid',
            'payment_intent' => 'pi_old',
        ]));

        $this->assertSame(ListingPromotion::ACTIVE, ListingPromotion::query()->where('stripe_checkout_session_id', 'cs_old')->value('status'));
        $this->assertSame(1, Invoice::query()->count());

        $this->gateway->chargeIds = ['ch_'.$topup->stripe_checkout_session_id];
        app(StripeWebhookController::class)->handle($this->event('payout.paid', [
            'id' => 'po_test_1',
        ]));

        $this->assertSame('po_test_1', Invoice::query()->first()->stripe_payout_id);
    }

    public function test_the_monthly_package_skips_samples_unless_it_is_sent_by_hand(): void
    {
        Mail::fake();
        $this->saveCompany(false);
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();
        $this->confirm($this->startTopup($user, 3000));

        $sample = app(AccountingPackage::class)->generateSample(2020, 1, $admin);
        $this->assertNotNull($sample);
        $this->assertTrue($sample->is_sample);
        $this->assertSame('SAMPLE CUSTOMER', $sample->customer_name);
        $this->assertSame('TEST-001', $sample->number);
        $this->assertSame(1, (int) DB::table('fiscal_counters')->where('name', 'documents')->value('last_number'));
        $this->assertNull(app(AccountingPackage::class)->generateSample(2020, 1, $admin));

        $this->actingAs($admin)
            ->post(route('admin.accounting.exports.samples'), ['year' => 2020, 'month' => 1])
            ->assertRedirect(route('admin.accounting.exports', ['year' => 2020, 'month' => 1]))
            ->assertSessionHas('error', __('admin.accounting_sample_exists'));

        $this->artisan('accounting:send-monthly', ['--year' => 2020, '--month' => 1])->assertSuccessful();

        $automatic = collect(Mail::sent(AccountingPackageMail::class))->first();
        $this->assertNotNull($automatic);
        $automaticCsv = collect($automatic->files)->firstWhere('name', 'sales_ledger_2020_01.csv')['contents'];
        $this->assertStringNotContainsString('SAMPLE CUSTOMER', $automaticCsv);

        app(AccountingPackage::class)->send(2020, 1, true);
        $manual = collect(Mail::sent(AccountingPackageMail::class))->last();
        $manualCsv = collect($manual->files)->firstWhere('name', 'sales_ledger_2020_01.csv')['contents'];
        $this->assertStringContainsString('SAMPLE CUSTOMER', $manualCsv);

        $now = now('Europe/Sofia');
        $built = app(AccountingPackage::class)->build((int) $now->year, (int) $now->month, false);
        $current = collect($built['files'])->firstWhere('name', 'sales_ledger_'.$now->format('Y_m').'.csv')['contents'];
        $this->assertStringContainsString('0000000001', $current);
        $this->assertStringNotContainsString('SAMPLE CUSTOMER', $current);
        $this->assertStringContainsString('It is not an NRA-certified file.', $built['body']);
        $this->assertSame(3000, $user->fresh()->wallet_balance_cents);
    }

    public function test_monthly_mail_stays_quiet_when_the_setting_is_off(): void
    {
        Mail::fake();
        CompanySetting::current()->update(['auto_send_monthly_report' => false]);

        $this->artisan('accounting:send-monthly', ['--year' => 2020, '--month' => 1])->assertSuccessful();

        Mail::assertNothingSent();
    }

    public function test_spending_history_follows_payment_history_and_the_app_shows_the_balance(): void
    {
        $user = User::factory()->create([
            'account_type' => AccountType::Company,
            'wallet_balance_cents' => 4500,
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSeeInOrder([__('messages.payment_history'), __('messages.spending_history')])
            ->assertSee(__('messages.top_up'))
            ->assertSee('€45.00');

        $this->actingAs($user)
            ->get(route('payments.index'))
            ->assertOk()
            ->assertSeeInOrder([__('messages.payment_history'), __('messages.spending_history')]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/app/me')
            ->assertOk()
            ->assertJsonPath('data.wallet_balance_cents', 4500)
            ->assertJsonPath('data.wallet_balance_label', '€45.00');
    }

    public function test_refunds_disputes_and_late_payments_keep_the_wallet_honest(): void
    {
        Mail::fake();
        $this->saveCompany();
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();
        $topup = $this->startTopup($user, 10000);
        $this->confirm($topup);
        $invoice = Invoice::query()->firstOrFail();
        $gross = (int) $invoice->gross_cents;

        app(WalletRefundService::class)->apply('ch_missing', 500, 're_missing', 'pi_missing');
        $this->assertSame(0, CreditNote::query()->count());
        $this->assertDatabaseHas('stripe_alerts', ['kind' => 'unmatched_refund', 'stripe_id' => 're_missing']);

        app(WalletDisputeService::class)->open('dp_test', $gross, $invoice->stripe_charge_id, $invoice->stripe_payment_intent_id);
        $this->assertSame($gross, (int) $user->fresh()->wallet_hold_cents);

        $blocked = false;

        try {
            DB::transaction(function () use ($user) {
                $locked = User::query()->whereKey($user->id)->lockForUpdate()->first();
                app(WalletLedger::class)->debit($locked, 100, WalletTransaction::BOOST, 'Blocked');
            });
        } catch (PromotionCheckoutException) {
            $blocked = true;
        }

        $this->assertTrue($blocked);
        $this->assertSame(10000, $user->fresh()->wallet_balance_cents);

        app(WalletDisputeService::class)->close('dp_test', 'won');
        $this->assertSame(0, (int) $user->fresh()->wallet_hold_cents);
        $this->assertSame(WalletDispute::WON, WalletDispute::query()->where('stripe_dispute_id', 'dp_test')->value('status'));

        $intent = $invoice->stripe_payment_intent_id;
        $invoice->forceFill(['stripe_charge_id' => null])->save();
        app(WalletRefundService::class)->apply('', $gross, 're_by_intent', $intent);
        $this->assertSame(1, CreditNote::query()->count());
        $this->assertSame(0, $user->fresh()->wallet_balance_cents);

        $invoice->forceFill(['mail_failed_at' => now()])->save();
        $this->actingAs($admin)
            ->post(route('admin.accounting.invoices.resend', $invoice))
            ->assertRedirect();
        $this->assertNull($invoice->fresh()->mail_failed_at);
        Mail::assertSent(FiscalDocumentMail::class);

        $late = $this->startTopup($user, 3000);
        app(StripeWebhookController::class)->handle($this->event('checkout.session.async_payment_succeeded', [
            'id' => $late->stripe_checkout_session_id,
            'payment_status' => 'paid',
            'metadata' => ['purpose' => 'wallet_topup'],
        ]));
        $this->assertSame(WalletTopup::PAID, $late->fresh()->status);

        $failed = $this->startTopup($user, 3000);
        app(StripeWebhookController::class)->handle($this->event('checkout.session.async_payment_failed', [
            'id' => $failed->stripe_checkout_session_id,
            'metadata' => ['purpose' => 'wallet_topup'],
        ]));
        $this->assertSame(WalletTopup::CANCELED, $failed->fresh()->status);

        $second = Invoice::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
        app(WalletDisputeService::class)->open('dp_lost', (int) $second->gross_cents, $second->stripe_charge_id, $second->stripe_payment_intent_id);
        app(WalletDisputeService::class)->close('dp_lost', 'lost');
        $this->assertSame(WalletDispute::LOST, WalletDispute::query()->where('stripe_dispute_id', 'dp_lost')->value('status'));
        $this->assertSame(0, (int) $user->fresh()->wallet_hold_cents);
        $this->assertSame(2, CreditNote::query()->count());

        $this->actingAs($admin)
            ->get(route('admin.accounting.exports'))
            ->assertOk()
            ->assertSee('re_missing', false)
            ->assertSee(__('admin.stripe_alerts'));
    }

    public function test_an_invoice_at_the_end_of_the_day_stays_on_that_day(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-31 21:30:00', 'UTC'));
        $this->saveCompany();
        $user = User::factory()->create();
        $this->confirm($this->startTopup($user, 3000));

        $invoice = Invoice::query()->firstOrFail();
        $settings = CompanySetting::current();

        $this->assertSame('2026-12-31', $invoice->issue_date->toDateString());
        $this->assertSame('2026-12-31', $invoice->issued_at->timezone('Europe/Sofia')->format('Y-m-d'));
        $this->assertSame('23:30:00', $invoice->issued_at->timezone('Europe/Sofia')->format('H:i:s'));
        $this->assertStringContainsString('2026-12-31*23:30:00', $invoice->qrPayload($settings));

        $december = app(AccountingPackage::class)->build(2026, 12, false);
        $decemberCsv = collect($december['files'])->firstWhere('name', 'sales_ledger_2026_12.csv')['contents'];
        $this->assertStringContainsString($invoice->number, $decemberCsv);

        $january = app(AccountingPackage::class)->build(2027, 1, false);
        $januaryCsv = (string) (collect($january['files'])->firstWhere('name', 'sales_ledger_2027_01.csv')['contents'] ?? '');
        $this->assertStringNotContainsString($invoice->number, $januaryCsv);

        DB::table('invoices')->where('id', $invoice->id)->update(['issued_at' => '2026-12-31 23:30:00']);
        $migration = require base_path('database/migrations/2026_12_25_160000_fix_invoice_times_and_keep_invoices.php');
        $migration->convertIssuedAt('invoices');
        $this->assertSame('2026-12-31 21:30:00', DB::table('invoices')->where('id', $invoice->id)->value('issued_at'));

        try {
            $user->delete();
            $this->fail('A user with an invoice was deleted.');
        } catch (QueryException) {
            $this->assertNotNull(User::query()->find($user->id));
            $this->assertSame(1, Invoice::query()->whereKey($invoice->id)->count());
        }
    }

    private function saveCompany(bool $vat = true): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->put(route('admin.accounting.update'), [
            'company_name' => 'Кармаксинг ЕООД',
            'company_eik' => '123456789',
            'company_vat_number' => 'BG123456789',
            'company_mol' => 'Иван Иванов',
            'company_address' => 'София',
            'company_bank_name' => 'Банка',
            'company_iban' => 'BG80 BNBG 9661 1020 3456 78',
            'vat_enabled' => $vat ? '1' : '0',
            'vat_rate' => 20,
            'nra_eshop_number' => 'RF123',
            'virtual_pos_number' => '01-STR-EUR',
            'accountant_email' => 'books@example.com',
            'auto_send_monthly_report' => '1',
        ])->assertRedirect(route('admin.accounting.edit'));
    }

    private function asCompany(User $user): void
    {
        if ($user->account_type !== AccountType::Company) {
            $user->forceFill(['account_type' => AccountType::Company])->save();
        }

        if ($user->company) {
            return;
        }

        Company::query()->create([
            'user_id' => $user->id,
            'name' => 'Фирма ЕООД',
            'slug' => 'firma-'.$user->id,
            'address' => 'София',
            'eik' => '123456789',
        ]);
        $user->unsetRelation('company');
    }

    private function startTopup(User $user, int $cents, ?string $returnUrl = null): WalletTopup
    {
        $this->asCompany($user);
        $payload = ['amount_cents' => $cents];

        if ($returnUrl !== null) {
            $payload['return_url'] = $returnUrl;
        }

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/app/wallet/checkout', $payload)
            ->assertOk()
            ->assertJsonPath('url', 'https://checkout.stripe.test/wallet');

        return WalletTopup::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
    }

    private function confirm(WalletTopup $topup): void
    {
        $this->get(route('wallet.success', ['session_id' => $topup->stripe_checkout_session_id]))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('toast', __('messages.wallet_topped_up'));
    }

    /** @param  array<string, mixed>  $object */
    private function event(string $type, array $object): object
    {
        return json_decode(json_encode([
            'type' => $type,
            'data' => ['object' => $object],
        ]));
    }

    /** @return array{0: User, 1: Listing} */
    private function ownerListing(): array
    {
        $owner = User::factory()->create();
        $brand = VehicleBrand::query()->create(['name' => 'BMW', 'slug' => 'bmw-wallet']);
        $model = VehicleModel::query()->create([
            'brand_id' => $brand->id,
            'name' => '3 Series',
            'slug' => '3-series-wallet',
        ]);
        $listing = Listing::query()->create([
            'user_id' => $owner->id,
            'brand_id' => $brand->id,
            'model_id' => $model->id,
            'title' => 'Boost listing',
            'slug' => 'boost-wallet-listing',
            'status' => ListingStatus::Published,
            'price' => 10000,
            'currency' => 'EUR',
            'year' => 2020,
            'published_at' => now()->subDay(),
        ]);

        return [$owner, $listing];
    }
}

class FakeWalletGateway implements WalletCheckoutGateway
{
    /** @var list<array{name: string, amount: int}> */
    public array $lines = [];

    public ?string $successUrl = null;

    public ?string $cancelUrl = null;

    /** @var list<string> */
    public array $chargeIds = [];

    public function createSession(WalletTopup $topup, array $lines, string $successUrl, string $cancelUrl): array
    {
        $this->lines = $lines;
        $this->successUrl = $successUrl;
        $this->cancelUrl = $cancelUrl;

        return [
            'id' => 'cs_wallet_'.$topup->id,
            'url' => 'https://checkout.stripe.test/wallet',
        ];
    }

    public function retrieve(string $sessionId): array
    {
        return [
            'id' => $sessionId,
            'payment_status' => 'paid',
            'payment_intent' => 'pi_'.$sessionId,
            'charge_id' => 'ch_'.$sessionId,
            'balance_transaction_id' => 'txn_'.$sessionId,
            'fee_cents' => 100,
            'net_cents' => 11900,
        ];
    }

    public function payout(string $payoutId): array
    {
        return [
            'id' => $payoutId,
            'net_cents' => 11900,
            'fee_cents' => 100,
            'paid_at' => now()->toIso8601String(),
            'charge_ids' => $this->chargeIds,
        ];
    }
}

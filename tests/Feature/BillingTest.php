<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Http\Controllers\StripeWebhookController;
use App\Mail\FiscalDocumentMail;
use App\Mail\ProformaMail;
use App\Mail\WithdrawalMail;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\StripeAlert;
use App\Models\StripePayout;
use App\Models\User;
use App\Models\WalletRefund;
use App\Models\WalletTopup;
use App\Models\WalletTransaction;
use App\Services\Accounting\AccountingPackage;
use App\Services\Accounting\FiscalDocument;
use App\Services\Accounting\VatTurnover;
use App\Services\Accounting\WalletMovements;
use App\Services\Wallet\StripeWalletCheckoutGateway;
use App\Services\Wallet\WalletCheckoutGateway;
use App\Services\Wallet\WalletLedger;
use App\Services\Wallet\WalletRefundDesk;
use App\Services\Wallet\WalletRefundService;
use App\Services\Wallet\WalletTopupService;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Tests\Support\FakeWalletGateway;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    private FakeWalletGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.stripe.secret' => 'sk_live_fake']);
        $this->gateway = new FakeWalletGateway;
        $this->app->instance(WalletCheckoutGateway::class, $this->gateway);
        CompanySetting::current()->update([
            'company_name' => 'Кармаксинг ЕООД',
            'company_eik' => '123456789',
            'company_mol' => 'Иван Иванов',
            'company_address' => 'София, ул. Първа 1',
            'nra_eshop_number' => 'RF0001234',
            'virtual_pos_number' => 'POS77',
            'accountant_email' => 'books@example.com',
        ]);
        Mail::fake();
    }

    public function test_a_private_person_tops_up_by_card_and_gets_a_full_invoice(): void
    {
        $user = $this->person();

        $this->actingAs($user)->get(route('wallet.show'))
            ->assertOk()
            ->assertSee(__('messages.wallet_billing_address'))
            ->assertSee('€10');

        $this->post(route('wallet.checkout'), ['amount' => '10', 'method' => 'card', 'name' => 'Мария Петрова', 'address' => 'Пловдив, ул. Втора 2'])
            ->assertSessionHas('error', __('messages.wallet_start_consent'));
        $this->post(route('wallet.checkout'), ['amount' => '10', 'method' => 'card', 'name' => 'Мария', 'address' => '', 'start_now' => 1])
            ->assertSessionHas('error', __('messages.wallet_billing_private'));
        $this->post(route('wallet.checkout'), ['amount' => '9.99', 'method' => 'card', 'name' => 'Мария Петрова', 'address' => 'Пловдив, ул. Втора 2', 'start_now' => 1])
            ->assertSessionHas('error', __('messages.wallet_amount', ['amount' => '€10.00']));

        $invoice = $this->buy($user, '10');

        $this->assertSame(1000, $user->fresh()->wallet_balance_cents);
        $this->assertSame('b2c', $invoice->customer_type);
        $html = app(FiscalDocument::class)->invoiceHtml($invoice);

        foreach ([
            $invoice->number, $invoice->order_number, $invoice->stripe_charge_id, 'Мария Петрова', 'Пловдив, ул. Втора 2',
            'Физическо лице', 'Кармаксинг ЕООД', '123456789', 'Иван Иванов', 'RF0001234', 'POS77',
            FiscalDocument::NO_VAT, 'чл. 52о', 'data:image/svg+xml', 'data:image/png',
        ] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }

        $this->assertStringNotContainsString('Оригинал', $html);
        $this->assertStringNotContainsString('ТЕСТОВО', $html);
        $this->assertStringStartsWith('%PDF', app(FiscalDocument::class)->invoicePdf($invoice));
        Mail::assertSent(FiscalDocumentMail::class, fn (FiscalDocumentMail $mail) => str_contains($mail->render(), route('payments.withdraw', $invoice)));
        $this->get(route('legal.terms'))->assertOk()->assertSee('Баланс, плащания и връщане на пари');
    }

    public function test_an_old_invoice_does_not_change_when_the_company_details_do(): void
    {
        $invoice = $this->buy($this->person(), '10');
        CompanySetting::current()->update(['company_name' => 'Друга Фирма ООД', 'company_address' => 'Варна']);

        $html = app(FiscalDocument::class)->invoiceHtml($invoice->fresh());

        $this->assertStringContainsString('Кармаксинг ЕООД', $html);
        $this->assertStringNotContainsString('Друга Фирма ООД', $html);
    }

    public function test_a_bank_transfer_starts_with_a_pro_forma_and_the_invoice_comes_after_the_money(): void
    {
        $user = $this->dealer();
        $response = $this->actingAs($user)->post(route('wallet.checkout'), ['amount' => '100', 'method' => 'bank_transfer']);
        $topup = WalletTopup::query()->firstOrFail();
        $response->assertRedirect(route('wallet.proforma', $topup));

        $this->assertSame('PF-00000001', $topup->proforma_number);
        $this->assertSame(0, Invoice::query()->count());
        $this->assertSame(0, $user->fresh()->wallet_balance_cents);
        Mail::assertSent(ProformaMail::class, 1);

        $this->get(route('wallet.proforma', $topup))->assertOk()->assertSee('IE29 AIBK 9311 5212 3456 78')->assertSee('REF'.$topup->id);
        $html = app(FiscalDocument::class)->proformaHtml($topup);
        $this->assertStringContainsString('Това не е фактура', $html);
        $this->assertStringContainsString('REF'.$topup->id, $html);
        $this->assertStringNotContainsString('чл. 52о', $html);

        $event = ['id' => $topup->stripe_payment_intent_id, 'metadata' => ['purpose' => 'wallet_topup', 'wallet_topup_id' => (string) $topup->id]];
        $this->webhook('payment_intent.partially_funded', [...$event, 'amount_remaining' => 2500]);
        $this->assertSame(1, StripeAlert::query()->where('kind', 'transfer_too_small')->count());
        $this->webhook('payment_intent.succeeded', $event);
        $this->assertSame(0, Invoice::query()->count(), 'Stripe has not confirmed the payment yet.');

        $this->gateway->intentStatus = 'succeeded';
        $this->webhook('payment_intent.succeeded', $event);
        $this->webhook('payment_intent.succeeded', $event);

        $invoice = Invoice::query()->sole();
        $this->assertSame(Invoice::BANK_TRANSFER, $invoice->payment_method);
        $this->assertSame('0000000001', $invoice->number);
        $this->assertSame(10000, $user->fresh()->wallet_balance_cents);
        $html = app(FiscalDocument::class)->invoiceHtml($invoice);
        $this->assertStringContainsString('Банков превод', $html);
        $this->assertStringNotContainsString('чл. 52о', $html);
    }

    public function test_a_transfer_to_our_own_account_waits_for_an_admin(): void
    {
        CompanySetting::current()->update(['bank_transfer_mode' => 'manual', 'company_iban' => 'BG80BNBG96611020345678']);
        $user = $this->dealer();
        $this->actingAs($user)->post(route('wallet.checkout'), ['amount' => '100', 'method' => 'bank_transfer']);
        $topup = WalletTopup::query()->firstOrFail();
        $this->assertSame('BG80BNBG96611020345678', $topup->bank_details['iban']);

        $this->post(route('admin.billing.proformas.received', $topup), ['received_on' => now('Europe/Sofia')->toDateString(), 'bank_reference' => 'FT1'])->assertForbidden();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('admin.billing.index'))->assertOk()->assertSee($topup->proforma_number);
        $day = now('Europe/Sofia')->subDay()->toDateString();
        $this->post(route('admin.billing.proformas.received', $topup), ['received_on' => $day, 'bank_reference' => 'FT1'])->assertSessionHas('success');
        $this->post(route('admin.billing.proformas.received', $topup), ['received_on' => $day, 'bank_reference' => 'FT1'])->assertSessionHas('error');

        $invoice = Invoice::query()->sole();
        $this->assertSame($day, $invoice->tax_event_date->toDateString());
        $this->assertSame('FT1', $invoice->bank_reference);
        $this->assertSame(10000, $user->fresh()->wallet_balance_cents);

        // The money goes back from our bank, so the transfer number is required and Stripe is not called.
        $refund = ['amount' => '40', 'reason' => 'Грешка', 'confirmed' => 1];
        $this->post(route('admin.billing.refund', $invoice), $refund)->assertSessionHas('error', __('messages.refund_bank_reference'));
        $this->post(route('admin.billing.refund', $invoice), [...$refund, 'bank_reference' => 'FT2'])->assertSessionHas('success');
        $this->assertSame([], $this->gateway->refunds);
        $this->assertSame('FT2', CreditNote::query()->sole()->bank_reference);
    }

    public function test_an_expired_or_canceled_pro_forma_is_closed(): void
    {
        $user = $this->dealer();
        $service = app(WalletTopupService::class);
        $this->actingAs($user);
        $first = $service->startBankTransfer($user, 5000);
        $second = $service->startBankTransfer($user, 6000);

        $this->actingAs($this->person())->post(route('wallet.proforma.cancel', $first))->assertNotFound();
        $this->actingAs($user)->post(route('wallet.proforma.cancel', $first))->assertRedirect(route('wallet.show'));
        $this->assertSame(WalletTopup::CANCELED, $first->fresh()->status);

        $this->travel(15)->days();
        $this->artisan('wallet:close-expired-proformas')->assertSuccessful();
        $this->assertSame(WalletTopup::CANCELED, $second->fresh()->status);
        $this->assertSame([$first->stripe_payment_intent_id, $second->stripe_payment_intent_id], $this->gateway->canceled);
    }

    public function test_an_admin_refunds_only_the_unspent_part(): void
    {
        $this->vat();
        $user = $this->dealer();
        $invoice = $this->buy($user, '100');
        $this->assertSame(12000, $invoice->gross_cents);
        $this->assertStringContainsString('Оригинал', app(FiscalDocument::class)->invoiceHtml($invoice));
        $this->spend($user, 4000);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.billing.show', $invoice))->assertOk()->assertSee('72.00');
        $form = ['reason' => 'По молба на клиента', 'confirmed' => 1];
        $this->post(route('admin.billing.refund', $invoice), [...$form, 'amount' => '72.01'])->assertSessionHas('error', __('messages.refund_too_much'));
        $this->post(route('admin.billing.refund', $invoice), [...$form, 'amount' => '12,00'])->assertSessionHas('success');
        $this->assertSame(1200, $this->gateway->refunds[0]['cents']);

        $note = CreditNote::query()->sole();
        $this->assertSame([1000, 200, 1200], [$note->net_cents, $note->vat_cents, $note->gross_cents]);
        $this->assertSame(5000, $user->fresh()->wallet_balance_cents);
        $this->assertSame(0, $user->fresh()->wallet_hold_cents);
        $html = app(FiscalDocument::class)->creditNoteHtml($note);
        $this->assertStringContainsString('По молба на клиента', $html);
        $this->assertStringContainsString($invoice->number, $html);

        // Stripe tells us about the same refund again.
        $this->webhook('charge.refunded', [
            'id' => $invoice->stripe_charge_id, 'amount_refunded' => 1200, 'payment_intent' => $invoice->stripe_payment_intent_id,
        ]);
        $this->assertSame(1, CreditNote::query()->count());

        $this->post(route('admin.billing.refund', $invoice), [...$form, 'amount' => '60.00'])->assertSessionHas('success');
        $this->assertSame(0, $user->fresh()->wallet_balance_cents);
        $this->assertSame(7200, $invoice->fresh()->refunded_gross_cents);
        $this->actingAs($user)->post(route('admin.billing.refund', $invoice), [...$form, 'amount' => '1'])->assertForbidden();
    }

    public function test_no_refund_starts_after_fourteen_days(): void
    {
        $user = $this->dealer();
        $invoice = $this->buy($user, '100');
        $this->spend($user, 4000);
        $admin = User::factory()->admin()->create();
        $form = ['amount' => '60.00', 'reason' => 'По молба на клиента', 'confirmed' => 1];
        $this->assertSame(14, $invoice->refundDaysLeft());

        $this->travelTo($invoice->withdrawalDeadline()->startOfDay()->addHours(23));
        $this->assertSame(0, $invoice->refundDaysLeft());
        $this->actingAs($admin)->get(route('admin.billing.show', $invoice))->assertOk()
            ->assertSee(trans_choice('admin.billing_refund_days', 0))
            ->assertSee(__('admin.billing_refund_everything', ['amount' => '€60.00']));
        $this->get(route('admin.billing.index', ['show' => 'refundable']))->assertOk()->assertSee($invoice->number);

        $this->travelTo($invoice->withdrawalDeadline()->addSecond());
        $closed = __('admin.billing_refund_closed', ['date' => $invoice->withdrawalDeadline()->format('d.m.Y')]);
        $this->get(route('admin.billing.show', $invoice))->assertOk()->assertSee($closed)->assertDontSee('name="amount"', false);
        $this->get(route('admin.billing.index', ['show' => 'refundable']))->assertOk()->assertDontSee($invoice->number);
        $this->post(route('admin.billing.refund', $invoice), $form)->assertSessionHas('error', __('messages.refund_closed'));
        $this->assertSame([], $this->gateway->refunds);
        $this->assertSame(6000, $user->fresh()->wallet_balance_cents);
    }

    public function test_a_withdrawal_made_in_time_is_paid_out_after_the_period(): void
    {
        $user = $this->person();
        $invoice = $this->buy($user, '20');
        $this->travel(13)->days();
        $this->post(route('payments.withdraw.store', $invoice))->assertSessionHas('success');
        $this->travel(5)->days();

        $this->actingAs($user)->get(route('payments.index'))->assertOk()
            ->assertSee(__('messages.withdraw_waiting'));
        $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.billing.refunds.complete', WalletRefund::query()->sole()))->assertSessionHas('success');
        $this->assertSame(2000, $this->gateway->refunds[0]['cents']);
    }

    public function test_an_unclear_stripe_answer_never_refunds_twice(): void
    {
        $user = $this->dealer();
        $invoice = $this->buy($user, '100');
        $admin = User::factory()->admin()->create();
        $this->gateway->refundError = new RuntimeException('Timeout');
        $this->actingAs($admin)->post(route('admin.billing.refund', $invoice), ['amount' => '30', 'reason' => 'Тест', 'confirmed' => 1])->assertSessionHas('error');

        $refund = WalletRefund::query()->sole();
        $this->assertSame(WalletRefund::PROCESSING, $refund->status);
        $this->assertSame(3000, $user->fresh()->wallet_hold_cents);

        // The money did leave. Stripe says so later, and then there is nothing more to send.
        $this->webhook('charge.refunded', [
            'id' => $invoice->stripe_charge_id, 'amount_refunded' => 3000, 'payment_intent' => $invoice->stripe_payment_intent_id,
        ]);
        $this->assertSame(WalletRefund::DONE, $refund->fresh()->status);
        $this->assertSame([7000, 0], [$user->fresh()->wallet_balance_cents, (int) $user->fresh()->wallet_hold_cents]);

        $this->gateway->refundError = null;
        $this->post(route('admin.billing.refunds.complete', $refund))->assertSessionHas('error');
        $this->assertSame([], $this->gateway->refunds);
        $this->assertSame(1, CreditNote::query()->count());
    }

    public function test_a_private_person_withdraws_online_within_fourteen_days(): void
    {
        $user = $this->person();
        $invoice = $this->buy($user, '20');
        $this->spend($user, 500);

        $this->actingAs($user)->get(route('payments.index'))->assertOk()->assertSee(__('messages.withdraw_button'));
        $this->get(route('payments.withdraw', $invoice))->assertOk()->assertSee(__('messages.withdraw_confirm'))->assertSee('€15.00');
        $this->post(route('payments.withdraw.store', $invoice))->assertSessionHas('success');
        Mail::assertSent(WithdrawalMail::class, fn (WithdrawalMail $mail) => $mail->hasTo($user->email));
        $this->post(route('payments.withdraw.store', $invoice))->assertSessionHas('error');

        // The money on hold can't be spent before it goes back.
        $this->assertSame(1500, $user->fresh()->wallet_hold_cents);
        $refund = WalletRefund::query()->sole();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('admin.billing.index'))->assertSee(__('admin.billing_refunds_waiting'));
        $this->post(route('admin.billing.refunds.complete', $refund))->assertSessionHas('success');

        $this->assertSame(1500, $this->gateway->refunds[0]['cents']);
        $this->assertSame([0, 0], [$user->fresh()->wallet_balance_cents, $user->fresh()->wallet_hold_cents]);
    }

    public function test_the_withdrawal_button_is_only_for_private_people_and_only_in_time(): void
    {
        $dealer = $this->dealer();
        $company = $this->buy($dealer, '50');
        $this->actingAs($dealer)->post(route('payments.withdraw.store', $company))->assertSessionHas('error', __('messages.withdraw_closed'));

        $user = $this->person();
        $invoice = $this->buy($user, '20');
        $this->actingAs($dealer)->post(route('payments.withdraw.store', $invoice))->assertNotFound();
        $this->travel(15)->days();
        $this->actingAs($user)->post(route('payments.withdraw.store', $invoice))->assertSessionHas('error', __('messages.withdraw_closed'));
        $this->assertFalse(app(WalletRefundDesk::class)->canWithdraw($invoice));
    }

    public function test_vat_starts_on_its_date_and_cancels_open_orders(): void
    {
        $user = $this->dealer();
        $this->actingAs($user);
        $open = app(WalletTopupService::class)->startBankTransfer($user, 5000);
        $this->vat(now('Europe/Sofia')->addDays(3)->toDateString());
        $this->assertSame(0, CompanySetting::current()->rate());
        $this->assertSame(WalletTopup::PENDING, $open->fresh()->status);

        $this->travel(3)->days();
        $this->assertSame(20, CompanySetting::current()->rate());
        $this->artisan('wallet:close-expired-proformas');
        $this->assertSame(WalletTopup::CANCELED, $open->fresh()->status);

        // Money that still comes for the old pro forma has VAT inside it.
        $this->gateway->intentStatus = 'succeeded';
        app(WalletTopupService::class)->confirmIntent($open->stripe_payment_intent_id);
        $invoice = Invoice::query()->sole();
        $this->assertSame([4167, 833, 5000], [$invoice->net_cents, $invoice->vat_cents, $invoice->gross_cents]);
        $this->assertSame(4167, $user->fresh()->wallet_balance_cents);
    }

    public function test_the_vat_switch_in_the_admin_cancels_unpaid_orders(): void
    {
        $user = $this->dealer();
        $this->actingAs($user);
        $open = app(WalletTopupService::class)->startBankTransfer($user, 5000);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('admin.accounting.edit'))->assertOk()->assertSee(__('admin.vat_heading'));
        $form = [
            'company_name' => 'Кармаксинг ЕООД', 'company_eik' => '123456789', 'company_mol' => 'Иван Иванов', 'company_address' => 'София',
            'bank_transfer_mode' => 'stripe', 'vat_enabled' => '1', 'vat_rate' => 20, 'nra_eshop_number' => 'RF1', 'virtual_pos_number' => 'P1',
            'accountant_email' => 'books@example.com', 'auto_send_monthly_report' => '1',
        ];
        $this->put(route('admin.accounting.update'), $form)->assertSessionHasErrors('company_vat_number');
        $this->put(route('admin.accounting.update'), [...$form, 'company_vat_number' => 'BG123456789'])->assertSessionHas('success');
        $this->assertSame(WalletTopup::CANCELED, $open->fresh()->status);
    }

    public function test_the_turnover_warning_comes_before_and_after_the_limit(): void
    {
        config(['invoicing.vat_thresholds' => [2026 => 20000]]);
        $user = $this->dealer();
        $this->buy($user, '100');
        $this->assertSame(0, StripeAlert::query()->count());
        $this->buy($user, '70');
        $this->assertSame(85, app(VatTurnover::class)->current()['percent']);
        $this->assertSame(1, StripeAlert::query()->where('kind', 'vat_threshold_close')->count());
        $this->buy($user, '40');
        $this->assertSame(1, StripeAlert::query()->where('kind', 'vat_threshold_passed')->count());
    }

    public function test_live_payments_wait_until_the_company_details_are_complete(): void
    {
        CompanySetting::current()->update(['nra_eshop_number' => null]);
        $user = $this->dealer();
        $this->actingAs($user)->post(route('wallet.checkout'), ['amount' => '50', 'method' => 'card'])
            ->assertSessionHas('error', __('messages.wallet_seller_incomplete'));
        $this->post(route('wallet.checkout'), ['amount' => '50', 'method' => 'bank_transfer'])->assertRedirect(route('wallet.proforma', 1));
    }

    public function test_stripe_test_payments_stay_out_of_the_real_books(): void
    {
        config(['services.stripe.secret' => 'sk_test_fake']);
        $user = $this->dealer();
        $test = $this->buy($user, '50');
        $this->assertSame('T000000001', $test->number);
        $this->assertStringContainsString('ТЕСТОВО', app(FiscalDocument::class)->invoiceHtml($test));
        config(['services.stripe.secret' => 'sk_live_fake']);
        $this->assertSame('0000000001', $this->buy($user, '60')->number);

        [$real] = $this->package(false);
        [$fake] = $this->package(true);
        $this->assertStringContainsString('0000000001', $real);
        $this->assertStringNotContainsString('T000000001', $real);
        $this->assertStringContainsString('T000000001', $fake);
        $this->assertSame(6000, app(VatTurnover::class)->current()['turnover']);

        // A test invoice refunded after Stripe went live takes no real number and no real balance.
        $note = app(WalletRefundService::class)->issue($test->fresh(), 5000, []);
        $this->assertSame('T000000002', $note->number);
        $this->assertSame('0000000002', $this->buy($user, '50')->number);
        $row = app(WalletMovements::class)->between(now()->startOfMonth(), now()->addDay())->sole();
        $this->assertSame([11000, 0, 11000], [$row['topup'], $row['refund'], $row['closing']]);
    }

    public function test_the_admin_sees_test_sales_while_stripe_is_in_test_mode(): void
    {
        $this->travelTo('2026-12-20 10:00:00');
        config(['services.stripe.secret' => 'sk_test_fake']);
        $this->buy($this->dealer(), '50');
        $this->webhook('payout.paid', ['id' => 'po_test']);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.billing.index'))->assertOk()
            ->assertSee(__('admin.billing_test_totals'))
            ->assertViewHas('stats', fn (array $stats) => $stats['received'] === 5000);
        // November is empty, so December opens.
        $this->get(route('admin.accounting.exports'))->assertOk()
            ->assertSee(__('admin.billing_test_totals'))
            ->assertSee(__('admin.accounting_no_real_sales'))
            ->assertSee('€119.00')
            ->assertViewHas('month', 12)
            ->assertViewHas('test', fn (array $test) => $test['gross'] === 5000 && $test['paid_out'] === 11900)
            ->assertViewHas('real', fn (array $real) => $real['gross'] === 0 && $real['paid_out'] === 0);

        config(['services.stripe.secret' => 'sk_live_fake']);
        $this->get(route('admin.billing.index'))
            ->assertDontSee(__('admin.billing_test_totals'))
            ->assertViewHas('stats', fn (array $stats) => $stats['received'] === 0);

        $this->travelTo('2027-01-05 10:00:00');
        $this->buy($this->dealer(), '60');
        $this->actingAs($admin)->get(route('admin.accounting.exports'))->assertViewHas('month', 1);
        config(['services.stripe.secret' => 'sk_test_fake']);
        $this->get(route('admin.accounting.exports'))->assertViewHas('month', 12);
    }

    public function test_a_manual_payout_is_saved_without_asking_for_its_payments(): void
    {
        $client = new class implements ClientInterface
        {
            /** @var list<string> */
            public array $urls = [];

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
            {
                $this->urls[] = $absUrl;

                return [json_encode(['id' => 'po_1', 'object' => 'payout', 'amount' => 2500, 'automatic' => false, 'livemode' => false, 'arrival_date' => now()->getTimestamp()]), 200, []];
            }
        };
        ApiRequestor::setHttpClient($client);

        try {
            $this->app->instance(WalletCheckoutGateway::class, new StripeWalletCheckoutGateway);
            $this->webhook('payout.paid', ['id' => 'po_1']);
        } finally {
            ApiRequestor::setHttpClient(null);
        }

        $this->assertCount(1, $client->urls);
        $payout = StripePayout::query()->sole();
        $this->assertSame(2500, (int) $payout->net_cents);
        $this->assertNull($payout->fee_cents);
        $this->assertTrue($payout->is_test);
    }

    public function test_a_payment_with_a_lost_webhook_is_found_once(): void
    {
        $user = $this->dealer();
        $form = ['amount' => '50', 'method' => 'card'];
        $this->actingAs($user)->post(route('wallet.checkout'), $form);
        $this->post(route('wallet.checkout'), $form);
        WalletTopup::query()->latest('id')->first()->update(['status' => WalletTopup::CANCELED]);

        $this->gateway->sessionStatus = 'unpaid';
        $this->artisan('wallet:check-stripe')->assertSuccessful();
        $this->assertSame(0, Invoice::query()->count());

        $this->gateway->sessionStatus = 'paid';
        $this->artisan('wallet:check-stripe')->assertSuccessful();
        $this->assertSame(1, Invoice::query()->count());

        $this->actingAs(User::factory()->admin()->create())->post(route('admin.billing.check-stripe'))
            ->assertSessionHas('success', trans_choice('admin.billing_check_found', 1, ['count' => 1]));
        $this->post(route('admin.billing.check-stripe'))
            ->assertSessionHas('success', trans_choice('admin.billing_check_found', 0, ['count' => 0]));
        $this->assertSame(2, Invoice::query()->count());
        $this->assertSame(10000, (int) $user->fresh()->wallet_balance_cents);
    }

    public function test_the_accountant_gets_a_sales_journal_balances_and_the_nra_file(): void
    {
        $this->vat();
        $user = $this->dealer('=Фирма "Тест"; ООД');
        $invoice = $this->buy($user, '100');
        $this->spend($user, 2500);
        app(WalletRefundDesk::class)->refund($invoice, 2400, 'Частично връщане', User::factory()->admin()->create());

        [$csv, $files] = $this->package(false);
        $this->assertStringStartsWith("\u{FEFF}", $csv);
        $rows = array_map(fn ($line) => str_getcsv($line, ';', '"', ''), explode("\n", trim(substr($csv, 3))));
        $head = array_flip($rows[0]);
        $this->assertSame(['01', '03'], [$rows[1][0], $rows[2][0]]);
        $this->assertSame('100,00', $rows[1][$head['Данъчна основа']]);
        $this->assertSame('-24,00', $rows[2][$head['Общо']]);
        $this->assertSame($invoice->number, $rows[2][$head['Към фактура']]);
        $this->assertSame('\'=Фирма "Тест"; ООД', $rows[1][$head['Клиент']]);

        $balances = $files->first(fn ($file) => str_starts_with($file['name'], 'balansi_'))['contents'];
        $this->assertStringContainsString('ОБЩО;;0,00;100,00;25,00;0,00;0,00;0,00;0,00;20,00;0,00;55,00', $balances);

        $xml = $files->first(fn ($file) => str_starts_with($file['name'], 'nap_audit_'))['contents'];
        $this->assertStringContainsString('encoding="windows-1251"', $xml);
        $dom = new DOMDocument;
        $this->assertTrue($dom->loadXML($xml));
        $value = fn (string $path) => (new DOMXPath($dom))->evaluate('string('.$path.')');
        $this->assertSame('RF0001234', $value('/audit/e_shop_n'));
        $this->assertSame($invoice->order_number, $value('/audit/order/orderenum/ord_n'));
        $this->assertSame(FiscalDocument::LINE, $value('/audit/order/orderenum/art/artenum/art_name'));
        $this->assertSame('120.00', $value('/audit/order/orderenum/ord_total2'));
        $this->assertSame('POS77', $value('/audit/order/orderenum/pos_n'));
        $this->assertSame('1', $value('/audit/r_ord'));
        $this->assertSame('24.00', $value('/audit/r_total'));

        $empty = app(AccountingPackage::class)->build(2024, 1, false);
        $this->assertFalse(collect($empty['files'])->contains(fn ($file) => str_ends_with($file['name'], '.xml')));
    }

    public function test_the_app_gets_everything_for_the_top_up_screen(): void
    {
        $user = $this->person();
        $this->actingAs($user, 'sanctum');
        $this->getJson('/api/app/me')->assertJsonPath('data.can_top_up', true)->assertJsonPath('data.can_spend', true);
        $this->getJson('/api/app/wallet/quote')->assertOk()
            ->assertJsonPath('data.minimum_cents', 1000)
            ->assertJsonPath('data.net_cents', 1000)
            ->assertJsonPath('data.methods', ['card', 'bank_transfer'])
            ->assertJsonPath('data.billing.name', $user->name);

        $body = ['amount' => '20', 'method' => 'bank_transfer', 'name' => 'Мария Петрова', 'address' => 'Пловдив, ул. Втора 2'];
        $this->postJson('/api/app/wallet/checkout', $body)->assertStatus(422)->assertJsonPath('code', 'wallet_start_consent');
        $response = $this->postJson('/api/app/wallet/checkout', [...$body, 'start_now' => true])->assertOk()->assertJsonPath('proforma.bank.iban', 'IE29AIBK93115212345678');
        $this->get($response->json('proforma.pdf_url'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->getJson('/api/app/my/payments')->assertJsonPath('data.0.kind', 'proforma');
        $id = $response->json('proforma.topup_id');
        $this->postJson('/api/app/wallet/proformas/'.$id.'/cancel')->assertOk();

        $invoice = $this->buy($user, '20');
        $this->actingAs($user, 'sanctum')->getJson('/api/app/my/payments')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.can_withdraw', true);
        $this->postJson('/api/app/my/payments/'.$invoice->id.'/withdraw')->assertOk();
        $this->getJson('/api/app/my/payments')->assertJsonPath('data.0.can_withdraw', false)->assertJsonPath('data.0.refund_requested', true);
    }

    public function test_every_packages_page_opens_in_both_languages(): void
    {
        $user = $this->dealer();
        $invoice = $this->buy($user, '50');
        $this->spend($user, 100);
        $admin = User::factory()->admin()->create();
        app(WalletRefundDesk::class)->refund($invoice, 500, 'Тест', $admin);
        $withdrawn = $this->buy($this->person(), '20');
        app(WalletRefundDesk::class)->withdraw($withdrawn);

        foreach (['bg', 'en'] as $locale) {
            $admin->forceFill(['locale' => $locale])->save();

            foreach ([
                route('admin.billing.index', ['q' => $user->email]), route('admin.billing.show', $invoice), route('admin.billing.show', $withdrawn), route('admin.movements'),
                route('admin.accounting.edit'), route('admin.accounting.exports'), route('admin.sales'), route('admin.sponsorships.index'),
                route('admin.payments.index'), route('admin.campaigns.index'), route('admin.campaign-prices.edit'), route('admin.listing-prices.edit'),
            ] as $url) {
                $html = $this->actingAs($admin)->withSession(['locale' => $locale])->get($url)->assertOk()->getContent();
                $this->assertDoesNotMatchRegularExpression('/>\s*(admin|messages)\.[a-z_]+/', $html, $url);
            }
        }

        $this->get(route('admin.accounting.exports.download', ['year' => now('Europe/Sofia')->year, 'month' => now('Europe/Sofia')->month]))->assertOk();
        Mail::assertSent(FiscalDocumentMail::class);
    }

    private function person(): User
    {
        return User::factory()->create(['account_type' => AccountType::Private]);
    }

    private function dealer(string $name = 'Фирма ЕООД'): User
    {
        $user = User::factory()->create(['account_type' => AccountType::Company]);
        Company::query()->create(['user_id' => $user->id, 'name' => $name, 'slug' => 'firma-'.$user->id, 'address' => 'София', 'eik' => '987654321', 'mol' => 'Петър Петров']);

        return $user->fresh();
    }

    private function buy(User $user, string $amount): Invoice
    {
        $this->actingAs($user)->post(route('wallet.checkout'), [
            'amount' => $amount, 'method' => 'card', 'name' => 'Мария Петрова', 'address' => 'Пловдив, ул. Втора 2', 'start_now' => 1,
        ])->assertRedirect('https://checkout.stripe.test/wallet');
        $topup = WalletTopup::query()->latest('id')->firstOrFail();
        $this->get(route('wallet.success', ['session_id' => $topup->stripe_checkout_session_id]));

        return Invoice::query()->latest('id')->firstOrFail();
    }

    private function spend(User $user, int $cents): void
    {
        DB::transaction(fn () => app(WalletLedger::class)->debit(
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail(), $cents, WalletTransaction::BOOST, 'Спонсориране',
        ));
    }

    private function vat(?string $from = null): void
    {
        CompanySetting::current()->update(['vat_enabled' => true, 'vat_from' => $from, 'company_vat_number' => 'BG123456789']);
    }

    /** @return array{0: string, 1: Collection} */
    private function package(bool $test): array
    {
        $now = now('Europe/Sofia');
        $files = collect(app(AccountingPackage::class)->build($now->year, $now->month, $test)['files']);

        return [$files->first(fn ($file) => str_starts_with($file['name'], 'prodazhbi_'))['contents'], $files];
    }

    /** @param  array<string, mixed>  $object */
    private function webhook(string $type, array $object): void
    {
        app(StripeWebhookController::class)->handle(json_decode(json_encode(['id' => 'evt_'.$type, 'type' => $type, 'data' => ['object' => $object]])));
    }
}

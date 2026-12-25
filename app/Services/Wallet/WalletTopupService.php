<?php

namespace App\Services\Wallet;

use App\Enums\AccountType;
use App\Mail\FiscalDocumentMail;
use App\Models\BillingProfile;
use App\Models\CompanySetting;
use App\Models\Invoice;
use App\Models\User;
use App\Models\WalletTopup;
use App\Models\WalletTransaction;
use App\Services\Accounting\FiscalDocument;
use App\Services\Accounting\FiscalNumbers;
use App\Services\Promotions\PromotionCheckout;
use App\Services\Promotions\PromotionCheckoutException;
use App\Support\Money;
use App\Support\WalletAmounts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class WalletTopupService
{
    public function __construct(
        private WalletCheckoutGateway $gateway,
        private WalletLedger $ledger,
        private FiscalNumbers $numbers,
        private FiscalDocument $documents,
        private PromotionCheckout $returns,
    ) {}

    /** @return array{net: int, vat: int, gross: int, rate: int, label: string} */
    public function quote(int $netCents): array
    {
        $quote = CompanySetting::current()->quote($netCents);
        $quote['label'] = Money::quote($quote['net'], $quote['vat'], $quote['gross'], $quote['rate']);

        return $quote;
    }

    public function start(User $user, int $netCents, ?string $returnUrl): string
    {
        if (! config('services.stripe.secret')) {
            throw new PromotionCheckoutException('boost_not_configured');
        }

        if (! $user->isCompany()) {
            throw new PromotionCheckoutException('wallet_company_only');
        }

        if ($netCents < WalletAmounts::MIN_CENTS || $netCents > WalletAmounts::MAX_CENTS) {
            throw new PromotionCheckoutException('wallet_amount');
        }

        $billing = $this->billing($user);
        $quote = CompanySetting::current()->quote($netCents);
        $return = $this->returns->appReturnUrl($returnUrl);

        $topup = WalletTopup::query()->create([
            'user_id' => $user->id,
            'net_cents' => $quote['net'],
            'vat_rate' => $quote['rate'],
            'vat_cents' => $quote['vat'],
            'gross_cents' => $quote['gross'],
            'status' => WalletTopup::PENDING,
            ...$billing,
        ]);

        BillingProfile::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'customer_type' => $billing['customer_type'],
                'customer_name' => $billing['customer_name'],
                'eik' => $billing['customer_eik'],
                'vat_number' => $billing['customer_vat_number'],
                'mol' => $billing['customer_mol'],
                'address' => $billing['customer_address'],
                'country_code' => $billing['customer_country'],
            ],
        );

        $lines = [
            ['name' => 'Wallet Balance Top-Up', 'amount' => $quote['net']],
        ];

        if ($quote['vat'] > 0) {
            $lines[] = ['name' => 'VAT '.$quote['rate'].'%', 'amount' => $quote['vat']];
        }

        $success = route('wallet.success').'?session_id={CHECKOUT_SESSION_ID}';
        $cancel = route('wallet.cancel').'?session_id={CHECKOUT_SESSION_ID}';

        if ($return !== null) {
            $success .= '&app_return='.rawurlencode($return);
            $cancel .= '&app_return='.rawurlencode($return);
        }

        try {
            $session = $this->gateway->createSession($topup, $lines, $success, $cancel);
        } catch (\Throwable $exception) {
            $topup->delete();

            throw $exception;
        }

        $topup->update(['stripe_checkout_session_id' => $session['id']]);

        return $session['url'];
    }

    public function confirm(string $sessionId): ?WalletTopup
    {
        if ($sessionId === '') {
            return null;
        }

        $existing = WalletTopup::query()->where('stripe_checkout_session_id', $sessionId)->first();

        if (! $existing || $existing->status === WalletTopup::PAID) {
            return $existing;
        }

        $remote = $this->gateway->retrieve($sessionId);

        if (($remote['payment_status'] ?? '') !== 'paid') {
            return $existing;
        }

        $issued = false;

        $topup = DB::transaction(function () use ($sessionId, $remote, &$issued) {
            $topup = WalletTopup::query()
                ->where('stripe_checkout_session_id', $sessionId)
                ->lockForUpdate()
                ->first();

            if (! $topup || $topup->status === WalletTopup::PAID) {
                return $topup;
            }

            $user = User::query()->whereKey($topup->user_id)->lockForUpdate()->first();
            $sofia = now()->timezone('Europe/Sofia');
            $invoice = Invoice::query()->create([
                'user_id' => $topup->user_id,
                'number' => $this->numbers->next(),
                'issue_date' => $sofia->toDateString(),
                'tax_event_date' => $sofia->toDateString(),
                'issued_at' => now(),
                'currency' => 'EUR',
                'net_cents' => $topup->net_cents,
                'vat_rate' => $topup->vat_rate,
                'vat_cents' => $topup->vat_cents,
                'gross_cents' => $topup->gross_cents,
                'payment_method' => 'STRIPE_CARD',
                'customer_type' => $topup->customer_type,
                'customer_name' => $topup->customer_name,
                'customer_eik' => $topup->customer_eik,
                'customer_vat_number' => $topup->customer_vat_number,
                'customer_mol' => $topup->customer_mol,
                'customer_address' => $topup->customer_address,
                'customer_country' => $topup->customer_country,
                'customer_email' => $user->email,
                'stripe_checkout_session_id' => $sessionId,
                'stripe_payment_intent_id' => $remote['payment_intent'] ?? null,
                'stripe_charge_id' => $remote['charge_id'] ?? null,
                'stripe_balance_transaction_id' => $remote['balance_transaction_id'] ?? null,
                'stripe_fee_cents' => $remote['fee_cents'] ?? null,
                'stripe_net_cents' => $remote['net_cents'] ?? null,
                'is_sample' => false,
            ]);

            $this->ledger->credit($user, (int) $topup->net_cents, WalletTransaction::TOPUP, 'Попълване на баланс', [
                'invoice_id' => $invoice->id,
            ]);

            $topup->forceFill([
                'status' => WalletTopup::PAID,
                'invoice_id' => $invoice->id,
            ])->save();

            $issued = true;

            return $topup;
        });

        if ($issued && $topup) {
            $this->emailInvoice($topup);
        }

        return $topup?->fresh(['invoice', 'user']);
    }

    public function cancel(string $sessionId): void
    {
        if ($sessionId === '') {
            return;
        }

        WalletTopup::query()
            ->where('stripe_checkout_session_id', $sessionId)
            ->where('status', WalletTopup::PENDING)
            ->update(['status' => WalletTopup::CANCELED]);
    }

    /**
     * @return array{customer_type: string, customer_name: string, customer_eik: ?string, customer_vat_number: ?string, customer_mol: ?string, customer_address: ?string, customer_country: string}
     */
    private function billing(User $user): array
    {
        $user->loadMissing('company');
        $company = $user->company;

        if ($user->account_type !== AccountType::Company || ! $company) {
            return [
                'customer_type' => 'b2c',
                'customer_name' => $user->name ?: $user->email,
                'customer_eik' => null,
                'customer_vat_number' => null,
                'customer_mol' => null,
                'customer_address' => null,
                'customer_country' => 'BG',
            ];
        }

        $name = trim((string) $company->name);
        $eik = preg_replace('/\D/', '', (string) $company->eik) ?? '';
        $address = trim((string) $company->address);

        if ($name === '' || strlen($eik) !== 9 || $address === '') {
            throw new PromotionCheckoutException('wallet_billing');
        }

        $vat = strtoupper(trim((string) $company->vat_number));

        return [
            'customer_type' => 'b2b',
            'customer_name' => $name,
            'customer_eik' => $eik,
            'customer_vat_number' => $vat !== '' ? $vat : null,
            'customer_mol' => trim((string) $company->mol) ?: null,
            'customer_address' => $address,
            'customer_country' => 'BG',
        ];
    }

    private function emailInvoice(WalletTopup $topup): void
    {
        try {
            $topup->loadMissing('invoice');
            $invoice = $topup->invoice;

            if (! $invoice) {
                return;
            }

            $date = $invoice->issued_at?->timezone('Europe/Sofia')->format('Y-m-d') ?? now()->format('Y-m-d');

            Mail::to($invoice->customer_email)->send(new FiscalDocumentMail(
                $this->documents->invoicePdf($invoice),
                $date.'_INV-'.$invoice->number.'.pdf',
                __('messages.wallet_invoice_subject', ['number' => $invoice->number]),
            ));
            $invoice->forceFill(['mail_failed_at' => null])->save();
        } catch (\Throwable) {
            $invoice->forceFill(['mail_failed_at' => now()])->save();
        }
    }

    public function sendInvoice(Invoice $invoice): void
    {
        $topup = WalletTopup::query()->where('invoice_id', $invoice->id)->first() ?? new WalletTopup;
        $topup->setRelation('invoice', $invoice);
        $this->emailInvoice($topup);
    }
}

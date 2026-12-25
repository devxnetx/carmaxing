<?php

namespace App\Services\Wallet;

use App\Enums\AccountType;
use App\Mail\FiscalDocumentMail;
use App\Mail\ProformaMail;
use App\Models\BillingProfile;
use App\Models\CompanySetting;
use App\Models\Invoice;
use App\Models\StripeAlert;
use App\Models\User;
use App\Models\WalletTopup;
use App\Models\WalletTransaction;
use App\Services\Accounting\FiscalDocument;
use App\Services\Accounting\FiscalNumbers;
use App\Services\Accounting\VatTurnover;
use App\Services\Promotions\PromotionCheckout;
use App\Services\Promotions\PromotionCheckoutException;
use App\Support\ActingProfile;
use App\Support\Money;
use App\Support\WalletAmounts;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Stripe\Exception\InvalidRequestException;

class WalletTopupService
{
    private const CHECK_DAYS = 30;

    private const CHECK_LIMIT = 100;

    public function __construct(
        private WalletCheckoutGateway $gateway,
        private WalletLedger $ledger,
        private FiscalNumbers $numbers,
        private FiscalDocument $documents,
        private PromotionCheckout $returns,
        private VatTurnover $turnover,
    ) {}

    /** @return array{net: int, vat: int, gross: int, rate: int, label: string} */
    public function quote(int $netCents): array
    {
        $quote = CompanySetting::current()->quote($netCents);
        $quote['label'] = Money::quote($quote['net'], $quote['vat'], $quote['gross'], $quote['rate']);

        return $quote;
    }

    /**
     * Card payment. Returns the Stripe page.
     *
     * @param  array{name?: mixed, address?: mixed}  $billing
     */
    public function start(User $user, int $netCents, ?string $returnUrl, array $billing = [], bool $startNow = false): string
    {
        $details = $this->check($user, $netCents, WalletTopup::CARD, $billing, $startNow);
        $return = $this->returns->appReturnUrl($returnUrl);
        $topup = $this->open($user, $netCents, WalletTopup::CARD, $details, $startNow);

        // Stripe shows the page in the language of the account.
        $locale = $user->preferredLocale();
        $lines = [
            ['name' => __('messages.wallet_checkout_line', [], $locale), 'amount' => (int) $topup->net_cents],
        ];

        if ($topup->vat_cents > 0) {
            $lines[] = ['name' => __('messages.wallet_checkout_vat', ['rate' => $topup->vat_rate], $locale), 'amount' => (int) $topup->vat_cents];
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
            $topup->update(['status' => WalletTopup::CANCELED]);

            throw $exception;
        }

        $topup->update(['stripe_checkout_session_id' => $session['id']]);

        return $session['url'];
    }

    /**
     * Bank transfer. Makes a pro forma. The invoice comes only after the money does.
     *
     * @param  array{name?: mixed, address?: mixed}  $billing
     */
    public function startBankTransfer(User $user, int $netCents, array $billing = [], bool $startNow = false): WalletTopup
    {
        $details = $this->check($user, $netCents, WalletTopup::BANK_TRANSFER, $billing, $startNow);
        $settings = CompanySetting::current();
        $topup = DB::transaction(function () use ($user, $netCents, $details, $startNow) {
            $topup = $this->open($user, $netCents, WalletTopup::BANK_TRANSFER, $details, $startNow);
            $topup->update([
                'proforma_number' => $this->numbers->nextProforma(),
                'expires_at' => now('Europe/Sofia')->addDays((int) config('invoicing.proforma_days'))->endOfDay()->utc(),
            ]);

            return $topup;
        });

        if ($settings->bank_transfer_mode === CompanySetting::BANK_MANUAL) {
            $topup->update(['bank_details' => [
                'holder' => (string) $settings->company_name,
                'bank' => (string) $settings->company_bank_name,
                'iban' => (string) $settings->company_iban,
                'bic' => '',
                'reference' => $topup->proforma_number,
            ]]);
        } else {
            try {
                $transfer = $this->gateway->bankTransfer($topup);
            } catch (\Throwable $exception) {
                report($exception);
                $topup->update(['status' => WalletTopup::CANCELED]);

                throw new PromotionCheckoutException('wallet_bank_unavailable');
            }

            $topup->update([
                'stripe_payment_intent_id' => $transfer['intent'],
                'bank_details' => [
                    'holder' => $transfer['holder'],
                    'bank' => '',
                    'iban' => $transfer['iban'],
                    'bic' => $transfer['bic'],
                    'reference' => $transfer['reference'] ?: $topup->proforma_number,
                ],
            ]);

            // Money left over from an earlier transfer can pay the new one at once.
            if ($transfer['status'] === 'succeeded') {
                return $this->confirmIntent($transfer['intent']) ?? $topup;
            }

            if ($transfer['iban'] === '') {
                $this->cancelTopup($topup);

                throw new PromotionCheckoutException('wallet_bank_unavailable');
            }
        }

        $this->emailProforma($topup);

        return $topup;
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

        return $this->complete($existing, $remote);
    }

    /** A bank transfer reached Stripe. */
    public function confirmIntent(string $intentId): ?WalletTopup
    {
        $existing = $intentId === '' ? null : WalletTopup::query()->where('stripe_payment_intent_id', $intentId)->first();

        if (! $existing || $existing->status === WalletTopup::PAID) {
            return $existing;
        }

        $remote = $this->gateway->retrieveIntent($intentId);

        if (($remote['status'] ?? '') !== 'succeeded') {
            return $existing;
        }

        return $this->complete($existing, $remote);
    }

    /**
     * Asks Stripe about top-ups that are not finished here, for payments whose webhook never arrived.
     *
     * @return array{finished: int, failed: int}
     */
    public function checkStripe(bool $withCanceled = false): array
    {
        $result = ['finished' => 0, 'failed' => 0];
        $topups = WalletTopup::query()
            ->whereIn('status', $withCanceled ? [WalletTopup::PENDING, WalletTopup::CANCELED] : [WalletTopup::PENDING])
            ->where('created_at', '>=', now()->subDays(self::CHECK_DAYS))
            ->where(fn ($query) => $query->whereNotNull('stripe_checkout_session_id')->orWhereNotNull('stripe_payment_intent_id'))
            ->latest('id')
            ->limit(self::CHECK_LIMIT)
            ->get();

        foreach ($topups as $topup) {
            try {
                $checked = $topup->stripe_checkout_session_id
                    ? $this->confirm($topup->stripe_checkout_session_id)
                    : $this->confirmIntent((string) $topup->stripe_payment_intent_id);
                $result['finished'] += $checked?->status === WalletTopup::PAID ? 1 : 0;
            } catch (\Throwable $exception) {
                report($exception);
                $result['failed']++;
            }
        }

        return $result;
    }

    /** A transfer reached our own bank account and an admin saw it on the statement. */
    public function markReceived(WalletTopup $topup, CarbonInterface $receivedOn, string $bankReference): WalletTopup
    {
        if (! $topup->needsManualConfirmation() || $topup->status === WalletTopup::PAID) {
            throw new PromotionCheckoutException('wallet_transfer_closed');
        }

        return $this->complete($topup, [], $receivedOn, $bankReference);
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

    /** Closes a pro forma or an open card page. A payment that already went through is kept. */
    public function cancelTopup(WalletTopup $topup): void
    {
        if ($topup->status !== WalletTopup::PENDING) {
            return;
        }

        try {
            if ($topup->isBankTransfer() && $topup->stripe_payment_intent_id) {
                $this->gateway->cancelIntent($topup->stripe_payment_intent_id);
            } elseif ($topup->stripe_checkout_session_id) {
                $this->gateway->expireSession($topup->stripe_checkout_session_id);
            }
        } catch (\Throwable $exception) {
            report($exception);
        }

        WalletTopup::query()
            ->whereKey($topup->id)
            ->where('status', WalletTopup::PENDING)
            ->update(['status' => WalletTopup::CANCELED]);
        $topup->refresh();
    }

    /**
     * Before an account is deleted: finishes what was already paid and closes the rest.
     */
    public function settleOpen(User $user): void
    {
        $open = WalletTopup::query()->where('user_id', $user->id)->where('status', WalletTopup::PENDING)->get();

        foreach ($open as $topup) {
            try {
                if ($topup->stripe_checkout_session_id) {
                    $this->confirm($topup->stripe_checkout_session_id);
                } elseif ($topup->stripe_payment_intent_id) {
                    $this->confirmIntent($topup->stripe_payment_intent_id);
                }
            } catch (InvalidRequestException $exception) {
                // Stripe doesn't know this payment, for example one from test mode. Nothing was paid.
                report($exception);
            }

            $this->cancelTopup($topup->refresh());
        }
    }

    /**
     * A canceled top-up of a deleted account keeps the name and address for a while,
     * because a late payment still needs an invoice. After that nothing needs them.
     */
    public function forgetUnpaidOfDeletedAccounts(): int
    {
        return WalletTopup::query()
            ->where('status', '!=', WalletTopup::PAID)
            ->whereNull('invoice_id')
            ->where('updated_at', '<', now()->subDays(self::CHECK_DAYS))
            ->whereHas('user', fn ($user) => $user->whereNotNull('account_deleted_at'))
            ->delete();
    }

    /** Used when the VAT rate changes, because the old amounts would be wrong on the invoice. */
    public function cancelAllOpen(): int
    {
        $open = WalletTopup::query()->where('status', WalletTopup::PENDING)->get();
        $open->each(fn (WalletTopup $topup) => $this->cancelTopup($topup));

        return $open->count();
    }

    /** Also closes pro formas with another VAT rate, for the day when VAT starts by itself. */
    public function cancelExpiredProformas(): int
    {
        $rate = CompanySetting::current()->rate();
        $expired = WalletTopup::query()
            ->where('payment_method', WalletTopup::BANK_TRANSFER)
            ->where('status', WalletTopup::PENDING)
            ->where(fn ($query) => $query->where('expires_at', '<', now())->orWhere('vat_rate', '!=', $rate))
            ->get();
        $expired->each(fn (WalletTopup $topup) => $this->cancelTopup($topup));

        return $expired->count();
    }

    public function sendInvoice(Invoice $invoice): void
    {
        $this->emailInvoice($invoice);
    }

    /** @return array{name: string, address: string} */
    public function savedBilling(User $user): array
    {
        $profile = $user->isCompany() ? null : BillingProfile::query()->where('user_id', $user->id)->first();

        return [
            'name' => (string) ($profile?->customer_name ?: $user->name),
            'address' => (string) $profile?->address,
        ];
    }

    /**
     * @param  array{name?: mixed, address?: mixed}  $billing
     * @return array<string, ?string>
     */
    private function check(User $user, int $netCents, string $method, array $billing, bool $startNow): array
    {
        if (! config('services.stripe.secret')) {
            throw new PromotionCheckoutException('boost_not_configured');
        }

        if (! ActingProfile::canUseWallet($user)) {
            throw new PromotionCheckoutException('wallet_staff');
        }

        if ($netCents < WalletAmounts::minimum($user) || $netCents > WalletAmounts::MAX_CENTS) {
            throw new PromotionCheckoutException('wallet_amount');
        }

        if (! CompanySetting::current()->accepts($method)) {
            throw new PromotionCheckoutException('wallet_seller_incomplete');
        }

        $details = $this->billing($user, $billing);

        if ($details['customer_type'] === 'b2c' && ! $startNow) {
            throw new PromotionCheckoutException('wallet_start_consent');
        }

        return $details;
    }

    /** @param  array<string, ?string>  $billing */
    private function open(User $user, int $netCents, string $method, array $billing, bool $startNow): WalletTopup
    {
        $settings = CompanySetting::current();
        $quote = $settings->quote($netCents);

        $topup = WalletTopup::query()->create([
            'user_id' => $user->id,
            'net_cents' => $quote['net'],
            'vat_rate' => $quote['rate'],
            'vat_cents' => $quote['vat'],
            'gross_cents' => $quote['gross'],
            'status' => WalletTopup::PENDING,
            'payment_method' => $method,
            'seller' => $settings->seller(),
            'start_consent_at' => $billing['customer_type'] === 'b2c' && $startNow ? now() : null,
            ...$billing,
        ]);
        $topup->update(['order_number' => 'W'.str_pad((string) $topup->id, 9, '0', STR_PAD_LEFT)]);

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

        return $topup;
    }

    /** @param  array<string, mixed>  $remote */
    private function complete(WalletTopup $existing, array $remote, ?CarbonInterface $receivedOn = null, ?string $bankReference = null): ?WalletTopup
    {
        $invoice = null;

        $topup = DB::transaction(function () use ($existing, $remote, $receivedOn, $bankReference, &$invoice) {
            $topup = WalletTopup::query()->whereKey($existing->id)->lockForUpdate()->first();

            if (! $topup || $topup->status === WalletTopup::PAID) {
                return $topup;
            }

            $settings = CompanySetting::current();
            $user = User::query()->whereKey($topup->user_id)->lockForUpdate()->first();
            $today = now('Europe/Sofia')->toDateString();

            if ($settings->rate() !== (int) $topup->vat_rate) {
                $this->matchVatRate($topup, $settings->rate());
            }

            $invoice = Invoice::query()->create([
                'user_id' => $topup->user_id,
                'number' => $this->numbers->next(),
                'order_number' => $topup->order_number,
                'issue_date' => $today,
                'tax_event_date' => $receivedOn?->toDateString() ?? $today,
                'issued_at' => now(),
                'currency' => 'EUR',
                'net_cents' => $topup->net_cents,
                'vat_rate' => $topup->vat_rate,
                'vat_cents' => $topup->vat_cents,
                'gross_cents' => $topup->gross_cents,
                'seller' => $settings->seller(),
                'payment_method' => $topup->isBankTransfer() ? Invoice::BANK_TRANSFER : Invoice::CARD,
                'customer_type' => $topup->customer_type,
                'customer_name' => $topup->customer_name,
                'customer_eik' => $topup->customer_eik,
                'customer_vat_number' => $topup->customer_vat_number,
                'customer_mol' => $topup->customer_mol,
                'customer_address' => $topup->customer_address,
                'customer_country' => $topup->customer_country,
                // A payment can still arrive after the person deleted the account.
                'customer_email' => (string) $user->email,
                'stripe_checkout_session_id' => $topup->stripe_checkout_session_id,
                'stripe_payment_intent_id' => $remote['payment_intent'] ?? null,
                'stripe_charge_id' => $remote['charge_id'] ?? null,
                'stripe_balance_transaction_id' => $remote['balance_transaction_id'] ?? null,
                'stripe_fee_cents' => $remote['fee_cents'] ?? null,
                'stripe_net_cents' => $remote['net_cents'] ?? null,
                'bank_reference' => $bankReference,
                'is_sample' => false,
                'is_test' => CompanySetting::testMode(),
            ]);

            $this->ledger->credit($user, (int) $topup->net_cents, WalletTransaction::TOPUP, 'Попълване на баланс', [
                'invoice_id' => $invoice->id,
            ]);

            $topup->forceFill([
                'status' => WalletTopup::PAID,
                'invoice_id' => $invoice->id,
            ])->save();

            return $topup;
        });

        if ($invoice) {
            $this->emailInvoice($invoice);
            $this->turnover->warn();
        }

        return $topup?->fresh(['invoice', 'user']);
    }

    /**
     * VAT was switched while the customer was paying. The paid amount can't change any more,
     * so the VAT is taken out of it and an admin gets a message.
     */
    private function matchVatRate(WalletTopup $topup, int $rate): void
    {
        $gross = (int) $topup->gross_cents;
        $net = (int) round($gross * 100 / (100 + $rate));
        $topup->forceFill([
            'net_cents' => $net,
            'vat_rate' => $rate,
            'vat_cents' => $gross - $net,
        ])->save();

        StripeAlert::notify(
            'vat_rate_changed',
            'topup-'.$topup->id,
            'ДДС ставката се смени, докато клиентът плащаше поръчка '.$topup->order_number.'. ДДС е изваден от платените '.Money::euros($gross).' и в баланса влязоха '.Money::euros($net).'.',
            (int) $topup->user_id,
        );
    }

    /**
     * @param  array{name?: mixed, address?: mixed}  $input
     * @return array{customer_type: string, customer_name: string, customer_eik: ?string, customer_vat_number: ?string, customer_mol: ?string, customer_address: ?string, customer_country: string}
     */
    private function billing(User $user, array $input): array
    {
        $user->loadMissing('company');
        $company = $user->company;

        if ($user->account_type !== AccountType::Company) {
            $saved = $this->savedBilling($user);
            $name = $this->line($input['name'] ?? $saved['name']);
            $address = $this->line($input['address'] ?? $saved['address']);

            // Чл. 114 ЗДДС wants the name and address of the buyer, also for a private person.
            if (mb_strlen($name) < 5 || ! str_contains($name, ' ') || mb_strlen($address) < 5) {
                throw new PromotionCheckoutException('wallet_billing_private');
            }

            return [
                'customer_type' => 'b2c',
                'customer_name' => $name,
                'customer_eik' => null,
                'customer_vat_number' => null,
                'customer_mol' => null,
                'customer_address' => $address,
                'customer_country' => 'BG',
            ];
        }

        $name = trim((string) $company?->name);
        $eik = preg_replace('/\D/', '', (string) $company?->eik) ?? '';
        $address = trim((string) $company?->address);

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

    private function line(mixed $value): string
    {
        return is_string($value) ? mb_substr(trim((string) preg_replace('/\s+/u', ' ', $value)), 0, 190) : '';
    }

    private function emailInvoice(Invoice $invoice): void
    {
        try {
            $locale = $invoice->user?->preferredLocale() ?? 'bg';

            Mail::to($invoice->customer_email)->locale($locale)->send(new FiscalDocumentMail(
                $this->documents->invoicePdf($invoice),
                $this->documents->invoiceName($invoice),
                __('messages.wallet_invoice_subject', ['number' => $invoice->number], $locale),
                $invoice->customer_type === 'b2c' ? route('payments.withdraw', $invoice) : null,
                $invoice->withdrawalDeadline()->format('d.m.Y'),
            ));
            $invoice->forceFill(['mail_failed_at' => null])->save();
        } catch (\Throwable $exception) {
            report($exception);
            $invoice->forceFill(['mail_failed_at' => now()])->save();
        }
    }

    private function emailProforma(WalletTopup $topup): void
    {
        try {
            $topup->loadMissing('user');
            Mail::to($topup->user)->send(new ProformaMail($topup, $this->documents->proformaPdf($topup)));
        } catch (\Throwable $exception) {
            // The customer also sees the pro forma on the page and can download it there.
            report($exception);
        }
    }
}

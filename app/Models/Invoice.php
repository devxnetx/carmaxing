<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

class Invoice extends Model
{
    public const CARD = 'STRIPE_CARD';

    public const BANK_TRANSFER = 'BANK_TRANSFER';

    protected $fillable = [
        'user_id',
        'number',
        'order_number',
        'issue_date',
        'tax_event_date',
        'issued_at',
        'currency',
        'net_cents',
        'vat_rate',
        'vat_cents',
        'gross_cents',
        'seller',
        'refunded_gross_cents',
        'payment_method',
        'customer_type',
        'customer_name',
        'customer_eik',
        'customer_vat_number',
        'customer_mol',
        'customer_address',
        'customer_country',
        'customer_email',
        'stripe_checkout_session_id',
        'stripe_payment_intent_id',
        'stripe_charge_id',
        'stripe_balance_transaction_id',
        'stripe_fee_cents',
        'stripe_net_cents',
        'stripe_payout_id',
        'bank_reference',
        'is_sample',
        'is_test',
    ];

    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
            'tax_event_date' => 'date',
            'issued_at' => 'datetime',
            'is_sample' => 'boolean',
            'is_test' => 'boolean',
            'seller' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(WalletRefund::class);
    }

    public function topup(): HasOne
    {
        return $this->hasOne(WalletTopup::class);
    }

    public function isBankTransfer(): bool
    {
        return $this->payment_method === self::BANK_TRANSFER;
    }

    public function transactionReference(): string
    {
        return (string) ($this->stripe_charge_id ?: $this->stripe_payment_intent_id ?: $this->bank_reference);
    }

    public function remainingGrossCents(): int
    {
        return max(0, (int) $this->gross_cents - (int) $this->refunded_gross_cents);
    }

    /** Last moment a private person can withdraw: the end of the 14th day after the purchase. */
    public function withdrawalDeadline(): Carbon
    {
        return $this->issued_at->copy()->timezone('Europe/Sofia')
            ->addDays((int) config('invoicing.withdrawal_days'))
            ->endOfDay();
    }

    public function inWithdrawalPeriod(): bool
    {
        return $this->customer_type === 'b2c' && ! $this->is_sample && now()->lte($this->withdrawalDeadline());
    }

    /** Annex 18a to Наредба Н-18: shop, order, transaction, date, time, total. */
    public function qrPayload(): string
    {
        $issued = $this->issued_at->copy()->timezone('Europe/Sofia');

        return implode('*', [
            (string) ($this->seller['eshop'] ?? ''),
            (string) $this->order_number,
            $this->transactionReference(),
            $issued->format('Y-m-d'),
            $issued->format('H:i:s'),
            Money::amount($this->gross_cents),
        ]);
    }
}

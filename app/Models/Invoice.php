<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    protected $fillable = [
        'user_id',
        'number',
        'issue_date',
        'tax_event_date',
        'issued_at',
        'currency',
        'net_cents',
        'vat_rate',
        'vat_cents',
        'gross_cents',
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
        'is_sample',
    ];

    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
            'tax_event_date' => 'date',
            'issued_at' => 'datetime',
            'is_sample' => 'boolean',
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

    public function qrPayload(CompanySetting $settings): string
    {
        return implode('*', [
            (string) $settings->nra_eshop_number,
            $this->number,
            $this->issued_at->timezone('Europe/Sofia')->format('Y-m-d'),
            $this->issued_at->timezone('Europe/Sofia')->format('H:i:s'),
            Money::amount($this->gross_cents),
        ]);
    }
}

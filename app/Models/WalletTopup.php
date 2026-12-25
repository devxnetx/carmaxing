<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WalletTopup extends Model
{
    public const CARD = 'card';

    public const BANK_TRANSFER = 'bank_transfer';

    public const PENDING = 'pending';

    public const PAID = 'paid';

    public const CANCELED = 'canceled';

    protected $fillable = [
        'user_id',
        'net_cents',
        'vat_rate',
        'vat_cents',
        'gross_cents',
        'status',
        'payment_method',
        'order_number',
        'proforma_number',
        'bank_details',
        'seller',
        'expires_at',
        'start_consent_at',
        'stripe_payment_intent_id',
        'stripe_checkout_session_id',
        'invoice_id',
        'customer_type',
        'customer_name',
        'customer_eik',
        'customer_vat_number',
        'customer_mol',
        'customer_address',
        'customer_country',
    ];

    protected function casts(): array
    {
        return [
            'bank_details' => 'array',
            'seller' => 'array',
            'expires_at' => 'datetime',
            'start_consent_at' => 'datetime',
        ];
    }

    public function isBankTransfer(): bool
    {
        return $this->payment_method === self::BANK_TRANSFER;
    }

    public function isOpenProforma(): bool
    {
        return $this->isBankTransfer() && $this->status === self::PENDING && $this->proforma_number !== null;
    }

    /** The money goes to our own bank account, so a person has to confirm that it arrived. */
    public function needsManualConfirmation(): bool
    {
        return $this->isBankTransfer() && $this->stripe_payment_intent_id === null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WalletTopup extends Model
{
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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}

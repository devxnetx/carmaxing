<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreditNote extends Model
{
    protected $fillable = [
        'invoice_id',
        'user_id',
        'number',
        'issue_date',
        'issued_at',
        'net_cents',
        'vat_rate',
        'vat_cents',
        'gross_cents',
        'seller',
        'reason',
        'stripe_refund_id',
        'stripe_charge_id',
        'bank_reference',
        'is_test',
    ];

    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
            'issued_at' => 'datetime',
            'seller' => 'array',
            'is_test' => 'boolean',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

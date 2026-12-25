<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StripePayout extends Model
{
    protected $fillable = [
        'stripe_payout_id',
        'gross_cents',
        'fee_cents',
        'net_cents',
        'currency',
        'paid_at',
        'is_test',
    ];

    protected function casts(): array
    {
        return [
            'paid_at' => 'datetime',
            'is_test' => 'boolean',
        ];
    }
}

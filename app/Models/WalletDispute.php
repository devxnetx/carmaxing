<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WalletDispute extends Model
{
    public const OPEN = 'open';

    public const WON = 'won';

    public const LOST = 'lost';

    protected $fillable = [
        'stripe_dispute_id',
        'user_id',
        'invoice_id',
        'amount_cents',
        'status',
        'stripe_charge_id',
        'stripe_payment_intent_id',
    ];
}

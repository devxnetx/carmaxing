<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WalletRefund extends Model
{
    public const ADMIN = 'admin';

    public const WITHDRAWAL = 'withdrawal';

    /** A person asked for it and an admin has to send the money. */
    public const REQUESTED = 'requested';

    public const PROCESSING = 'processing';

    public const DONE = 'done';

    public const FAILED = 'failed';

    public const OPEN = [self::REQUESTED, self::PROCESSING];

    protected $fillable = [
        'invoice_id',
        'user_id',
        'gross_cents',
        'hold_cents',
        'source',
        'status',
        'reason',
        'stripe_refund_id',
        'bank_reference',
        'credit_note_id',
        'admin_id',
        'error',
        'attempts',
        'done_at',
    ];

    protected function casts(): array
    {
        return [
            'done_at' => 'datetime',
        ];
    }

    /** Stripe did not answer, so nobody knows yet if the money left. Asking again is safe. */
    public function canRetry(): bool
    {
        return $this->status === self::REQUESTED || ($this->status === self::PROCESSING && $this->error !== null);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public function creditNote(): BelongsTo
    {
        return $this->belongsTo(CreditNote::class);
    }
}

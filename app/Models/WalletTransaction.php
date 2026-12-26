<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WalletTransaction extends Model
{
    public const CREDIT = 'credit';

    public const DEBIT = 'debit';

    public const TOPUP = 'topup';

    public const REFUND = 'refund';

    public const BOOST = 'boost';

    public const BANNER = 'banner';

    public const AUCTION_RENEWAL = 'auction_renewal';

    public const BUMP = 'bump';

    public const LISTING_RENEWAL = 'listing_renewal';

    /** What was left in the balance when the person deleted the account. */
    public const ACCOUNT_DELETED = 'account_deleted';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'direction',
        'amount_cents',
        'balance_after_cents',
        'reason',
        'description',
        'invoice_id',
        'credit_note_id',
        'listing_id',
        'listing_promotion_id',
        'ad_campaign_id',
        'is_test',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'is_test' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(ListingPromotion::class, 'listing_promotion_id');
    }
}

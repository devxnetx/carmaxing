<?php

namespace App\Models;

use App\Support\AdSpot;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class AdCampaign extends Model
{
    public const PENDING = 'pending';

    public const REVIEW = 'review';

    public const ACTIVE = 'active';

    public const REFUSED = 'refused';

    public const CANCELED = 'canceled';

    public const AFFILIATE = 'affiliate';

    public const IMPRESSIONS = 'impressions';

    protected $fillable = [
        'user_id',
        'name',
        'provider',
        'spot',
        'tracking_type',
        'link',
        'desktop_image_path',
        'mobile_image_path',
        'starts_at',
        'ends_at',
        'impression_limit',
        'impressions_served',
        'clicks',
        'priority',
        'price_cents',
        'currency',
        'status',
        'is_paused',
        'stripe_checkout_session_id',
        'stripe_payment_intent_id',
        'invoice_number',
        'issued_at',
        'refusal_reason',
        'reviewed_at',
        'reviewed_by',
    ];

    protected function casts(): array
    {
        return [
            'spot' => AdSpot::class,
            'pending_spot' => AdSpot::class,
            'change_requested_at' => 'datetime',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'issued_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'impression_limit' => 'integer',
            'impressions_served' => 'integer',
            'clicks' => 'integer',
            'priority' => 'integer',
            'price_cents' => 'integer',
            'is_paused' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isImpression(): bool
    {
        return $this->tracking_type === self::IMPRESSIONS;
    }

    /** A new link, picture or spot waits for review while the approved banner keeps running. */
    public function hasWaitingChange(): bool
    {
        return $this->status === self::ACTIVE && $this->change_requested_at !== null;
    }

    /** The link in the edit form: the waiting one, if there is one. */
    public function shownLink(): string
    {
        return (string) ($this->pending_link ?? $this->link);
    }

    public function shownSpot(): AdSpot
    {
        return $this->pending_spot ?? $this->spot;
    }

    /** The pictures a reviewer has to look at. @return array<string, string> label => address */
    public function reviewPictures(): array
    {
        $waiting = $this->hasWaitingChange();
        $paths = array_filter([
            __('ads.desktop_image') => $waiting ? $this->pending_desktop_image_path : $this->desktop_image_path,
            __('ads.mobile_image') => $waiting ? $this->pending_mobile_image_path : $this->mobile_image_path,
        ]);

        return array_map(fn (string $path) => Storage::disk('public')->url($path), $paths);
    }

    /** All the views that were paid for have been shown. */
    public function isUsedUp(): bool
    {
        return $this->isImpression() && (int) $this->impressions_served >= (int) $this->impression_limit;
    }

    /** The part of the price for views that were not shown. */
    public function unusedCents(): int
    {
        $price = (int) $this->price_cents;
        $limit = (int) $this->impression_limit;

        if (! $this->isImpression() || $limit < 1) {
            return $price;
        }

        return intdiv($price * max(0, $limit - (int) $this->impressions_served), $limit);
    }

    public function clickRate(): ?float
    {
        $impressions = (int) $this->impressions_served;

        if ($impressions < 1) {
            return null;
        }

        return round(((int) $this->clicks) / $impressions * 100, 1);
    }

    public function isPaid(): bool
    {
        return $this->status === self::ACTIVE && $this->price_cents !== null;
    }

    public function acceptsClick(): bool
    {
        if ($this->status !== self::ACTIVE || $this->is_paused) {
            return false;
        }

        $now = now();

        if ($this->isImpression()) {
            return (int) $this->impressions_served < (int) $this->impression_limit
                && ($this->starts_at === null || $this->starts_at <= $now)
                && ($this->ends_at === null || $this->ends_at > $now);
        }

        return $this->starts_at !== null
            && $this->ends_at !== null
            && $this->starts_at <= $now
            && $this->ends_at > $now;
    }

    public function priceLabel(): string
    {
        return number_format(($this->price_cents ?? 0) / 100, 2).' '.($this->currency ?: 'EUR');
    }

    public function imageUrl(bool $mobile): ?string
    {
        $path = $mobile ? $this->mobile_image_path : $this->desktop_image_path;

        return $path ? Storage::disk('public')->url($path) : null;
    }

    public function servesOnMobile(): bool
    {
        return $this->mobile_image_path !== null && $this->mobile_image_path !== '';
    }
}

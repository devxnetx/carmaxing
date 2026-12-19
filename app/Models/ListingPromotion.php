<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ListingPromotion extends Model
{
    public const PENDING = 'pending';

    public const ACTIVE = 'active';

    public const CANCELED = 'canceled';

    protected $fillable = [
        'listing_id',
        'promotion_plan_id',
        'user_id',
        'plan_name',
        'plan_description',
        'price_cents',
        'currency',
        'duration_days',
        'border_color',
        'priority',
        'status',
        'starts_at',
        'ends_at',
        'stripe_checkout_session_id',
        'stripe_payment_intent_id',
        'invoice_number',
        'issued_at',
    ];

    protected function casts(): array
    {
        return [
            'price_cents' => 'integer',
            'duration_days' => 'integer',
            'priority' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'issued_at' => 'datetime',
        ];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(PromotionPlan::class, 'promotion_plan_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query
            ->where('status', self::ACTIVE)
            ->where('ends_at', '>', now());
    }

    public function priceLabel(): string
    {
        return number_format($this->price_cents / 100, 2).' '.($this->currency ?: 'EUR');
    }

    public function paymentState(): string
    {
        if ($this->status === self::ACTIVE && $this->ends_at?->isFuture()) {
            return 'active';
        }

        if ($this->status === self::ACTIVE) {
            return 'expired';
        }

        return (string) $this->status;
    }

    public function isPaid(): bool
    {
        return $this->status === self::ACTIVE;
    }

    public function paymentStatusLabel(): string
    {
        return match (true) {
            $this->status === self::PENDING => __('admin.sales_status_pending'),
            $this->status === self::CANCELED => __('admin.sales_status_canceled'),
            $this->isPaid() && $this->ends_at?->isFuture() => __('admin.sales_status_paid'),
            $this->isPaid() => __('admin.sales_status_expired'),
            default => (string) $this->status,
        };
    }

    public function adminPaymentUrl(int $perPage = 20): string
    {
        $newer = static::query()->where('id', '>', $this->id)->count();
        $page = intdiv($newer, max(1, $perPage)) + 1;

        return route('admin.payments.index', $page > 1 ? ['page' => $page] : []).'#payment-'.$this->id;
    }

    public function timeLeftLabel(): string
    {
        if (! $this->ends_at || $this->ends_at->isPast()) {
            return __('admin.time_left_minutes', ['minutes' => 0]);
        }

        $seconds = $this->ends_at->getTimestamp() - now()->getTimestamp();
        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        if ($days > 0) {
            return __('admin.time_left_days', ['days' => $days, 'hours' => $hours]);
        }

        if ($hours > 0) {
            return __('admin.time_left_hours', ['hours' => $hours, 'minutes' => $minutes]);
        }

        return __('admin.time_left_minutes', ['minutes' => max(1, $minutes)]);
    }

    public function safeBorderColor(): ?string
    {
        return is_string($this->border_color) && preg_match('/^#[0-9A-Fa-f]{6}$/', $this->border_color)
            ? $this->border_color
            : null;
    }
}

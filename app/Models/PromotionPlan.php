<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PromotionPlan extends Model
{
    protected $fillable = [
        'name',
        'description',
        'price_cents',
        'currency',
        'duration_days',
        'border_color',
        'priority',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price_cents' => 'integer',
            'duration_days' => 'integer',
            'priority' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function promotions(): HasMany
    {
        return $this->hasMany(ListingPromotion::class);
    }

    public function priceLabel(): string
    {
        return number_format($this->price_cents / 100, 2).' EUR';
    }

    public function priceEuros(): string
    {
        return number_format($this->price_cents / 100, 2, '.', '');
    }

    public function safeBorderColor(): ?string
    {
        return is_string($this->border_color) && preg_match('/^#[0-9A-Fa-f]{6}$/', $this->border_color)
            ? $this->border_color
            : null;
    }
}

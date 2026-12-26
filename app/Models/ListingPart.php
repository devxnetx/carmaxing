<?php

namespace App\Models;

use App\Support\CarParts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A part that a car for parts has, or had before it was sold. */
class ListingPart extends Model
{
    protected $fillable = ['part', 'price', 'sold_at'];

    protected function casts(): array
    {
        return ['price' => 'integer', 'sold_at' => 'datetime'];
    }

    /** @return BelongsTo<Listing, $this> */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    public function scopeAvailable(Builder $query): Builder
    {
        return $query->whereNull('sold_at');
    }

    public function isSold(): bool
    {
        return $this->sold_at !== null;
    }

    public function name(): string
    {
        return CarParts::name($this->part);
    }

    public function priceLabel(): string
    {
        return $this->price ? number_format($this->price).' '.__('messages.eur') : __('messages.pricing_negotiable');
    }
}

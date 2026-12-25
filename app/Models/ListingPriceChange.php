<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ListingPriceChange extends Model
{
    public $timestamps = false;

    protected $fillable = ['listing_id', 'old_price', 'new_price', 'created_at'];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'old_price' => 'integer',
            'new_price' => 'integer',
        ];
    }

    /** The price to compare with after a save, or null when there is no fixed price yet. */
    public static function priceBefore(Listing $listing): ?int
    {
        return $listing->exists && ! $listing->isAuction() && ! $listing->showsNegotiablePrice()
            ? (int) $listing->price
            : null;
    }

    public static function record(Listing $listing, ?int $before): void
    {
        $after = self::priceBefore($listing);

        if ($before === null || $after === null || $before === $after) {
            return;
        }

        self::query()->create([
            'listing_id' => $listing->id,
            'old_price' => $before,
            'new_price' => $after,
        ]);
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }
}

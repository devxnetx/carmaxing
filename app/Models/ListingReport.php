<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

class ListingReport extends Model
{
    protected $fillable = [
        'listing_id',
        'user_id',
        'reason',
        'details',
        'status',
        'reviewed_by',
        'reviewed_at',
        'admin_notes',
    ];

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
        ];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    /**
     * One report per person per ad. Guests are remembered by IP for a year.
     */
    public static function fileOnce(Listing $listing, ?int $userId, ?string $ip, string $reason, ?string $details): bool
    {
        if ($userId !== null) {
            $already = static::query()
                ->where('listing_id', $listing->id)
                ->where('user_id', $userId)
                ->exists();

            if ($already) {
                return false;
            }
        } elseif ($ip) {
            $key = 'listing-report:'.$listing->id.':'.sha1($ip);
            if (! Cache::add($key, 1, now()->addYear())) {
                return false;
            }
        }

        static::query()->create([
            'listing_id' => $listing->id,
            'user_id' => $userId,
            'reason' => $reason,
            'details' => $details,
        ]);

        return true;
    }
}

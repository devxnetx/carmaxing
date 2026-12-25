<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BidCarsImportRun extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_RUNNING = 'running';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'status',
        'filters',
        'pages_per_brand',
        'per_page',
        'total_fetched',
        'created_count',
        'updated_count',
        'failed_count',
        'errors',
        'started_at',
        'completed_at',
        'stale_alerted_at',
    ];

    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'errors' => 'array',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'stale_alerted_at' => 'datetime',
        ];
    }

    public function lots(): HasMany
    {
        return $this->hasMany(AuctionLot::class, 'bid_cars_import_run_id');
    }

    /** The last good import, when it is too long ago. Null while imports run, or if none ever did. */
    public static function overdue(): ?self
    {
        $last = self::query()
            ->where('status', self::STATUS_COMPLETED)
            ->orderByDesc('completed_at')
            ->first();

        $limit = now()->subHours((int) config('us_auctions.alert_after_hours'));

        return $last?->completed_at?->lt($limit) ? $last : null;
    }

    public function isFinished(): bool
    {
        return in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_FAILED], true);
    }
}

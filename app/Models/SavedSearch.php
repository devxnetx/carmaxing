<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SavedSearch extends Model
{
    protected $fillable = [
        'user_id',
        'name',
        'filters',
        'alert_enabled',
        'last_notified_at',
        'last_match_count',
        'auction_noted_on',
        'alerts_checked_at',
    ];

    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'alert_enabled' => 'boolean',
            'last_notified_at' => 'datetime',
            'auction_noted_on' => 'date',
            'alerts_checked_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Cars that are online before this moment are not news for the buyer.
        static::creating(function (SavedSearch $search) {
            $search->alerts_checked_at ??= now();
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

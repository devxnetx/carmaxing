<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'name',
        'occurred_on',
        'listing_id',
        'user_id',
        'source',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'occurred_on' => 'date',
            'created_at' => 'datetime',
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
}

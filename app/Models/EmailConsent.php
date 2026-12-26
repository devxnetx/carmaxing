<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One row for every time a person switched a kind of email on or off. */
class EmailConsent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'kind', 'granted', 'source'];

    protected function casts(): array
    {
        return ['granted' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

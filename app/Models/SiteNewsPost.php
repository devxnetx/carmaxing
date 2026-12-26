<?php

namespace App\Models;

use App\Services\SiteNewsService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SiteNewsPost extends Model
{
    protected $fillable = [
        'title',
        'body',
        'recipient_target',
        'sent_by_user_id',
        'sent_at',
        'recipient_count',
    ];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
        ];
    }

    public function isImportant(): bool
    {
        return $this->recipient_target === SiteNewsService::TARGET_IMPORTANT;
    }

    public function sentBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by_user_id');
    }
}

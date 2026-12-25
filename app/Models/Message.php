<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Message extends Model
{
    protected $fillable = [
        'conversation_id',
        'user_id',
        'body',
    ];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(MessageAttachment::class);
    }

    public function preview(): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', (string) $this->body) ?? '');

        if ($text !== '') {
            return Str::limit($text, 80);
        }

        return match ($this->attachments->first()?->kind) {
            'video' => __('messages.chat_preview_video'),
            'image' => __('messages.chat_preview_photo'),
            default => '',
        };
    }
}

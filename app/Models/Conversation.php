<?php

namespace App\Models;

use App\Enums\ListingStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Conversation extends Model
{
    protected $fillable = [
        'listing_id',
        'buyer_id',
        'seller_id',
        'closed_at',
        'closed_reason',
        'last_message_at',
    ];

    protected function casts(): array
    {
        return [
            'closed_at' => 'datetime',
            'last_message_at' => 'datetime',
        ];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class)->latestOfMany();
    }

    public function participants(): HasMany
    {
        return $this->hasMany(ConversationParticipant::class);
    }

    public function includes(User $user): bool
    {
        return (int) $this->buyer_id === (int) $user->id || (int) $this->seller_id === (int) $user->id;
    }

    public function otherUser(User $user): User
    {
        if ((int) $this->buyer_id === (int) $user->id) {
            return $this->seller;
        }

        return $this->buyer;
    }

    public function isClosed(): bool
    {
        $this->loadMissing('listing');

        return $this->closed_at !== null || $this->listing?->status === ListingStatus::Sold;
    }
}

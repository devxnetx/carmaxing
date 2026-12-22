<?php

namespace App\Services;

use App\Enums\ListingStatus;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Listing;
use App\Models\Message;
use App\Models\User;
use App\Support\AppApi\PublicUrl;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ListingChat
{
    public const SOLD_PLACEHOLDER = 'Обявата вече е продадена.';

    /** @var array<string, string> */
    public const PROMPTS = [
        'interest' => 'Интересувам се от тази обява.',
        'available' => 'Още ли е налична?',
        'price' => 'Каква е последната цена?',
    ];

    public function unreadCount(User $user): int
    {
        return Message::query()
            ->where('user_id', '!=', $user->id)
            ->whereHas('conversation', function ($query) use ($user) {
                $query->where('buyer_id', $user->id)->orWhere('seller_id', $user->id);
            })
            ->whereRaw(
                'messages.id > coalesce((select last_read_message_id from conversation_participants where conversation_id = messages.conversation_id and user_id = ?), 0)',
                [$user->id],
            )
            ->count();
    }

    /**
     * @param  array<int, UploadedFile>  $files
     */
    public function start(User $buyer, Listing $listing, string $body, array $files = []): Conversation
    {
        abort_unless($listing->status === ListingStatus::Published, 404);
        abort_if((int) $listing->user_id === (int) $buyer->id, 403);

        if ($listing->status === ListingStatus::Sold) {
            throw ValidationException::withMessages(['body' => self::SOLD_PLACEHOLDER]);
        }

        return DB::transaction(function () use ($buyer, $listing, $body, $files) {
            $conversation = Conversation::query()->firstOrCreate(
                ['listing_id' => $listing->id, 'buyer_id' => $buyer->id],
                ['seller_id' => $listing->user_id],
            );

            if ($conversation->wasRecentlyCreated) {
                $conversation->participants()->createMany([
                    ['user_id' => $buyer->id],
                    ['user_id' => $listing->user_id],
                ]);
            }

            $this->write($buyer, $conversation, $body, $files);

            return $conversation;
        });
    }

    /**
     * @param  array<int, UploadedFile>  $files
     */
    public function reply(User $user, Conversation $conversation, string $body, array $files = []): Message
    {
        abort_unless($conversation->includes($user), 403);

        return DB::transaction(function () use ($user, $conversation, $body, $files) {
            return $this->write($user, $conversation, $body, $files);
        });
    }

    public function closeForListing(Listing $listing): void
    {
        Conversation::query()
            ->where('listing_id', $listing->id)
            ->whereNull('closed_at')
            ->update(['closed_at' => now()]);
    }

    public function markRead(User $user, Conversation $conversation, ?int $messageId): void
    {
        if (! $messageId || ! $conversation->includes($user)) {
            return;
        }

        $participant = ConversationParticipant::query()->firstOrCreate(
            ['conversation_id' => $conversation->id, 'user_id' => $user->id],
        );

        if ($messageId > (int) $participant->last_read_message_id) {
            $participant->update([
                'last_read_message_id' => $messageId,
                'last_read_at' => now(),
            ]);
        }
    }

    public function seenLabel(User $viewer, Conversation $conversation): ?string
    {
        $otherId = (int) $conversation->buyer_id === (int) $viewer->id
            ? (int) $conversation->seller_id
            : (int) $conversation->buyer_id;
        $last = Message::query()
            ->where('conversation_id', $conversation->id)
            ->orderByDesc('id')
            ->first();

        if (! $last || (int) $last->user_id !== (int) $viewer->id) {
            return null;
        }

        $read = ConversationParticipant::query()
            ->where('conversation_id', $conversation->id)
            ->where('user_id', $otherId)
            ->first();

        if (! $read || ! $read->last_read_at || (int) $read->last_read_message_id < (int) $last->id) {
            return null;
        }

        if ($read->last_read_at->lt($last->created_at)) {
            return null;
        }

        return 'Видяно '.$this->ago($read->last_read_at);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function inbox(User $user, ?int $listingId = null): array
    {
        $conversations = Conversation::query()
            ->where(function ($query) use ($user) {
                $query->where('buyer_id', $user->id)->orWhere('seller_id', $user->id);
            })
            ->when($listingId, fn ($query) => $query->where('listing_id', $listingId))
            ->with(['buyer', 'seller', 'listing.images', 'latestMessage.attachments'])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->get();

        return $conversations->map(function (Conversation $conversation) use ($user) {
            $other = $conversation->otherUser($user);
            $latest = $conversation->latestMessage;

            return [
                'id' => $conversation->id,
                'listing_id' => $conversation->listing_id,
                'listing_title' => $conversation->listing?->title,
                'name' => $other->name,
                'preview' => $latest?->preview() ?? '',
                'ago' => $latest?->created_at ? $this->ago($latest->created_at) : '',
                'unread' => $this->isUnread($user, $conversation, $latest),
                'closed' => $conversation->isClosed(),
                'photo_url' => $this->coverUrl($conversation),
            ];
        })->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function thread(User $user, Conversation $conversation): array
    {
        abort_unless($conversation->includes($user), 403);
        $conversation->load(['buyer', 'seller', 'listing.images', 'messages.attachments', 'messages.user']);
        $latestId = $conversation->messages->last()?->id;
        $this->markRead($user, $conversation, $latestId ? (int) $latestId : null);

        return [
            'id' => $conversation->id,
            'listing_id' => $conversation->listing_id,
            'listing_slug' => $conversation->listing?->slug,
            'listing_title' => $conversation->listing?->title,
            'photo_url' => $this->coverUrl($conversation),
            'name' => $conversation->otherUser($user)->name,
            'closed' => $conversation->isClosed(),
            'closed_label' => $conversation->isClosed() ? self::SOLD_PLACEHOLDER : null,
            'seen' => $this->seenLabel($user, $conversation),
            'messages' => $conversation->messages->map(fn (Message $message) => $this->messagePayload($user, $message))->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function messagePayload(User $viewer, Message $message): array
    {
        $message->loadMissing('attachments');

        return [
            'id' => $message->id,
            'mine' => (int) $message->user_id === (int) $viewer->id,
            'body' => $message->body,
            'ago' => $message->created_at ? $this->ago($message->created_at) : '',
            'attachments' => $message->attachments->map(fn ($file) => [
                'url' => PublicUrl::storage(Storage::disk('public')->url($file->path)),
                'kind' => $file->kind,
                'name' => $file->name,
            ])->values()->all(),
        ];
    }

    public static function fileRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! $value instanceof UploadedFile) {
                $fail('Качете снимка.');

                return;
            }

            $extension = strtolower($value->getClientOriginalExtension());
            $mime = strtolower((string) ($value->getMimeType() ?: $value->getClientMimeType()));
            $image = in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)
                && str_starts_with($mime, 'image/')
                && $mime !== 'image/svg+xml';

            if (! $image) {
                $fail('Качете снимка.');

                return;
            }

            if ($value->getSize() > 5 * 1024 * 1024) {
                $fail('Всяка снимка трябва да е до 5 MB.');
            }
        };
    }

    /**
     * @param  array<int, UploadedFile>  $files
     */
    private function write(User $user, Conversation $conversation, string $body, array $files): Message
    {
        $conversation->loadMissing('listing');
        $body = trim($body);

        if ($conversation->isClosed()) {
            throw ValidationException::withMessages(['body' => self::SOLD_PLACEHOLDER]);
        }

        if ($body === '' && $files === []) {
            throw ValidationException::withMessages(['body' => 'Напишете съобщение или прикачете снимка.']);
        }

        $message = $conversation->messages()->create([
            'user_id' => $user->id,
            'body' => $body !== '' ? $body : null,
        ]);

        foreach (array_values($files) as $file) {
            $message->attachments()->create($this->storeFile($conversation, $file));
        }

        $conversation->update(['last_message_at' => $message->created_at]);
        $this->markRead($user, $conversation, $message->id);

        $listing = $conversation->listing;
        if ($listing && $user->id !== $listing->user_id) {
            app(ProductEvents::class)->record(ProductEvents::MESSAGE, $listing->id, $user->id, app(ProductEvents::class)->source());
        }

        return $message->load('attachments');
    }

    /**
     * @return array{path: string, kind: string, mime: string, name: string}
     */
    private function storeFile(Conversation $conversation, UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension()) ?: 'jpg';
        $name = basename(str_replace('\\', '/', $file->getClientOriginalName()));
        $name = trim(mb_substr($name, 0, 120));

        if ($name === '' || $name === '.' || $name === '..') {
            $name = 'snimka.'.$extension;
        }

        return [
            'path' => $file->store('messages/'.$conversation->id, 'public'),
            'kind' => 'image',
            'mime' => strtolower((string) ($file->getMimeType() ?: 'image/jpeg')),
            'name' => $name,
        ];
    }

    private function isUnread(User $user, Conversation $conversation, ?Message $latest): bool
    {
        if (! $latest || (int) $latest->user_id === (int) $user->id) {
            return false;
        }

        $read = ConversationParticipant::query()
            ->where('conversation_id', $conversation->id)
            ->where('user_id', $user->id)
            ->value('last_read_message_id');

        return (int) $latest->id > (int) $read;
    }

    private function coverUrl(Conversation $conversation): ?string
    {
        $image = $conversation->listing?->images->first();

        return $image ? PublicUrl::storage($image->url('thumb')) : null;
    }

    private function ago(\DateTimeInterface $time): string
    {
        $minutes = (int) abs(now()->diffInMinutes($time));

        if ($minutes < 1) {
            return 'сега';
        }

        if ($minutes < 60) {
            return 'преди '.$minutes.' мин';
        }

        return Carbon::parse($time)->timezone('Europe/Sofia')->format('d.m H:i');
    }
}

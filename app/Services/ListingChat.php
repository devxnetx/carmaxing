<?php

namespace App\Services;

use App\Enums\ListingStatus;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Listing;
use App\Models\Message;
use App\Models\User;
use App\Support\ActingProfile;
use App\Support\AppApi\PublicUrl;
use App\Support\CarParts;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ListingChat
{
    public const REASON_SOLD = 'sold';

    public const REASON_USER = 'user';

    public const REASON_BLOCKED = 'blocked';

    public const PROMPTS = ['interest', 'available', 'price'];

    /**
     * The ready questions, in the language of the person who sends them.
     *
     * @return array<string, string>
     */
    public static function prompts(): array
    {
        $prompts = [];

        foreach (self::PROMPTS as $prompt) {
            $prompts[$prompt] = __('messages.chat_prompt_'.$prompt);
        }

        return $prompts;
    }

    /** What a tap on "Ask" next to a part sends. */
    public static function partQuestion(Listing $listing, string $part): string
    {
        return __('messages.chat_prompt_part', [
            'part' => CarParts::nameInText($part),
            'car' => $listing->composeDisplayTitle(),
            'year' => $listing->year,
        ]);
    }

    /**
     * The words of a tapped button.
     *
     * @param  array<string, mixed>  $data
     */
    public static function promptBody(Listing $listing, array $data): string
    {
        if (isset($data['part'])) {
            $part = $listing->parts()->available()->where('part', $data['part'])->first();

            if (! $listing->for_parts || ! $part) {
                throw ValidationException::withMessages(['part' => __('messages.part_gone')]);
            }

            return self::partQuestion($listing, $part->part);
        }

        return isset($data['prompt']) ? self::prompts()[$data['prompt']] : '';
    }

    public function unreadCount(User $user): int
    {
        $company = ActingProfile::company($user);

        if ($company) {
            return $this->unreadFor((int) $company->user_id, fn ($query) => $this->companyScope($query, $user, $company));
        }

        return $this->unreadFor((int) $user->id, function ($query) use ($user) {
            $query->where('buyer_id', $user->id)
                ->orWhere(function ($seller) use ($user) {
                    $seller->where('seller_id', $user->id)
                        ->whereHas('listing', fn ($listing) => $listing->whereNull('company_id'));
                });
        });
    }

    /**
     * @param  array<int, UploadedFile>  $files
     */
    public function start(User $buyer, Listing $listing, string $body, array $files = []): Conversation
    {
        abort_unless($listing->status === ListingStatus::Published && ! $listing->sellerSuspended(), 404);
        abort_if(ActingProfile::belongsToSeller($buyer, $listing), 403);

        if ($listing->status === ListingStatus::Sold) {
            throw ValidationException::withMessages(['body' => __('messages.chat_sold')]);
        }

        if (! $listing->acceptsContact() && ! $listing->chatWith($buyer)) {
            throw ValidationException::withMessages(['body' => __('messages.ad_expired_notice')]);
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
        $speaker = $this->side($user, $conversation);
        abort_unless($speaker, 403);

        return DB::transaction(function () use ($speaker, $conversation, $body, $files) {
            return $this->write($speaker, $conversation, $body, $files);
        });
    }

    public function closeForListing(Listing $listing): void
    {
        Conversation::query()
            ->where('listing_id', $listing->id)
            ->whereNull('closed_at')
            ->update([
                'closed_at' => now(),
                'closed_reason' => self::REASON_SOLD,
            ]);
    }

    public function reopenSoldForListing(Listing $listing): void
    {
        Conversation::query()
            ->where('listing_id', $listing->id)
            ->whereNotNull('closed_at')
            ->where(function ($query) {
                $query->where('closed_reason', self::REASON_SOLD)
                    ->orWhereNull('closed_reason');
            })
            ->update([
                'closed_at' => null,
                'closed_reason' => null,
            ]);
    }

    public function closedLabel(Conversation $conversation): string
    {
        $conversation->loadMissing('listing');

        if (in_array($conversation->closed_reason, [self::REASON_USER, self::REASON_BLOCKED], true)
            && $conversation->listing?->status !== ListingStatus::Sold) {
            return __('messages.chat_closed');
        }

        return __('messages.chat_sold');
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
        $viewer = $this->side($viewer, $conversation) ?? $viewer;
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

        return __('messages.chat_seen', ['time' => $this->ago($read->last_read_at)]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function inbox(User $user, ?int $listingId = null): array
    {
        $company = ActingProfile::company($user);
        $viewer = $user;

        if ($company) {
            $company->loadMissing('user');
            $viewer = $company->user ?? $user;
        }

        $conversations = Conversation::query()
            ->where(function ($query) use ($user, $company) {
                if ($company) {
                    $this->companyScope($query, $user, $company);

                    return;
                }

                $query->where('buyer_id', $user->id)
                    ->orWhere(function ($seller) use ($user) {
                        $seller->where('seller_id', $user->id)
                            ->whereHas('listing', fn ($listing) => $listing->whereNull('company_id'));
                    });
            })
            ->when($listingId, fn ($query) => $query->where('listing_id', $listingId))
            ->with(['buyer', 'seller', 'listing.images', 'latestMessage.attachments'])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->get();

        return $conversations->map(function (Conversation $conversation) use ($viewer) {
            $other = $conversation->otherUser($viewer);
            $latest = $conversation->latestMessage;

            return [
                'id' => $conversation->id,
                'listing_id' => $conversation->listing_id,
                'listing_title' => $conversation->listing?->title,
                'name' => $other->name,
                'preview' => $latest?->preview() ?? '',
                'ago' => $latest?->created_at ? $this->ago($latest->created_at) : '',
                'unread' => $this->isUnread($viewer, $conversation, $latest),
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
        $speaker = $this->side($user, $conversation);
        abort_unless($speaker, 403);
        $conversation->load(['buyer', 'seller', 'listing.images', 'messages.attachments', 'messages.user']);
        $latestId = $conversation->messages->last()?->id;
        $this->markRead($speaker, $conversation, $latestId ? (int) $latestId : null);

        return [
            'id' => $conversation->id,
            'listing_id' => $conversation->listing_id,
            'listing_slug' => $conversation->listing?->slug,
            'listing_title' => $conversation->listing?->title,
            'photo_url' => $this->coverUrl($conversation),
            'name' => $conversation->otherUser($speaker)->name,
            'closed' => $conversation->isClosed(),
            'closed_label' => $conversation->isClosed() ? $this->closedLabel($conversation) : null,
            'seen' => $this->seenLabel($speaker, $conversation),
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
            'mine' => $this->isMine($viewer, $message),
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
                $fail(__('messages.chat_upload_photo'));

                return;
            }

            $extension = strtolower($value->getClientOriginalExtension());
            $mime = strtolower((string) ($value->getMimeType() ?: $value->getClientMimeType()));
            $image = in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)
                && str_starts_with($mime, 'image/')
                && $mime !== 'image/svg+xml';

            if (! $image) {
                $fail(__('messages.chat_upload_photo'));

                return;
            }

            if ($value->getSize() > 5 * 1024 * 1024) {
                $fail(__('messages.chat_photo_size'));
            }
        };
    }

    public function canRead(User $user, Conversation $conversation): bool
    {
        return $this->side($user, $conversation) !== null;
    }

    /** The chats about the company's cars. The owner also sees the ones they started as a buyer. */
    private function companyScope(Builder $query, User $user, Company $company): void
    {
        $query->where(function (Builder $seller) use ($company) {
            $seller->where('seller_id', $company->user_id)
                ->whereHas('listing', fn ($listing) => $listing->where('company_id', $company->id));
        });

        if ((int) $company->user_id === (int) $user->id) {
            $query->orWhere('buyer_id', $user->id);
        }
    }

    private function unreadFor(int $readerId, Closure $scope): int
    {
        return Message::query()
            ->where('user_id', '!=', $readerId)
            ->whereHas('conversation', $scope)
            ->whereRaw(
                'messages.id > coalesce((select last_read_message_id from conversation_participants where conversation_id = messages.conversation_id and user_id = ?), 0)',
                [$readerId],
            )
            ->count();
    }

    private function side(User $user, Conversation $conversation): ?User
    {
        $company = ActingProfile::company($user);

        if ($company && (int) $conversation->seller_id === (int) $company->user_id) {
            $conversation->loadMissing('listing');

            if ((int) $conversation->listing?->company_id === (int) $company->id) {
                $company->loadMissing('user');

                return $company->user;
            }
        }

        // A chat the person started as a buyer is theirs in every profile.
        if ((int) $conversation->buyer_id === (int) $user->id) {
            return $user;
        }

        if ($company) {
            return null;
        }

        if (! $conversation->includes($user)) {
            return null;
        }

        if ((int) $conversation->seller_id === (int) $user->id) {
            $conversation->loadMissing('listing');

            if ($conversation->listing?->company_id) {
                return null;
            }
        }

        return $user;
    }

    private function isMine(User $viewer, Message $message): bool
    {
        if ((int) $message->user_id === (int) $viewer->id) {
            return true;
        }

        $company = ActingProfile::company($viewer);

        return $company !== null && (int) $message->user_id === (int) $company->user_id;
    }

    /**
     * @param  array<int, UploadedFile>  $files
     */
    private function write(User $user, Conversation $conversation, string $body, array $files): Message
    {
        $conversation->loadMissing('listing');
        $body = trim($body);

        if ($conversation->isClosed()) {
            throw ValidationException::withMessages(['body' => $this->closedLabel($conversation)]);
        }

        if ($body === '' && $files === []) {
            throw ValidationException::withMessages(['body' => __('messages.chat_empty_message')]);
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
            return __('messages.chat_now');
        }

        if ($minutes < 60) {
            return trans_choice('messages.chat_minutes_ago', $minutes);
        }

        return Carbon::parse($time)->timezone('Europe/Sofia')->format('d.m H:i');
    }
}

<?php

namespace App\Http\Controllers\AppApi;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Listing;
use App\Services\ListingChat;
use App\Support\QuickReplies;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChatController extends Controller
{
    public function __construct(private ListingChat $chat) {}

    public function index(Request $request): JsonResponse
    {
        $listingId = $request->filled('listing_id') ? $request->integer('listing_id') : null;

        return response()->json([
            'data' => $this->chat->inbox($request->user(), $listingId),
            'unread' => $this->chat->unreadCount($request->user()),
        ]);
    }

    public function show(Request $request, Conversation $conversation): JsonResponse
    {
        return response()->json([
            'data' => $this->chat->thread($request->user(), $conversation),
            'quick_replies' => QuickReplies::for($request->user()),
        ]);
    }

    public function reply(Request $request, Conversation $conversation): JsonResponse
    {
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:4000'],
            'images' => ['nullable', 'array', 'max:4'],
            'images.*' => [ListingChat::fileRule()],
        ]);

        $message = $this->chat->reply(
            $request->user(),
            $conversation,
            (string) ($data['body'] ?? ''),
            $request->file('images', []) ?? [],
        );

        return response()->json([
            'data' => $this->chat->messagePayload($request->user(), $message),
            'seen' => $this->chat->seenLabel($request->user(), $conversation->fresh()),
            'closed' => $conversation->fresh()->isClosed(),
        ]);
    }

    public function saveQuickReplies(Request $request): JsonResponse
    {
        return response()->json(['data' => QuickReplies::save($request)]);
    }

    public function start(Request $request, string $id): JsonResponse
    {
        $listing = Listing::query()->findOrFail($id);
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:4000'],
            'prompt' => ['nullable', 'in:interest,available,price'],
            'part' => ['nullable', 'string'],
            'images' => ['nullable', 'array', 'max:4'],
            'images.*' => [ListingChat::fileRule()],
        ]);

        $body = trim((string) ($data['body'] ?? ''));
        if ($body === '') {
            $body = ListingChat::promptBody($listing, $data);
        }

        $conversation = $this->chat->start(
            $request->user(),
            $listing,
            $body,
            $request->file('images', []) ?? [],
        );

        return response()->json([
            'data' => $this->chat->thread($request->user(), $conversation->fresh()),
        ], 201);
    }
}

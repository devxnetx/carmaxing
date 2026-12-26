<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Listing;
use App\Services\ListingChat;
use App\Support\QuickReplies;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MessageController extends Controller
{
    public function __construct(private ListingChat $chat) {}

    public function index(Request $request): View
    {
        return view('messages.index', [
            'rows' => $this->chat->inbox($request->user(), $request->filled('listing') ? $request->integer('listing') : null),
            'thread' => null,
        ]);
    }

    public function show(Request $request, Conversation $conversation): View
    {
        abort_unless($this->chat->canRead($request->user(), $conversation), 403);

        return view('messages.index', [
            'rows' => $this->chat->inbox($request->user()),
            'thread' => $this->chat->thread($request->user(), $conversation),
            'quickReplies' => QuickReplies::for($request->user()),
        ]);
    }

    public function store(Request $request, Conversation $conversation): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:4000'],
            'images' => ['nullable', 'array', 'max:4'],
            'images.*' => [ListingChat::fileRule()],
        ]);

        $this->chat->reply(
            $request->user(),
            $conversation,
            (string) ($data['body'] ?? ''),
            $request->file('images', []) ?? [],
        );

        return redirect()->route('messages.show', $conversation);
    }

    public function saveQuickReplies(Request $request): JsonResponse
    {
        // Outside /api a failed check answers with a redirect, which the chat page can't show.
        try {
            return response()->json(['data' => QuickReplies::save($request)]);
        } catch (ValidationException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => $e->errors()], $e->status);
        }
    }

    public function start(Request $request, Listing $listing): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:4000'],
            'prompt' => ['nullable', 'in:interest,available,price'],
            'part' => ['nullable', 'string'],
        ]);

        $body = trim((string) ($data['body'] ?? ''));
        if ($body === '') {
            $body = ListingChat::promptBody($listing, $data);
        }

        $conversation = $this->chat->start($request->user(), $listing, $body);

        return redirect()->route('messages.show', $conversation);
    }
}

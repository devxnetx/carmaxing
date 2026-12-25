<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Listing;
use App\Services\ListingChat;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function start(Request $request, Listing $listing): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:4000'],
            'prompt' => ['nullable', 'in:interest,available,price'],
        ]);

        $body = trim((string) ($data['body'] ?? ''));
        if ($body === '' && isset($data['prompt'])) {
            $body = ListingChat::prompts()[$data['prompt']];
        }

        $conversation = $this->chat->start($request->user(), $listing, $body);

        return redirect()->route('messages.show', $conversation);
    }
}

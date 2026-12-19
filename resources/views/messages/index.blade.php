@extends('layouts.app')

@section('title', 'Съобщения')

@section('content')
<div class="chat-page mx-auto max-w-6xl px-4 py-6">
    <style>
        .chat-shell { display: flex; min-height: 70vh; overflow: hidden; border: 1px solid var(--color-border); border-radius: 16px; background: var(--color-surface); }
        .chat-list { width: 22rem; max-width: 100%; overflow: auto; border-right: 1px solid var(--color-border); }
        .chat-row { display: flex; gap: 12px; padding: 12px 14px; text-decoration: none; color: inherit; border-bottom: 1px solid var(--color-border); }
        .chat-row.active, .chat-row:hover { background: var(--color-surface-3); }
        .chat-photo, .chat-fallback { width: 48px; height: 48px; border-radius: 999px; object-fit: cover; background: var(--color-surface-3); flex: none; }
        .chat-fallback { display: flex; align-items: center; justify-content: center; font-weight: 700; }
        .chat-pane { flex: 1; min-width: 0; display: flex; flex-direction: column; }
        .chat-log { flex: 1; overflow: auto; display: flex; flex-direction: column; gap: 8px; padding: 16px; }
        .bubble { max-width: 78%; padding: 10px 12px; border-radius: 18px; white-space: pre-wrap; word-break: break-word; }
        .bubble.mine { margin-left: auto; background: #1d4ed8; color: #fff; }
        .bubble.theirs { background: var(--color-surface-3); }
        .bubble img { display: block; max-width: 220px; border-radius: 12px; margin-top: 6px; }
        .chat-compose { display: flex; gap: 8px; padding: 12px; border-top: 1px solid var(--color-border); }
        .chat-compose input[type="text"] { flex: 1; border-radius: 999px; }
        .unread-name { font-weight: 700; }
        .chat-dot { width: 8px; height: 8px; border-radius: 999px; background: #1d4ed8; display: inline-block; }
        @media (max-width: 767px) {
            .chat-shell { flex-direction: column; }
            .chat-list { width: auto; border-right: 0; border-bottom: 1px solid var(--color-border); max-height: 42vh; }
            .chat-shell[data-open="1"] .chat-list { display: none; }
            .chat-shell[data-open="0"] .chat-pane { display: none; }
        }
        @media (min-width: 1024px) {
            body.chat-inbox { height: 100dvh; overflow: hidden; }
            body.chat-inbox main { display: flex; flex-direction: column; min-height: 0; }
            .chat-page { display: flex; flex: 1; width: 100%; max-width: none; min-height: 0; margin: 0; padding: 0; }
            .chat-shell { flex: 1; width: 100%; height: 100%; min-height: 0; border: 0; border-radius: 0; }
            .chat-list, .chat-pane, .chat-log { min-height: 0; }
        }
    </style>

    <div class="chat-shell" data-open="{{ $thread ? '1' : '0' }}">
        <aside class="chat-list">
            @forelse($rows as $row)
                <a class="chat-row {{ ($thread['id'] ?? null) === $row['id'] ? 'active' : '' }}" href="{{ route('messages.show', $row['id']) }}">
                    @if($row['photo_url'])
                        <img class="chat-photo" src="{{ $row['photo_url'] }}" alt="">
                    @else
                        <span class="chat-fallback">{{ mb_strtoupper(mb_substr($row['name'] ?: 'С', 0, 1)) }}</span>
                    @endif
                    <span style="min-width:0;flex:1">
                        <span style="display:flex;justify-content:space-between;gap:8px">
                            <span class="{{ $row['unread'] ? 'unread-name' : '' }}">{{ $row['name'] }}</span>
                            <span class="text-xs text-[var(--color-text-muted)]">{{ $row['ago'] }}</span>
                        </span>
                        <span class="block truncate text-xs text-[var(--color-text-muted)]">{{ $row['listing_title'] }}</span>
                        <span class="block truncate text-sm">
                            @if($row['unread'])<span class="chat-dot"></span>@endif
                            {{ $row['preview'] }}
                        </span>
                    </span>
                </a>
            @empty
                <p class="p-4 text-sm text-[var(--color-text-muted)]">Нямате съобщения. Пишете от обявата, която ви интересува.</p>
            @endforelse
        </aside>

        <section class="chat-pane">
            @if($thread)
                <header class="border-b border-[var(--color-border)] px-4 py-3">
                    <a href="{{ route('messages.index') }}" class="text-sm text-brand-600 md:hidden">Обратно</a>
                    <div class="font-semibold">{{ $thread['name'] }}</div>
                    @if(!empty($thread['listing_slug']))
                        <a href="{{ route('listings.show', $thread['listing_slug']) }}" class="text-sm text-[var(--color-text-muted)]">{{ $thread['listing_title'] }}</a>
                    @endif
                </header>
                <div class="chat-log" x-init="$el.scrollTop = $el.scrollHeight">
                    @foreach($thread['messages'] as $message)
                        <div class="bubble {{ $message['mine'] ? 'mine' : 'theirs' }}">
                            @if($message['body']){{ $message['body'] }}@endif
                            @foreach($message['attachments'] as $file)
                                <img src="{{ $file['url'] }}" alt="{{ $file['name'] }}">
                            @endforeach
                        </div>
                    @endforeach
                    @if($thread['seen'])
                        <p class="text-right text-xs text-[var(--color-text-muted)]">{{ $thread['seen'] }}</p>
                    @endif
                </div>
                @if($thread['closed'])
                    <p class="px-4 py-3 text-sm text-[var(--color-text-muted)]">{{ $thread['closed_label'] }}</p>
                @else
                    <form class="chat-compose" method="POST" action="{{ route('messages.store', $thread['id']) }}" enctype="multipart/form-data">
                        @csrf
                        <input type="text" name="body" class="input" maxlength="4000" placeholder="Съобщение" autocomplete="off">
                        <input type="file" name="images[]" accept="image/jpeg,image/png,image/webp" aria-label="Снимка">
                        <button class="btn-primary" type="submit">Изпрати</button>
                    </form>
                @endif
            @else
                <div class="flex flex-1 items-center justify-center p-6 text-sm text-[var(--color-text-muted)]">Изберете разговор.</div>
            @endif
        </section>
    </div>
</div>
@endsection

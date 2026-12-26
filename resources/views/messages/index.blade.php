@extends('layouts.app')

@section('title', __('messages.messages_nav'))

@section('content')
<div class="chat-page mx-auto max-w-6xl px-4 py-5 lg:py-8">
    <style>
        .chat-shell { display: flex; min-height: 70vh; overflow: hidden; border: 1px solid var(--color-border); border-radius: 14px; background: var(--color-surface); }
        .chat-list { width: 22rem; max-width: 100%; overflow: auto; border-right: 1px solid var(--color-border); }
        .chat-row { display: flex; gap: 12px; padding: 12px 14px; text-decoration: none; color: inherit; border-bottom: 1px solid var(--color-border); }
        .chat-row:hover { background: var(--color-surface-3); }
        .chat-row.active { background: var(--color-accent-soft); }
        .chat-photo, .chat-fallback { width: 48px; height: 48px; border-radius: 999px; object-fit: cover; background: var(--color-surface-3); flex: none; }
        .chat-fallback { display: flex; align-items: center; justify-content: center; background: var(--color-accent-soft); color: var(--color-link); font-weight: 800; }
        .chat-pane { flex: 1; min-width: 0; display: flex; flex-direction: column; }
        .chat-log { flex: 1; overflow: auto; display: flex; flex-direction: column; gap: 8px; padding: 16px; }
        .bubble { width: fit-content; max-width: 78%; padding: 10px 14px; border-radius: 12px; font-size: 15px; line-height: 22px; white-space: normal; overflow-wrap: anywhere; }
        .bubble.mine { margin-left: auto; background: var(--color-brand-600); color: #fff; }
        .bubble.theirs { background: var(--color-surface-3); }
        .bubble img { display: block; max-width: 220px; border-radius: 12px; margin-top: 6px; }
        .chat-compose { position: relative; display: flex; flex-direction: column; gap: 8px; padding: 12px; border-top: 1px solid var(--color-border); }
        .chat-compose-row { display: flex; align-items: center; gap: 8px; }
        .chat-compose-row input[type="text"] { flex: 1; }
        .chat-file { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border: 0; }
        .chat-attach { display: flex; align-items: center; justify-content: center; width: 44px; height: 44px; flex: none; border: 1px solid var(--color-control-border); border-radius: 999px; background: var(--color-surface); color: inherit; cursor: pointer; }
        .chat-attach svg { width: 20px; height: 20px; }
        .chat-pending { display: flex; flex-wrap: wrap; gap: 8px; }
        .chat-pending[hidden] { display: none; }
        .chat-pending-item { position: relative; width: 64px; height: 64px; }
        .chat-pending-item img { width: 64px; height: 64px; object-fit: cover; border-radius: 12px; border: 1px solid var(--color-border); margin: 0; }
        .chat-pending-name { display: flex; align-items: center; width: 64px; height: 64px; padding: 6px; overflow: hidden; border: 1px solid var(--color-border); border-radius: 12px; font-size: 12px; line-height: 1.2; word-break: break-word; }
        .chat-pending-remove { position: absolute; top: -6px; right: -6px; display: flex; align-items: center; justify-content: center; width: 20px; height: 20px; padding: 0; border: 1px solid var(--color-control-border); border-radius: 999px; background: var(--color-surface); color: var(--color-text); cursor: pointer; }
        .chat-pending-remove svg { width: 12px; height: 12px; }
        .chat-reply { display: inline-block; flex: none; max-width: 16rem; min-height: 44px; overflow: hidden; padding: 0 14px; border: 1px solid var(--color-control-border); border-radius: 999px; background: var(--color-surface); font-size: 14px; text-overflow: ellipsis; white-space: nowrap; cursor: pointer; }
        button.chat-reply-edit { display: inline-flex; align-items: center; gap: 6px; border-color: transparent; color: var(--color-link); font-weight: 600; }
        .chat-reply:hover { background: var(--color-surface-3); }
        .chat-replies-dialog { width: min(32rem, calc(100vw - 32px)); margin: auto; border: 1px solid var(--color-border); border-radius: 14px; background: var(--color-surface); color: var(--color-text); }
        .chat-replies-dialog::backdrop { background: rgb(0 0 0 / 0.5); }
        .unread-name { font-weight: 700; }
        .chat-dot { width: 8px; height: 8px; border-radius: 999px; background: var(--color-link); display: inline-block; }
        @media (max-width: 767px) {
            .chat-page { padding: 12px 16px; }
            .chat-shell { flex-direction: column; min-height: 0; height: calc(100dvh - var(--phone-nav-space, 67px) - 24px); }
            .chat-list { width: auto; border-right: 0; border-bottom: 1px solid var(--color-border); flex: 1; }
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
                        <span class="chat-fallback">{{ mb_strtoupper(mb_substr($row['name'] ?: '?', 0, 1)) }}</span>
                    @endif
                    <span style="min-width:0;flex:1">
                        <span style="display:flex;justify-content:space-between;gap:8px">
                            <span class="min-w-0 truncate {{ $row['unread'] ? 'unread-name' : 'font-semibold' }}">{{ $row['name'] }}</span>
                            <span class="shrink-0 text-[0.8125rem] text-[var(--color-text-muted)]">{{ $row['ago'] }}</span>
                        </span>
                        <span class="block truncate text-[0.8125rem] text-[var(--color-text-muted)]">{{ $row['listing_title'] }}</span>
                        <span class="block truncate text-sm">
                            @if($row['unread'])<span class="chat-dot"></span>@endif
                            {{ $row['preview'] }}
                        </span>
                    </span>
                </a>
            @empty
                <p class="p-4 text-sm text-[var(--color-text-muted)]">{{ __('messages.chat_no_conversations') }}</p>
            @endforelse
        </aside>

        <section class="chat-pane">
            @if($thread)
                <header class="border-b border-[var(--color-border)] px-4 py-3">
                    <a href="{{ route('messages.index') }}" class="link-action md:hidden"><x-icon name="chevron-left" class="h-4 w-4" />{{ __('messages.back') }}</a>
                    <div class="text-base font-bold">{{ $thread['name'] }}</div>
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
                        <p class="text-right text-[0.8125rem] text-[var(--color-text-muted)]">{{ $thread['seen'] }}</p>
                    @endif
                </div>
                @if($thread['closed'])
                    <p class="px-4 py-3 text-sm text-[var(--color-text-muted)]">{{ $thread['closed_label'] }}</p>
                @else
                    @if($quickReplies !== null)
                        <x-quick-replies :replies="$quickReplies" />
                    @endif
                    <form class="chat-compose" method="POST" action="{{ route('messages.store', $thread['id']) }}" enctype="multipart/form-data">
                        @csrf
                        <div class="chat-pending" data-chat-pending hidden></div>
                        <div class="chat-compose-row">
                            <button type="button" class="chat-attach" data-chat-attach aria-label="{{ __('messages.chat_attach_photo') }}">
                                <x-icon name="image" />
                            </button>
                            <input type="file" class="chat-file" name="images[]" accept="image/jpeg,image/png,image/webp" multiple data-chat-files tabindex="-1" aria-hidden="true">
                            <input type="text" name="body" class="input" maxlength="4000" placeholder="{{ __('messages.chat_placeholder') }}" autocomplete="off">
                            <button class="btn-primary" type="submit">{{ __('messages.chat_send') }}</button>
                        </div>
                        <template data-chat-pending-template>
                            <div class="chat-pending-item">
                                <img alt="">
                                <span class="chat-pending-name" hidden></span>
                                <button type="button" class="chat-pending-remove" aria-label="{{ __('messages.remove_photo') }}">
                                    <x-icon name="x" />
                                </button>
                            </div>
                        </template>
                    </form>
                    <script>
                        (function () {
                            var form = document.querySelector('.chat-compose');
                            if (!form) return;
                            var input = form.querySelector('[data-chat-files]');
                            var pending = form.querySelector('[data-chat-pending]');
                            var template = form.querySelector('[data-chat-pending-template]');
                            var files = [];
                            var urls = [];
                            var applying = false;

                            form.querySelector('[data-chat-attach]').addEventListener('click', function () {
                                input.click();
                            });

                            input.addEventListener('change', function () {
                                if (applying) return;
                                Array.prototype.forEach.call(input.files || [], function (file) {
                                    if (files.length >= 4 || files.indexOf(file) !== -1) return;
                                    files.push(file);
                                });
                                sync();
                            });

                            function clearUrls() {
                                urls.forEach(function (url) { URL.revokeObjectURL(url); });
                                urls = [];
                            }

                            function sync() {
                                var transfer = new DataTransfer();
                                files.forEach(function (file) { transfer.items.add(file); });
                                applying = true;
                                input.files = transfer.files;
                                applying = false;
                                clearUrls();
                                pending.replaceChildren();
                                pending.hidden = files.length === 0;
                                files.forEach(function (file, index) {
                                    var node = template.content.firstElementChild.cloneNode(true);
                                    var img = node.querySelector('img');
                                    var name = node.querySelector('.chat-pending-name');
                                    if (file.type.indexOf('image/') === 0) {
                                        var url = URL.createObjectURL(file);
                                        urls.push(url);
                                        img.src = url;
                                        img.alt = file.name;
                                        name.remove();
                                    } else {
                                        img.remove();
                                        name.hidden = false;
                                        name.textContent = file.name;
                                    }
                                    node.querySelector('.chat-pending-remove').addEventListener('click', function () {
                                        files.splice(index, 1);
                                        sync();
                                    });
                                    pending.appendChild(node);
                                });
                            }
                        })();
                    </script>
                @endif
            @else
                <div class="flex flex-1 items-center justify-center p-6 text-sm text-[var(--color-text-muted)]">{{ __('messages.chat_pick') }}</div>
            @endif
        </section>
    </div>
</div>
@endsection

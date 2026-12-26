@props(['replies'])

@php
    use App\Support\QuickReplies;
@endphp

<div
    class="border-t border-[var(--color-border)] px-3 pt-3"
    x-data="quickReplies(@js([
        'replies' => $replies,
        'limit' => QuickReplies::LIMIT,
        'url' => route('messages.quick-replies'),
        'failed' => __('messages.quick_replies_failed'),
    ]))"
>
    <div class="flex items-center gap-2 overflow-x-auto pb-1" role="group" aria-label="{{ __('messages.quick_replies_title') }}">
        <template x-for="reply in replies" :key="reply">
            <button type="button" class="chat-reply" :title="reply" @click="insert(reply)" x-text="reply"></button>
        </template>
        <button type="button" class="chat-reply chat-reply-edit" :aria-label="replies.length ? @js(__('messages.quick_replies_edit')) : null" @click="open()">
            <x-icon name="pencil" class="h-4 w-4 shrink-0" />
            <span x-text="replies.length ? @js(__('messages.edit')) : @js(__('messages.quick_replies_add'))"></span>
        </button>
    </div>

    <dialog x-ref="dialog" class="chat-replies-dialog" aria-labelledby="quick-replies-title" @click.self="$el.close()">
        <form class="space-y-4 p-5" @submit.prevent="save()">
            <div>
                <h2 id="quick-replies-title" class="section-title">{{ __('messages.quick_replies_title') }}</h2>
                <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('messages.quick_replies_help', ['count' => QuickReplies::LIMIT]) }}</p>
            </div>
            @for($i = 0; $i < QuickReplies::LIMIT; $i++)
                <input
                    type="text"
                    class="input"
                    maxlength="{{ QuickReplies::LENGTH }}"
                    aria-label="{{ __('messages.quick_replies_field', ['number' => $i + 1]) }}"
                    placeholder="{{ $i < 3 ? __('messages.quick_replies_example_'.($i + 1)) : __('messages.quick_replies_field', ['number' => $i + 1]) }}"
                    x-model="rows[{{ $i }}]"
                    autocomplete="off"
                >
            @endfor
            <p class="text-sm text-[var(--color-danger)]" role="alert" x-show="error" x-text="error" x-cloak></p>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-secondary" @click="$refs.dialog.close()">{{ __('messages.cancel') }}</button>
                <button type="submit" class="btn-primary" :disabled="saving">{{ __('messages.save') }}</button>
            </div>
        </form>
    </dialog>
</div>

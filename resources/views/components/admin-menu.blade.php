<div
    x-data="{ open: false }"
    x-effect="document.body.classList.toggle('overflow-hidden', open)"
    @keydown.escape.window="open = false"
>
    <button
        type="button"
        @click="open = !open"
        class="flex h-9 w-9 items-center justify-center rounded-full text-[var(--color-text)] transition hover:bg-[var(--color-surface-3)]"
        aria-label="{{ __('admin.title') }}"
        aria-haspopup="dialog"
        :aria-expanded="open"
    >
        <x-icon name="dashboard" class="h-5 w-5" />
    </button>

    <template x-teleport="body">
        <div>
            <div
                x-show="open"
                x-cloak
                x-transition.opacity
                class="fixed inset-0 z-[70] bg-black/40"
                @click="open = false"
            ></div>

            <aside
                x-show="open"
                x-cloak
                x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="translate-x-full"
                x-transition:enter-end="translate-x-0"
                x-transition:leave="transition ease-in duration-150"
                x-transition:leave-start="translate-x-0"
                x-transition:leave-end="translate-x-full"
                class="fixed inset-y-0 right-0 z-[70] flex w-72 max-w-full flex-col border-l border-[var(--color-border)] bg-[var(--color-surface)] shadow-xl"
                role="dialog"
                aria-modal="true"
                aria-label="{{ __('admin.title') }}"
                @click="if ($event.target.closest('a')) open = false"
            >
                <div class="flex items-center justify-between gap-3 border-b border-[var(--color-border)] px-4 py-3">
                    <div class="min-w-0">
                        <div class="font-medium">{{ __('admin.title') }}</div>
                        <div class="text-xs text-[var(--color-text-muted)]">{{ config('app.name') }}</div>
                    </div>
                    <button
                        type="button"
                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-[var(--color-text)] transition hover:bg-[var(--color-surface-3)]"
                        @click="open = false"
                        aria-label="{{ __('messages.close') }}"
                    >
                        <x-icon name="x" class="h-5 w-5" />
                    </button>
                </div>

                <nav class="flex-1 space-y-1 overflow-y-auto p-3" aria-label="{{ __('admin.title') }}">
                    <x-admin-nav />
                </nav>
            </aside>
        </div>
    </template>
</div>

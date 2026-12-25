<div
    x-data="{ open: false }"
    x-effect="document.body.classList.toggle('admin-drawer-open', open)"
    @click.outside="if (!$event.target.closest('#admin-drawer')) open = false"
    @close-admin-drawer.window="open = false"
    @keydown.escape.window="open = false"
    class="shrink-0"
>
    <style>
        .admin-drawer {
            position: fixed;
            top: 0;
            right: 0;
            bottom: 0;
            z-index: 30;
            display: flex;
            width: 18rem;
            flex-direction: column;
            border-left: 1px solid var(--color-border);
            background: var(--color-surface);
            transform: translateX(100%);
            transition: transform 200ms ease;
            pointer-events: none;
        }
        .admin-drawer-head {
            box-sizing: border-box;
            display: flex;
            height: 4rem;
            flex: none;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            border-bottom: 1px solid var(--color-border);
            padding: 0 1rem;
        }
        .admin-drawer-body {
            flex: 1 1 auto;
            min-height: 0;
            overflow: auto;
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
            padding: 0.75rem;
        }
        body.admin-drawer-open .admin-drawer {
            transform: none;
            pointer-events: auto;
        }
        @media (min-width: 1024px) {
            body > .site-header,
            body > .site-banner,
            body > main,
            body > footer {
                transition: margin-right 200ms ease;
            }
            body.admin-drawer-open > .site-header,
            body.admin-drawer-open > .site-banner,
            body.admin-drawer-open > main,
            body.admin-drawer-open > footer {
                margin-right: 18rem;
            }
            body.admin-drawer-open .site-rail { display: none; }
            body.admin-drawer-open .flash-toasts { right: calc(18rem + 1rem) !important; }
            body.admin-drawer-open .compare-tray { right: calc(18rem + 1.5rem); }
            body.admin-drawer-open .cookie-banner { right: 18rem; }
        }
        @media (max-width: 1023px) {
            .admin-drawer { display: none; }
        }
        @media print {
            .admin-drawer { display: none !important; }
            body.admin-drawer-open > .site-header,
            body.admin-drawer-open > .site-banner,
            body.admin-drawer-open > main,
            body.admin-drawer-open > footer {
                margin-right: 0 !important;
            }
        }
    </style>
    <button
        type="button"
        @click="open = !open; if (open) $dispatch('close-account-drawer')"
        class="flex h-9 w-9 items-center justify-center rounded-full text-[var(--color-text)] transition hover:bg-[var(--color-surface-3)]"
        aria-label="{{ __('admin.title') }}"
        aria-controls="admin-drawer"
        aria-haspopup="dialog"
        :aria-expanded="open"
    >
        <x-icon name="dashboard" class="h-5 w-5" />
    </button>

    <template x-teleport="body">
        <aside
            id="admin-drawer"
            class="admin-drawer"
            role="dialog"
            aria-label="{{ __('admin.title') }}"
            :aria-hidden="(!open).toString()"
            :inert="!open"
            @click="if ($event.target.closest('a')) open = false"
        >
            <div class="admin-drawer-head">
                <div class="min-w-0">
                    <div class="truncate font-medium">{{ __('admin.title') }}</div>
                    <div class="truncate text-xs text-[var(--color-text-muted)]">{{ config('app.name') }}</div>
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

            <nav class="admin-drawer-body" aria-label="{{ __('admin.title') }}">
                <x-admin-nav />
            </nav>
        </aside>
    </template>
</div>

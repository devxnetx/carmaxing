<div
    x-data="compareTray(@js(route('compare.index')), @js(route('compare.state')), @js(['one' => trans_choice('messages.compare_count', 1, ['count' => ':count']), 'many' => trans_choice('messages.compare_count', 2, ['count' => ':count'])]))"
    x-init="init()"
    x-show="count > 0"
    x-cloak
    class="no-print fixed bottom-[calc(var(--phone-nav-space)+0.5rem)] left-4 right-4 z-40 mx-auto max-w-lg lg:bottom-6 lg:left-auto lg:right-6"
>
    <div class="flex items-center justify-between gap-3 rounded-xl border border-[var(--color-border)] bg-[var(--color-surface)] px-4 py-3 shadow-lg">
        <span class="text-sm font-medium" x-text="label"></span>
        <div class="flex gap-2">
            <a :href="compareUrl" class="btn-primary btn-sm">{{ __('messages.compare_view') }}</a>
            <button type="button" @click="clear(); $dispatch('compare-updated', { count: 0 })" class="btn-secondary btn-sm">{{ __('messages.compare_clear') }}</button>
        </div>
    </div>
</div>
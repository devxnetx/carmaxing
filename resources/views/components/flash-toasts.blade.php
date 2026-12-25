@php
    $toasts = [];
    foreach (['success', 'toast'] as $key) {
        $text = session($key);
        if (is_string($text) && $text !== '') {
            $toasts[] = ['tone' => 'success', 'text' => $text];
        }
    }
    if (session('inquiry_sent')) {
        $toasts[] = ['tone' => 'success', 'text' => __('messages.inquiry_sent')];
    }
    $error = session('error');
    if (is_string($error) && $error !== '') {
        $toasts[] = ['tone' => 'error', 'text' => $error];
    }
    foreach ((array) session('photo_errors', []) as $note) {
        if (is_string($note) && $note !== '') {
            $toasts[] = ['tone' => 'error', 'text' => $note];
        }
    }
@endphp
@if($toasts !== [])
    <div
        class="flash-toasts no-print"
        style="position:fixed;top:1rem;left:1rem;right:1rem;z-index:80;display:flex;flex-direction:column;align-items:center;gap:0.5rem;pointer-events:none;"
        aria-live="polite"
    >
        @foreach($toasts as $toast)
            <div
                x-data="{ show: true }"
                x-show="show"
                x-init="setTimeout(() => show = false, {{ $toast['tone'] === 'error' ? 6000 : 4000 }})"
                style="pointer-events:auto;width:100%;max-width:28rem;"
            >
                <div @class([
                    'rounded-[0.625rem] border px-4 py-3 text-[0.9375rem] font-semibold shadow-lg',
                    'border-[var(--color-good)] bg-[var(--color-good-soft)] text-[var(--color-good)]' => $toast['tone'] === 'success',
                    'border-[var(--color-danger)] bg-[var(--color-danger-soft)] text-[var(--color-danger)]' => $toast['tone'] === 'error',
                ]) role="{{ $toast['tone'] === 'error' ? 'alert' : 'status' }}">
                    {{ $toast['text'] }}
                </div>
            </div>
        @endforeach
    </div>
@endif

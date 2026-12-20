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
                    'rounded-lg border px-4 py-3 text-sm',
                    'border-green-200 bg-green-50 text-green-800 dark:border-green-800 dark:bg-green-950 dark:text-green-200' => $toast['tone'] === 'success',
                    'border-red-200 bg-red-50 text-red-800 dark:border-red-800 dark:bg-red-950 dark:text-red-200' => $toast['tone'] === 'error',
                ]) role="{{ $toast['tone'] === 'error' ? 'alert' : 'status' }}">
                    {{ $toast['text'] }}
                </div>
            </div>
        @endforeach
    </div>
@endif

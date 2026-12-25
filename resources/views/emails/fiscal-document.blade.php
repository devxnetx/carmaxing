<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<body style="font-family: sans-serif; color: #111;">
    <p>{{ $headline }}</p>
    <p>{{ __('messages.document_attached') }}</p>
    @if ($withdrawUrl)
        <p>{{ __('messages.document_withdraw', ['date' => $withdrawUntil]) }}<br>
            <a href="{{ $withdrawUrl }}">{{ __('messages.document_withdraw_link') }}</a></p>
    @endif
</body>
</html>

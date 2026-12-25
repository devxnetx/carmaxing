<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
</head>
<body style="font-family: system-ui, sans-serif; line-height: 1.5; color: #0f172a;">
    <p>{{ __('messages.saved_search_alert_greeting', ['name' => $savedSearch->user->name]) }}</p>
    @if($newMatches > 0)
        <p>{{ trans_choice('messages.saved_search_alert_body', $newMatches, [
            'name' => $savedSearch->name,
            'new' => $newMatches,
            'total' => $totalMatches,
        ]) }}</p>
        <ul>
            @foreach($newLines as $line)
                <li style="margin-bottom: 0.5rem;">
                    <a href="{{ $line['url'] }}" style="color: #1d4ed8;">{{ $line['title'] }}</a>
                    @if($line['price']) — {{ $line['price'] }} @endif
                </li>
            @endforeach
        </ul>
        @if($newMatches > $newLines->count())
            <p>{{ trans_choice('messages.saved_search_alert_more', $newMatches - $newLines->count()) }}</p>
        @endif
    @endif
    @if($endingAuctions->isNotEmpty())
        <p>{{ __('messages.saved_search_auctions_intro') }}</p>
        <ul>
            @foreach($endingLines as $line)
                <li>
                    <a href="{{ $line['url'] }}">{{ $line['title'] }}</a>
                    — {{ $line['ends_at'] }}
                </li>
            @endforeach
        </ul>
    @endif
    <p>
        <a href="{{ app(\App\Services\SearchFilterHelper::class)->searchUrlFromFilters($savedSearch->filters ?? []) }}" style="color: #1d4ed8;">
            {{ __('messages.saved_search_alert_cta') }}
        </a>
    </p>
    <p style="font-size: 12px; color: #64748b;">{{ __('messages.saved_search_alert_footer') }}</p>
</body>
</html>
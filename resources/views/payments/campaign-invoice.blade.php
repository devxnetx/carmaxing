<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: "DejaVu Sans", sans-serif; color: #111; font-size: 12px; }
        h1 { font-size: 22px; margin: 0 0 4px; }
        .muted { color: #555; }
        table { width: 100%; border-collapse: collapse; margin-top: 24px; }
        th, td { border-bottom: 1px solid #ddd; padding: 8px 0; text-align: left; vertical-align: top; }
        .right { text-align: right; }
        .parties { width: 100%; margin-top: 28px; }
        .parties td { border: 0; width: 50%; }
    </style>
</head>
<body>
    <h1>{{ __('messages.invoice') }} {{ $campaign->invoice_number }}</h1>
    <p class="muted">{{ $campaign->issued_at?->timezone('Europe/Sofia')->format('d.m.Y') }}</p>

    <table class="parties">
        <tr>
            <td>
                <strong>{{ __('messages.invoice_seller') }}</strong><br>
                {{ $seller['name'] ?: 'CARMAXING' }}<br>
                @if(!empty($seller['address'])){{ $seller['address'] }}<br>@endif
                @if(!empty($seller['eik'])){{ __('messages.invoice_eik') }}: {{ $seller['eik'] }}<br>@endif
                @if(!empty($seller['vat'])){{ __('messages.invoice_vat') }}: {{ $seller['vat'] }}@endif
            </td>
            <td>
                <strong>{{ __('messages.invoice_buyer') }}</strong><br>
                {{ $campaign->user?->company?->name ?: $campaign->user?->name }}<br>
                @if($campaign->user?->company?->address){{ $campaign->user->company->address }}<br>@endif
                {{ $campaign->user?->email }}
            </td>
        </tr>
    </table>

    <table>
        <thead>
            <tr>
                <th>{{ __('messages.invoice_item') }}</th>
                <th class="right">{{ __('messages.invoice_amount') }}</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>
                    {{ __('ads.invoice_item', ['count' => number_format($campaign->impression_limit)]) }}
                    <br><span class="muted">{{ $campaign->name }} · {{ $campaign->spot->label() }}</span>
                </td>
                <td class="right">{{ $campaign->priceLabel() }}</td>
            </tr>
        </tbody>
    </table>
</body>
</html>

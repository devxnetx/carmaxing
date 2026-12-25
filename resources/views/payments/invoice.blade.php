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
    <h1>{{ __('messages.invoice') }} {{ $promotion->invoice_number }}</h1>
    <p class="muted">{{ $promotion->issued_at?->timezone('Europe/Sofia')->format('d.m.Y') }}</p>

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
                {{ $promotion->user?->company?->name ?: $promotion->user?->name }}<br>
                @if($promotion->user?->company?->address){{ $promotion->user->company->address }}<br>@endif
                {{ $promotion->user?->email }}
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
                    {{ $promotion->plan_name }}
                    @if($promotion->listing?->title)
                        <br><span class="muted">{{ $promotion->listing->title }}</span>
                    @endif
                    @if($promotion->listing?->vin)
                        <br><span class="muted">{{ __('messages.invoice_vin', ['vin' => $promotion->listing->vin]) }}</span>
                    @endif
                    @if($promotion->starts_at)
                        <br><span class="muted">{{ __('messages.invoice_period', [
                            'start' => $promotion->starts_at->timezone('Europe/Sofia')->format('d.m.Y'),
                            'end' => $promotion->ends_at?->timezone('Europe/Sofia')->format('d.m.Y'),
                        ]) }}</span>
                    @endif
                </td>
                <td class="right">{{ $promotion->priceLabel() }}</td>
            </tr>
        </tbody>
    </table>
</body>
</html>

<!DOCTYPE html>
<html lang="bg">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: "DejaVu Sans", sans-serif; color: #111; font-size: 12px; }
        h1 { font-size: 20px; margin: 0 0 4px; }
        .muted { color: #555; }
        table { width: 100%; border-collapse: collapse; margin-top: 18px; }
        th, td { border-bottom: 1px solid #ddd; padding: 8px 0; text-align: left; vertical-align: top; }
        .right { text-align: right; }
        .parties { width: 100%; margin-top: 24px; }
        .parties td { border: 0; width: 50%; }
        .qr { margin-top: 24px; }
        .qr img { width: 120px; height: 120px; }
    </style>
</head>
<body>
    <h1>{{ $title }} {{ $number }}</h1>
    @if($original)
        <p>{{ $original }}</p>
    @endif
    @if($sample)
        <p class="muted">SAMPLE</p>
    @endif
    <p class="muted">{{ __('messages.invoice_issue_date') }}: {{ $issueDate }}</p>
    <p class="muted">{{ __('messages.invoice_tax_event_date') }}: {{ $taxEventDate }}</p>
    <p class="muted">{{ $currency }} · {{ $paymentMethod }}</p>

    <table class="parties">
        <tr>
            <td>
                <strong>{{ __('messages.invoice_seller') }}</strong><br>
                {{ $seller['name'] ?: 'CARMAXING' }}<br>
                @if(!empty($seller['address'])){{ $seller['address'] }}<br>@endif
                @if(!empty($seller['eik'])){{ __('messages.invoice_eik') }}: {{ $seller['eik'] }}<br>@endif
                @if(!empty($seller['vat'])){{ __('messages.invoice_vat') }}: {{ $seller['vat'] }}<br>@endif
                @if(!empty($seller['mol'])){{ __('messages.invoice_mol') }}: {{ $seller['mol'] }}<br>@endif
                @if(!empty($seller['bank'])){{ $seller['bank'] }}<br>@endif
                @if(!empty($seller['iban'])){{ $seller['iban'] }}@endif
            </td>
            <td>
                <strong>{{ __('messages.invoice_buyer') }}</strong><br>
                {{ $customerName }}<br>
                @if($customerType === 'b2b')
                    @if($customerEik){{ __('messages.invoice_eik') }}: {{ $customerEik }}<br>@endif
                    @if($customerVat){{ __('messages.invoice_vat') }}: {{ $customerVat }}<br>@endif
                    @if($customerMol){{ __('messages.invoice_mol') }}: {{ $customerMol }}<br>@endif
                    @if($customerAddress){{ $customerAddress }}<br>@endif
                    @if($customerCountry){{ $customerCountry }}<br>@endif
                @endif
                {{ $customerEmail }}
            </td>
        </tr>
    </table>

    <table>
        <thead>
            <tr>
                <th>{{ __('messages.invoice_item') }}</th>
                <th class="right">{{ __('messages.invoice_net') }}</th>
                <th class="right">{{ __('messages.invoice_vat') }}</th>
                <th class="right">{{ __('messages.invoice_gross') }}</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>{{ $line }}</td>
                <td class="right">{{ $net }}</td>
                <td class="right">{{ $vatRate }}% ({{ $vat }})</td>
                <td class="right">{{ $gross }}</td>
            </tr>
        </tbody>
    </table>

    @if($noVat)
        <p>{{ $noVat }}</p>
    @endif

    <div class="qr">
        <img src="{{ $qr }}" alt="QR">
    </div>
</body>
</html>

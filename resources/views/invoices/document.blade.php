<!DOCTYPE html>
<html lang="bg">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} {{ $number }}</title>
    <style>
        @page { margin: 36px 42px 54px; }
        body { font-family: "DejaVu Sans", sans-serif; color: #0f172a; font-size: 10.5px; line-height: 1.45; margin: 0; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; text-align: left; padding: 0; }
        .muted { color: #64748b; }
        .right { text-align: right; }
        .head { border-bottom: 2px solid #2563eb; }
        .head td { padding-bottom: 14px; }
        .logo { width: 40px; height: 40px; }
        .brand { font-size: 19px; font-weight: bold; padding-left: 10px; }
        .brand-site { font-size: 9.5px; font-weight: normal; color: #64748b; }
        h1 { font-size: 19px; line-height: 1.2; margin: 0; }
        .number { font-size: 13px; font-weight: bold; margin-top: 2px; }
        .stamp { margin-top: 12px; border: 1.5px solid #dc2626; color: #dc2626; font-weight: bold; text-align: center; padding: 6px; }
        .meta { margin-top: 14px; }
        .meta td { padding-right: 18px; }
        .label { color: #64748b; font-size: 9px; }
        .value { font-weight: bold; }
        .parties { margin-top: 16px; }
        .party { width: 48.5%; background: #f1f5f9; padding: 11px 13px; }
        .gap { width: 3%; }
        .party-name { font-size: 12px; font-weight: bold; margin: 2px 0 3px; }
        .lines { margin-top: 18px; }
        .lines th { background: #2563eb; color: #fff; font-size: 9px; font-weight: bold; padding: 7px 8px; }
        .lines td { border-bottom: 1px solid #e2e8f0; padding: 9px 8px; }
        .lines .right { text-align: right; white-space: nowrap; }
        .totals { width: 58%; margin: 10px 0 0 42%; }
        .totals td { padding: 4px 8px; }
        .totals .due td { border-top: 1.5px solid #2563eb; font-size: 13px; font-weight: bold; padding-top: 7px; }
        .bank { margin-top: 18px; border: 1.5px solid #2563eb; padding: 11px 13px; }
        .bank h2, .info h2 { font-size: 11px; margin: 0 0 5px; }
        .bank td, .info td { padding: 2px 0; }
        .bank .key { width: 176px; color: #64748b; }
        .bank .value { font-size: 11.5px; }
        .info { margin-top: 18px; }
        .info .key { width: 176px; color: #64748b; }
        .info .side { width: 128px; text-align: right; }
        .qr { width: 118px; height: 118px; }
        .notes { margin-top: 14px; font-size: 9px; color: #475569; }
        .notes p { margin: 0 0 3px; }
        .sign { margin-top: 14px; }
        .foot { position: fixed; bottom: -30px; left: 0; right: 0; border-top: 1px solid #e2e8f0; padding-top: 6px; font-size: 8.5px; color: #64748b; }
    </style>
</head>
<body>
    <div class="foot">{{ $seller['name'] }}@if($seller['eik'] ?? '') · ЕИК {{ $seller['eik'] }}@endif · {{ $title }} {{ $number }}</div>

    <table class="head">
        <tr>
            <td style="width: 40px"><img class="logo" src="{{ $logo }}" alt=""></td>
            <td class="brand">CARMAXING<br><span class="brand-site">{{ parse_url((string) config('app.url'), PHP_URL_HOST) }}</span></td>
            <td class="right">
                <h1>{{ $title }}</h1>
                <div class="number">№ {{ $number }}</div>
                @if($original)<div class="muted">Оригинал</div>@endif
                @if($reference)<div>{{ $reference }}</div>@endif
            </td>
        </tr>
    </table>

    @if($stamp)<div class="stamp">{{ $stamp }}</div>@endif

    <table class="meta" style="width: auto">
        <tr>
            @foreach($dates as $label => $value)
                <td><div class="label">{{ $label }}</div><div class="value">{{ $value }}</div></td>
            @endforeach
            <td><div class="label">Валута</div><div class="value">EUR</div></td>
        </tr>
    </table>

    <table class="parties">
        <tr>
            <td class="party">
                <div class="label">{{ $kind === 'proforma' ? 'Издател' : 'Доставчик' }}</div>
                <div class="party-name">{{ $seller['name'] }}</div>
                @if($seller['eik'] ?? '')ЕИК: {{ $seller['eik'] }}<br>@endif
                @if($seller['vat'] ?? '')ДДС №: {{ $seller['vat'] }}<br>@endif
                @if($seller['address'] ?? '')Адрес: {{ $seller['address'] }}<br>@endif
                @if($seller['mol'] ?? '')МОЛ: {{ $seller['mol'] }}@endif
            </td>
            <td class="gap"></td>
            <td class="party">
                <div class="label">Получател</div>
                <div class="party-name">{{ $buyer['name'] }}</div>
                @if($buyer['private'])Физическо лице<br>@endif
                @if($buyer['eik'])ЕИК: {{ $buyer['eik'] }}<br>@endif
                @if($buyer['vat'])ДДС №: {{ $buyer['vat'] }}<br>@endif
                @if($buyer['address'])Адрес: {{ $buyer['address'] }}<br>@endif
                @if($buyer['mol'])МОЛ: {{ $buyer['mol'] }}<br>@endif
                <span class="muted">{{ $buyer['email'] }}</span>
            </td>
        </tr>
    </table>

    <table class="lines">
        <thead>
            <tr>
                <th style="width: 18px">№</th>
                <th>Услуга</th>
                <th class="right">Група</th>
                <th class="right">Кол.</th>
                <th class="right">Ед. цена</th>
                <th class="right">ДДС</th>
                <th class="right">Стойност</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>1</td>
                <td>{{ $line }}</td>
                <td class="right">{{ $taxGroup }}</td>
                <td class="right">1 бр.</td>
                <td class="right">{{ $net }}</td>
                <td class="right">{{ $noVat ? 'не се начислява' : $vatRate.'%' }}</td>
                <td class="right">{{ $net }}</td>
            </tr>
        </tbody>
    </table>

    <table class="totals">
        <tr><td>Данъчна основа</td><td class="right">{{ $net }} EUR</td></tr>
        @if($noVat)
            <tr><td>ДДС</td><td class="right">не се начислява</td></tr>
            <tr><td class="muted">Основание</td><td class="right muted">{{ $noVat }}</td></tr>
        @else
            <tr><td>ДДС {{ $vatRate }}%</td><td class="right">{{ $vat }} EUR</td></tr>
        @endif
        <tr class="due">
            <td>{{ $kind === 'credit' ? 'Сума за връщане' : 'Сума за плащане' }}</td>
            <td class="right">{{ $gross }} EUR</td>
        </tr>
        @if($paid)<tr><td class="muted" colspan="2" style="text-align: right">Платена изцяло</td></tr>@endif
    </table>

    @if($bank)
        <div class="bank">
            <h2>Данни за банковия превод</h2>
            <table>
                @foreach($bank as $label => $value)
                    <tr><td class="key">{{ $label }}</td><td class="value">{{ $value }}</td></tr>
                @endforeach
            </table>
        </div>
    @endif

    <table class="info">
        <tr>
            <td>
                <table>
                    @foreach($details as $label => $value)
                        <tr><td class="key">{{ $label }}</td><td>{{ $value }}</td></tr>
                    @endforeach
                </table>
                @if($kind !== 'proforma' && ($seller['mol'] ?? ''))
                    <div class="sign">Съставил: <strong>{{ $seller['mol'] }}</strong></div>
                @endif
            </td>
            @if($qr)<td class="side"><img class="qr" src="{{ $qr }}" alt="QR"></td>@endif
        </tr>
    </table>

    <div class="notes">
        @foreach($notes as $note)<p>{{ $note }}</p>@endforeach
        @if($kind !== 'proforma')<p>Документът е издаден електронно. Подпис и печат не са задължителни реквизити (чл. 6 от ЗСч и чл. 114 от ЗДДС).</p>@endif
    </div>
</body>
</html>

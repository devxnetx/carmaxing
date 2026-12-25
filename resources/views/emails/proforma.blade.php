<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<body style="font-family: sans-serif; color: #0f172a; line-height: 1.5;">
    <h2 style="margin: 0 0 12px;">{{ __('messages.wallet_proforma_subject', ['number' => $topup->proforma_number]) }}</h2>
    <p>{{ __('messages.wallet_proforma_mail', ['date' => $topup->expires_at?->copy()->timezone('Europe/Sofia')->format('d.m.Y')]) }}</p>
    <table cellpadding="4" style="border-collapse: collapse;">
        <tr><td>{{ __('messages.wallet_bank_holder') }}</td><td><strong>{{ $topup->bank_details['holder'] ?? '' }}</strong></td></tr>
        <tr><td>IBAN</td><td><strong>{{ $topup->bank_details['iban'] ?? '' }}</strong></td></tr>
        @if($topup->bank_details['bic'] ?? '')<tr><td>BIC</td><td><strong>{{ $topup->bank_details['bic'] }}</strong></td></tr>@endif
        <tr><td>{{ __('messages.wallet_bank_reference') }}</td><td><strong>{{ $topup->bank_details['reference'] ?? '' }}</strong></td></tr>
        <tr><td>{{ __('messages.wallet_bank_amount') }}</td><td><strong>{{ \App\Support\Money::euros((int) $topup->gross_cents) }}</strong></td></tr>
    </table>
    <p>{{ __('messages.wallet_proforma_note') }}</p>
</body>
</html>

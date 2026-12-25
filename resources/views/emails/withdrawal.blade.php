<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<body style="font-family: sans-serif; color: #0f172a; line-height: 1.5;">
    <h2 style="margin: 0 0 12px;">{{ __('messages.withdraw_mail_subject', ['number' => $refund->invoice->number]) }}</h2>
    <p>{{ __('messages.withdraw_mail_received', ['date' => $refund->created_at?->copy()->timezone('Europe/Sofia')->format('d.m.Y H:i:s')]) }}</p>
    <blockquote style="margin: 12px 0; padding: 8px 12px; border-left: 3px solid #2563eb;">
        {{ __('messages.withdraw_statement', ['name' => $refund->invoice->customer_name, 'number' => $refund->invoice->number, 'date' => $refund->invoice->issue_date?->format('d.m.Y')]) }}
    </blockquote>
    <p>{{ __('messages.withdraw_mail_amount', ['amount' => \App\Support\Money::euros((int) $refund->gross_cents)]) }}</p>
</body>
</html>

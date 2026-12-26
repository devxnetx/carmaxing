<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
</head>
<body style="font-family: system-ui, sans-serif; line-height: 1.5; color: #0f172a;">
    <p>{{ __('tenders.leads_mail_greeting', ['name' => $user->name]) }}</p>
    <p>{{ __('tenders.leads_mail_body', ['amount' => number_format((int) $bid->amount), 'vehicle' => $bid->tender->vehicleName()]) }}</p>
    <p>{{ __('tenders.leads_mail_revoke', ['time' => $bid->tender->ends_at->timezone('Europe/Sofia')->format('d.m.Y H:i')]) }}</p>
    <p>
        <a href="{{ route('tenders.show', $bid->tender) }}" style="color: #1d4ed8;">{{ __('tenders.leads_mail_cta') }}</a>
    </p>
</body>
</html>

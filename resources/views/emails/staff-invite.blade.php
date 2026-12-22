<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
</head>
<body style="font-family: DejaVu Sans, sans-serif; line-height: 1.5; color: #0f172a;">
    <p>{{ __('messages.staff_invite_mail_body', ['company' => $company->name]) }}</p>
    <p><a href="{{ route('login') }}">{{ __('messages.staff_invite_mail_action') }}</a></p>
</body>
</html>

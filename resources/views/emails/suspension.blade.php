<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
</head>
<body style="font-family: DejaVu Sans, sans-serif; line-height: 1.5; color: #0f172a;">
    <p>
        @if($companyName)
            {{ __('messages.suspension_mail_company', ['company' => $companyName, 'reason' => $reason]) }}
        @else
            {{ __('messages.suspension_mail_body', ['reason' => $reason]) }}
        @endif
    </p>
</body>
</html>

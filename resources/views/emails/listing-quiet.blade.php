<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
</head>
<body style="font-family: DejaVu Sans, sans-serif; line-height: 1.5; color: #0f172a;">
    <p>{{ __('messages.quiet_mail_greeting', ['name' => $user->name]) }}</p>
    <p>{{ __('messages.quiet_mail_body', ['vehicle' => $listing->composeDisplayTitle()]) }}</p>
    <p>
        <a href="{{ route('listings.edit', $listing) }}">{{ __('messages.quiet_mail_edit') }}</a><br>
        <a href="{{ route('listings.sold.show', $listing) }}">{{ __('messages.quiet_mail_sold') }}</a><br>
        <a href="{{ route('listings.quiet-keep', $listing) }}">{{ __('messages.quiet_mail_keep') }}</a>
    </p>
</body>
</html>

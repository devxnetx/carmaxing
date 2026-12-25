<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
</head>
<body style="font-family: system-ui, sans-serif; line-height: 1.5; color: #0f172a;">
    <p>{{ __('messages.auction_mail_greeting', ['name' => $user->name]) }}</p>
    <p>{{ __('messages.auction_mail_'.$kind, ['vehicle' => $listing->composeDisplayTitle(), 'amount' => number_format((int) $amount), 'reason' => $reason]) }}</p>
    <p>
        <a href="{{ route('listings.show', $listing) }}" style="color: #1d4ed8;">
            {{ __('messages.auction_mail_cta') }}
        </a>
    </p>
</body>
</html>

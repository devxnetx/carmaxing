<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
</head>
<body style="font-family: system-ui, sans-serif; line-height: 1.5; color: #0f172a;">
    <p>{{ __('messages.auction_mail_greeting', ['name' => $user->name]) }}</p>
    <p>{{ __('messages.expiry_mail_body', [
        'vehicle' => $listing->composeDisplayTitle(),
        'date' => $listing->expires_at?->timezone('Europe/Sofia')->format('d.m.Y'),
    ]) }}</p>
    <p>
        @if(! $listing->free_renewal_used)
            <a href="{{ route('listings.renew.show', $listing) }}">{{ __('messages.expiry_mail_renew') }}</a><br>
        @elseif($user->isCompany())
            <a href="{{ route('listings.renew.show', $listing) }}">{{ __('messages.expiry_mail_renew_paid') }}</a><br>
        @endif
        @if($user->isCompany())
            <a href="{{ route('listings.bump.show', $listing) }}">{{ __('messages.expiry_mail_bump') }}</a><br>
        @endif
        <a href="{{ route('listings.sold.show', $listing) }}">{{ __('messages.expiry_mail_sold') }}</a>
    </p>
</body>
</html>

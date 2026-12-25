@php
    $name = (string) $company->name;
    $initials = \App\Support\Initials::from($name);
    $logo = $company->logoUrl();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => \App\Support\CookieConsent::fromRequest()->guestTheme(auth()->user()?->theme ?: 'light') === 'dark'])>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $name }}</title>
    @vite(['resources/css/app.css'])
    <style>
        body { margin: 0; min-height: 100dvh; display: flex; align-items: center; justify-content: center; background: var(--color-bg); }
        .invite { width: min(100%, 420px); box-sizing: border-box; padding: 32px 24px; border: 1px solid var(--color-border); border-radius: 14px; background: var(--color-surface); text-align: center; }
        .invite-logo { width: 96px; height: 96px; margin: 0 auto; border-radius: 20px; overflow: hidden; background: var(--color-accent-soft); color: var(--color-link); display: flex; align-items: center; justify-content: center; font-size: 32px; font-weight: 800; }
        .invite-logo img { width: 100%; height: 100%; object-fit: cover; }
        .invite h1 { margin: 16px 0 0; font-size: 24px; font-weight: 800; line-height: 1.25; }
        .invite p { margin: 16px 0 0; font-size: 16px; line-height: 1.45; }
        .invite button { width: 100%; height: 48px; border-radius: 10px; font-size: 16px; font-weight: 700; cursor: pointer; }
        .invite-accept { margin-top: 28px; border: 0; background: var(--color-brand-600); color: #fff; }
        .invite-decline { margin-top: 10px; border: 1px solid var(--color-control-border); background: var(--color-surface); color: var(--color-text); }
    </style>
</head>
<body class="p-4">
    <div class="invite">
        <div class="invite-logo">
            @if($logo)
                <img src="{{ $logo }}" alt="">
            @else
                {{ $initials }}
            @endif
        </div>
        <h1>{{ $name }}</h1>
        <p>{{ __('messages.staff_invite_screen', ['company' => $name]) }}</p>
        <form method="POST" action="{{ route('staff.invite.accept', $invite) }}">
            @csrf
            <button type="submit" class="invite-accept">{{ __('messages.staff_invite_accept') }}</button>
        </form>
        <form method="POST" action="{{ route('staff.invite.decline', $invite) }}">
            @csrf
            <button type="submit" class="invite-decline">{{ __('messages.staff_invite_decline') }}</button>
        </form>
    </div>
</body>
</html>

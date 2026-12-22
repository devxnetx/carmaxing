@php
    $name = (string) $company->name;
    $initials = mb_strtoupper(mb_substr($name, 0, 2));
    $logo = $company->logoUrl();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $name }}</title>
    <style>
        body { margin: 0; min-height: 100dvh; display: flex; align-items: center; justify-content: center; background: #fff; color: #0f172a; font-family: system-ui, sans-serif; }
        .invite { width: min(100%, 420px); box-sizing: border-box; padding: 32px 24px; text-align: center; }
        .invite-logo { width: 96px; height: 96px; margin: 0 auto; border-radius: 24px; overflow: hidden; background: #1d4ed8; color: #fff; display: flex; align-items: center; justify-content: center; font-size: 32px; font-weight: 800; }
        .invite-logo img { width: 100%; height: 100%; object-fit: cover; }
        .invite h1 { margin: 16px 0 0; font-size: 22px; line-height: 1.25; }
        .invite p { margin: 16px 0 0; font-size: 16px; line-height: 1.45; }
        .invite button { width: 100%; height: 48px; border-radius: 12px; font-size: 16px; font-weight: 800; cursor: pointer; }
        .invite-accept { margin-top: 28px; border: 0; background: #1d4ed8; color: #fff; }
        .invite-decline { margin-top: 10px; border: 1.5px solid #cbd5e1; background: #fff; color: #0f172a; }
    </style>
</head>
<body>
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

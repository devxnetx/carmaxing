@props(['user'])

@php
    $profiles = \App\Support\ActingProfile::canSwitch($user)
        ? \App\Support\ActingProfile::profiles($user)
        : [];
@endphp

@if($profiles !== [])
    <div x-data="{ open: false }" x-on:open-profile-switch.window="open = true" x-cloak>
        <div
            x-show="open"
            class="profile-switch-page"
            role="dialog"
            aria-modal="true"
            aria-label="{{ __('messages.switch_profile_title') }}"
        >
            <style>
                .profile-switch-page { position: fixed; inset: 0; z-index: 80; background: #fff; color: #0f172a; display: flex; align-items: center; justify-content: center; padding: 24px; }
                .profile-switch-card { width: min(100%, 420px); }
                .profile-switch-card h2 { margin: 0 0 16px; font-size: 22px; line-height: 1.3; text-align: center; }
                .profile-switch-option { width: 100%; display: flex; align-items: center; gap: 12px; min-height: 64px; margin-top: 10px; padding: 10px 14px; border: 1.5px solid #e2e8f0; border-radius: 14px; background: #fff; text-align: left; font-size: 16px; font-weight: 700; color: inherit; cursor: pointer; }
                .profile-switch-option.is-current { border-color: #1d4ed8; }
                .profile-switch-mark { width: 44px; height: 44px; border-radius: 12px; overflow: hidden; background: #1d4ed8; color: #fff; display: flex; align-items: center; justify-content: center; flex: none; font-weight: 800; }
                .profile-switch-mark img { width: 100%; height: 100%; object-fit: cover; }
                .profile-switch-copy { flex: 1; min-width: 0; }
                .profile-switch-kind { display: block; font-size: 12px; font-weight: 600; color: #64748b; }
                .profile-switch-close { display: block; width: 100%; margin-top: 16px; height: 44px; border: 0; background: transparent; font-weight: 700; color: #64748b; cursor: pointer; }
            </style>
            <div class="profile-switch-card">
                <h2>{{ __('messages.switch_profile_title') }}</h2>
                @foreach($profiles as $profile)
                    <form method="POST" action="{{ route('profile.switch') }}">
                        @csrf
                        <input type="hidden" name="profile" value="{{ $profile['type'] === 'personal' ? 'personal' : $profile['id'] }}">
                        <button type="submit" class="profile-switch-option {{ $profile['current'] ? 'is-current' : '' }}">
                            <span class="profile-switch-mark">
                                @if($profile['logo_url'])
                                    <img src="{{ $profile['logo_url'] }}" alt="">
                                @else
                                    {{ mb_strtoupper(mb_substr((string) $profile['name'], 0, 1)) }}
                                @endif
                            </span>
                            <span class="profile-switch-copy">
                                <span class="profile-switch-kind">{{ $profile['type'] === 'personal' ? __('messages.profile_personal') : __('messages.account_company') }}</span>
                                {{ $profile['name'] }}
                            </span>
                        </button>
                    </form>
                @endforeach
                <button type="button" class="profile-switch-close" @click="open = false">{{ __('messages.close') }}</button>
            </div>
        </div>
    </div>
@endif

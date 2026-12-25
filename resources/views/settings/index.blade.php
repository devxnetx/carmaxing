@extends('layouts.app')

@section('title', __('messages.settings'))

@section('content')
<div class="mx-auto max-w-3xl space-y-5 px-4 py-5 lg:py-8">
    <h1 class="page-title">{{ __('messages.settings') }}</h1>

    <div class="card flex items-center gap-4 p-5">
        <div class="avatar-initials h-14 w-14 overflow-hidden text-lg">
            <div class="relative h-full w-full">
                <span class="absolute inset-0 flex items-center justify-center">{{ $user->initials() }}</span>
                @if($avatarUrl = $user->avatarUrl())
                    <img src="{{ $avatarUrl }}" alt="" class="relative z-10 h-full w-full object-cover" referrerpolicy="no-referrer" loading="lazy" onerror="this.remove()">
                @endif
            </div>
        </div>
        <div class="min-w-0">
            <div class="truncate font-semibold">{{ $user->name }}</div>
            <div class="truncate text-sm text-[var(--color-text-muted)]">{{ $user->email }}</div>
            <div class="mt-1 text-[0.8125rem] text-[var(--color-text-muted)]">{{ $user->isCompany() ? __('messages.account_company') : __('messages.account_private') }}</div>
        </div>
    </div>

    <form method="POST" action="{{ route('settings.update') }}" class="card space-y-4 p-5 sm:p-6">
        @csrf @method('PUT')
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="label">{{ __('messages.language') }}</label>
                <select name="locale" class="input">
                    <option value="bg" @selected($user->locale === 'bg')>Български</option>
                    <option value="en" @selected($user->locale === 'en')>English</option>
                </select>
            </div>
            {{-- Day/night mode — disabled for now, will return later
            <div>
                <label class="label">{{ __('messages.theme_light') }} / {{ __('messages.theme_dark') }}</label>
                <select name="theme" class="input">
                    <option value="light" @selected($user->theme === 'light')>{{ __('messages.theme_light') }}</option>
                    <option value="dark" @selected($user->theme === 'dark')>{{ __('messages.theme_dark') }}</option>
                </select>
            </div>
            --}}
        </div>
        @if($user->isPrivate())
            <div>
                <label class="label">{{ __('messages.phone') }}</label>
                <x-phone-input name="phone" :value="$user->phone" />
            </div>
        @endif
        <button type="submit" class="btn-primary">{{ __('messages.save') }}</button>
    </form>

    @if(\App\Support\ActingProfile::canTopUp($user))
        <section class="card space-y-4 p-5 sm:p-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="section-title">{{ __('messages.api_keys') }}</h2>
                    <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('messages.api_keys_help') }}</p>
                </div>
                <a href="{{ route('docs.api') }}" class="text-sm text-brand-600 hover:underline">{{ __('messages.api_docs') }}</a>
            </div>

            @if(session('new_api_key'))
                <div class="notice-warn">
                    <p class="font-medium">{{ __('messages.api_key_generated') }}</p>
                </div>
            @endif

            @php
                $apiKeyValue = session('new_api_key')
                    ?? ($activeApiKey
                        ? $activeApiKey->key_prefix.str_repeat('•', 44)
                        : '');
            @endphp

            <div x-data="{ visible: false }">
                <label class="label" for="api-key-display">{{ __('messages.api_key') }}</label>
                <div class="relative">
                    <input
                        id="api-key-display"
                        class="input w-full pr-11 font-mono text-[0.8125rem] disabled:cursor-not-allowed disabled:opacity-80"
                        value="{{ $apiKeyValue }}"
                        placeholder="{{ __('messages.api_key_empty') }}"
                        readonly
                        disabled
                        :type="visible ? 'text' : 'password'"
                    >
                    @if($apiKeyValue)
                        <button
                            type="button"
                            class="absolute inset-y-0 right-0 flex items-center px-3 text-[var(--color-text-muted)] hover:text-brand-600"
                            @click="visible = !visible"
                            :aria-label="visible ? '{{ __('messages.hide_api_key') }}' : '{{ __('messages.show_api_key') }}'"
                        >
                            <x-icon x-show="!visible" name="eye" class="h-5 w-5" />
                            <x-icon x-show="visible" x-cloak name="eye-off" class="h-5 w-5" />
                        </button>
                    @endif
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <form method="POST" action="{{ route('settings.api-keys.generate') }}">
                    @csrf
                    <button type="submit" class="btn-primary" @disabled($hasActiveApiKey)>
                        {{ __('messages.generate_key') }}
                    </button>
                </form>

                @if($hasActiveApiKey && $activeApiKey)
                    <form method="POST" action="{{ route('settings.api-keys.revoke', $activeApiKey) }}">
                        @csrf @method('DELETE')
                        <button type="submit" class="link-danger">{{ __('messages.revoke') }}</button>
                    </form>
                @endif
            </div>

            @if($hasActiveApiKey)
                <p class="text-sm text-[var(--color-text-muted)]">{{ __('messages.api_key_limit_reached') }}</p>
            @endif
        </section>
    @endif

    <section class="card space-y-3 p-5 sm:p-6">
        <h2 class="section-title">{{ __('messages.account_data_title') }}</h2>
        <p class="text-sm text-[var(--color-text-muted)]">{{ __('messages.account_data_text') }}</p>
        <div class="flex flex-wrap items-center gap-3">
            <a href="{{ route('account.data') }}" class="btn-secondary">{{ __('messages.account_data_download') }}</a>
            <a href="{{ route('account.delete') }}" class="link-danger">{{ __('messages.account_delete_link') }}</a>
        </div>
    </section>
</div>
@endsection
@extends('layouts.app')

@section('title', __('messages.account_delete_title').' — '.config('app.name'))
@section('meta_description', __('messages.account_delete_lead', ['app' => config('app.name')]))
@section('canonical', route('account.delete'))

@section('content')
<div class="mx-auto max-w-2xl space-y-5 px-4 py-5 lg:py-8">
    <div>
        <h1 class="page-title">{{ __('messages.account_delete_title') }}</h1>
        <p class="page-lead">{{ __('messages.account_delete_lead', ['app' => config('app.name')]) }}</p>
    </div>

    <section class="card space-y-4 p-5 sm:p-6">
        <div>
            <h2 class="section-title">{{ __('messages.account_delete_removed_title') }}</h2>
            <p class="mt-2 text-sm leading-relaxed text-[var(--color-text-muted)]">{{ __('messages.account_delete_removed') }}</p>
        </div>
        <div>
            <h2 class="section-title">{{ __('messages.account_delete_kept_title') }}</h2>
            <p class="mt-2 text-sm leading-relaxed text-[var(--color-text-muted)]">{{ __('messages.account_delete_keeps') }}</p>
        </div>
        <div>
            <h2 class="section-title">{{ __('messages.account_delete_money_title') }}</h2>
            <p class="mt-2 text-sm leading-relaxed text-[var(--color-text-muted)]">{{ __('messages.account_delete_money') }}</p>
        </div>
    </section>

    @if(! $summary)
        <section class="card space-y-4 p-5 sm:p-6">
            <p class="text-sm">{{ __('messages.account_delete_guest') }}</p>
            <a href="{{ route('login', ['redirect' => route('account.delete', absolute: false)]) }}" class="btn-primary w-full">{{ __('messages.account_delete_login') }}</a>
        </section>
    @elseif($summary['blocked'])
        <div class="notice-warn">{{ $summary['blocked'] }}</div>
    @else
        <section class="card space-y-4 p-5 sm:p-6">
            <p class="text-sm">{{ __('messages.account_delete_which') }} <strong class="break-words">{{ $summary['email'] ?: auth()->user()->name }}</strong></p>

            @if($summary['company'])
                <div class="notice-warn">{{ __('messages.account_delete_company', ['company' => $summary['company']]) }}</div>
            @endif
            @if($summary['refund_label'])
                <div class="notice-good">{{ __('messages.account_delete_refund', ['amount' => $summary['refund_label']]) }}</div>
            @endif
            @if($summary['lost_label'])
                <div class="notice-danger">{{ __('messages.account_delete_lost', ['amount' => $summary['lost_label']]) }}</div>
            @endif

            <p class="text-sm"><a href="{{ route('account.data') }}" class="text-brand-600 hover:underline">{{ __('messages.account_data_download') }}</a></p>
            @error('account')<p class="text-[0.8125rem] text-red-600">{{ $message }}</p>@enderror

            @if($summary['method'] === 'code' && ! session('deletion_code_sent'))
                <form method="POST" action="{{ route('account.delete.code') }}">
                    @csrf
                    <button type="submit" class="btn-danger w-full">{{ __('messages.account_delete_send_code') }}</button>
                    @error('code')<p class="mt-1 text-[0.8125rem] text-red-600">{{ $message }}</p>@enderror
                </form>
            @else
                <form method="POST" action="{{ route('account.delete.destroy') }}" class="space-y-4">
                    @csrf @method('DELETE')
                    @if($summary['method'] === 'code')
                        <div>
                            <label class="label" for="code">{{ __('messages.login_code_sent', ['email' => $summary['email']]) }}</label>
                            <input id="code" name="code" class="input text-center text-2xl tracking-[0.4em]" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus>
                            @error('code')<p class="mt-1 text-[0.8125rem] text-red-600">{{ $message }}</p>@enderror
                        </div>
                    @elseif($summary['method'] === 'password')
                        <div>
                            <label class="label" for="password">{{ __('messages.account_delete_password') }}</label>
                            <input id="password" name="password" type="password" class="input" autocomplete="current-password" required>
                            @error('password')<p class="mt-1 text-[0.8125rem] text-red-600">{{ $message }}</p>@enderror
                        </div>
                    @endif
                    <label class="flex items-start gap-3 text-sm">
                        <input type="checkbox" name="understood" value="1" class="mt-1" required>
                        <span>{{ __('messages.account_delete_understood') }}</span>
                    </label>
                    @error('understood')<p class="text-[0.8125rem] text-red-600">{{ $message }}</p>@enderror
                    <button type="submit" class="btn-danger w-full">{{ __('messages.account_delete_confirm') }}</button>
                </form>
                @if($summary['method'] === 'code')
                    <form method="POST" action="{{ route('account.delete.code') }}">
                        @csrf
                        <button type="submit" class="text-sm text-[var(--color-text-muted)] underline">{{ __('messages.login_code_resend') }}</button>
                    </form>
                @endif
            @endif
            <a href="{{ route('settings') }}" class="btn-secondary w-full">{{ __('messages.account_delete_stay') }}</a>
        </section>
    @endif
</div>
@endsection

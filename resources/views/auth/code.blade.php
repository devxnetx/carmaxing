@extends('layouts.app')

@section('title', __('messages.login_code_title'))

@section('content')
<div class="mx-auto flex min-h-[60vh] max-w-md items-center px-4 py-12">
    <div class="card w-full p-5 sm:p-8">
        <h1 class="page-title text-center">{{ __('messages.login_code_title') }}</h1>
        <p class="mt-2 text-center text-sm text-[var(--color-text-muted)]">{{ __('messages.login_code_sent', ['email' => $email]) }}</p>

        <form method="POST" action="{{ route('login.code') }}" class="mt-8 space-y-4">
            @csrf
            <div>
                <label class="label" for="code">{{ __('messages.login_code') }}</label>
                <input id="code" name="code" value="{{ old('code') }}" class="input text-center text-2xl tracking-[0.4em]" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus>
                @error('code')<p class="mt-1 text-[0.8125rem] text-red-600">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="btn-primary w-full">{{ __('messages.continue') }}</button>
        </form>

        <div class="mt-6 flex items-center justify-between text-sm">
            <form method="POST" action="{{ route('login.store') }}">
                @csrf
                <input type="hidden" name="email" value="{{ $email }}">
                <button type="submit" class="text-[var(--color-text-muted)] underline">{{ __('messages.login_code_resend') }}</button>
            </form>
            <a href="{{ route('login') }}" class="text-[var(--color-text-muted)] underline">{{ __('messages.login_change_email') }}</a>
        </div>
    </div>
</div>
@endsection

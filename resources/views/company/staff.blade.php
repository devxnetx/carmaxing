@extends('layouts.app')

@section('title', __('messages.staff'))

@section('content')
<div class="mx-auto max-w-3xl px-4 py-6 sm:py-8">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-bold">{{ __('messages.staff') }}</h1>
        <p class="text-sm text-[var(--color-text-muted)]">{{ $used }}/{{ $cap }}</p>
    </div>

    <form method="POST" action="{{ route('company.staff.store') }}" class="card space-y-4 p-5 sm:p-6">
        @csrf
        <div>
            <label class="label" for="staff-email">{{ __('messages.email') }}</label>
            <input id="staff-email" type="email" name="email" value="{{ old('email') }}" class="input" required maxlength="255">
            @error('email')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>
        <div>
            <label class="label" for="staff-role">{{ __('messages.staff_role') }}</label>
            <select id="staff-role" name="role" class="input">
                <option value="staff" @selected(old('role', 'staff') === 'staff')>{{ __('messages.staff_role_staff') }}</option>
            </select>
            @error('role')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>
        <button type="submit" class="btn-primary">{{ __('messages.staff_invite_send') }}</button>
    </form>

    <div class="card mt-6 divide-y divide-[var(--color-border)]">
        @forelse($members as $member)
            <div class="flex flex-wrap items-center justify-between gap-3 p-4">
                <div>
                    <div class="font-semibold">{{ $member->email }}</div>
                    <div class="text-sm text-[var(--color-text-muted)]">
                        {{ __('messages.staff_role_staff') }}
                        · {{ $member->status === 'accepted' ? __('messages.staff_accepted') : __('messages.staff_pending') }}
                    </div>
                </div>
                <form method="POST" action="{{ route('company.staff.destroy', $member) }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn-secondary text-sm">{{ __('messages.staff_revoke') }}</button>
                </form>
            </div>
        @empty
            <p class="p-5 text-sm text-[var(--color-text-muted)]">{{ __('messages.staff_empty') }}</p>
        @endforelse
    </div>
</div>
@endsection

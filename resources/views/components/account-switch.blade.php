@php
    $accounts = \App\Support\AuthenticatedAccounts::users();
    $currentId = (int) auth()->id();
@endphp

@if($accounts->count() > 1)
    <div x-data="{ open: false }" x-on:open-account-switch.window="open = true" x-cloak>
        <div
            x-show="open"
            class="profile-switch-page"
            role="dialog"
            aria-modal="true"
            aria-label="{{ __('messages.switch_account_title') }}"
        >
            <style>
                .profile-switch-page { position: fixed; inset: 0; z-index: 80; background: var(--color-surface); color: var(--color-text); display: flex; align-items: center; justify-content: center; padding: 24px; }
                .profile-switch-card { width: min(100%, 420px); }
                .profile-switch-card h2 { margin: 0 0 16px; font-size: 22px; line-height: 1.3; text-align: center; }
                .profile-switch-option { width: 100%; display: flex; align-items: center; gap: 12px; min-height: 64px; margin-top: 10px; padding: 10px 14px; border: 1px solid var(--color-border); border-radius: 14px; background: var(--color-surface); text-align: left; font-size: 16px; font-weight: 700; color: inherit; cursor: pointer; }
                .profile-switch-option.is-current { border-color: var(--color-link); background: var(--color-accent-soft); }
                .profile-switch-mark { width: 44px; height: 44px; border-radius: 12px; overflow: hidden; background: var(--color-accent-soft); color: var(--color-link); display: flex; align-items: center; justify-content: center; flex: none; font-weight: 800; }
                .profile-switch-mark img { width: 100%; height: 100%; object-fit: cover; }
                .profile-switch-copy { flex: 1; min-width: 0; }
                .profile-switch-kind { display: block; font-size: 13px; font-weight: 600; color: var(--color-text-muted); }
                .profile-switch-close { display: block; width: 100%; margin-top: 16px; height: 44px; border: 0; background: transparent; font-weight: 700; color: var(--color-text-muted); cursor: pointer; }
            </style>
            <div class="profile-switch-card">
                <h2>{{ __('messages.switch_account_title') }}</h2>
                @foreach($accounts as $account)
                    @php
                        $company = $account->isCompany() ? $account->company : null;
                        $title = $company ? (string) $company->name : (string) ($account->name ?: $account->email);
                        $image = $company ? $company->logoUrl() : $account->avatarUrl();
                        $labels = [$company ? __('messages.dealer_seller') : __('messages.profile_personal')];
                        if ($account->isAdmin()) {
                            $labels[] = __('admin.title');
                        }
                    @endphp
                    <form method="POST" action="{{ route('account.switch') }}">
                        @csrf
                        <input type="hidden" name="user" value="{{ $account->id }}">
                        <button type="submit" class="profile-switch-option {{ (int) $account->id === $currentId ? 'is-current' : '' }}">
                            <span class="profile-switch-mark">
                                @if($image)
                                    <img src="{{ $image }}" alt="">
                                @else
                                    {{ \App\Support\Initials::from($title) }}
                                @endif
                            </span>
                            <span class="profile-switch-copy">
                                <span class="profile-switch-kind">{{ implode(' · ', $labels) }}</span>
                                {{ $title }}
                                @if($account->email !== '' && $account->email !== $title)
                                    <span class="profile-switch-kind">{{ $account->email }}</span>
                                @endif
                            </span>
                        </button>
                    </form>
                @endforeach
                <button type="button" class="profile-switch-close" @click="open = false">{{ __('messages.close') }}</button>
            </div>
        </div>
    </div>
@endif

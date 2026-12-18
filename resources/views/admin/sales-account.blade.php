@if($user)
    <a href="{{ route('admin.users.show', $user) }}" class="font-medium text-brand-600 hover:underline">{{ $user->name }}</a>
    @if($user->company)
        <div class="mt-1 text-xs">
            <a href="{{ route('admin.companies.show', $user->company) }}" class="text-brand-600 hover:underline">{{ $user->company->name }}</a>
        </div>
    @endif
    <div class="mt-1 text-xs text-[var(--color-text-muted)]">{{ $user->email }}</div>
@else
    <span class="text-[var(--color-text-muted)]">—</span>
@endif

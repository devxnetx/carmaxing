@extends('layouts.admin')

@section('title', __('admin.edit_listing'))

@section('content')
<div class="mx-auto max-w-4xl">
    <div class="mb-6">
        <a href="{{ route('admin.listings.index') }}" class="text-sm text-brand-600 hover:underline">← {{ __('admin.nav_listings') }}</a>
        <div class="mt-2 flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold">{{ __('admin.edit_listing') }}</h1>
                <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ $listing->title }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('listings.show', $listing) }}" class="btn-secondary text-sm" target="_blank">{{ __('admin.view_public') }}</a>
                @if($listing->status->value !== 'published')
                    <form method="POST" action="{{ route('admin.listings.publish', $listing) }}">
                        @csrf
                        @include('listings.vin-confirm')
                        <button type="submit" class="btn-primary text-sm">{{ __('admin.publish') }}</button>
                    </form>
                @endif
                @if($listing->status->value !== 'archived')
                    <form method="POST" action="{{ route('admin.listings.archive', $listing) }}" onsubmit="return confirm(@js(__('admin.archive_confirm')))">
                        @csrf
                        @include('listings.auction-cancel-reason')
                        <button type="submit" class="btn-secondary text-sm text-red-600">{{ __('admin.archive') }}</button>
                    </form>
                @endif
            </div>
        </div>
    </div>

    <div class="card mb-6 p-4">
        <div class="grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div><span class="text-[var(--color-text-muted)]">{{ __('admin.owner') }}:</span> <a href="{{ route('admin.users.show', $listing->user) }}" class="text-brand-600 hover:underline">{{ $listing->user?->name }}</a></div>
            <div><span class="text-[var(--color-text-muted)]">{{ __('admin.status') }}:</span> {{ __('messages.listing_status_'.$listing->status->value) }}</div>
            <div><span class="text-[var(--color-text-muted)]">{{ __('messages.views') }}:</span> {{ number_format($listing->views_count) }}</div>
            <div><span class="text-[var(--color-text-muted)]">{{ __('messages.stats_phone_clicks') }}:</span> {{ number_format($listing->phone_clicks_count) }}</div>
        </div>
        <form method="POST" action="{{ route('admin.listings.status', $listing) }}" class="mt-4 flex flex-wrap items-end gap-3">
            @csrf
            @method('PUT')
            <div>
                <label class="label">{{ __('admin.change_status') }}</label>
                <select name="status" class="input">
                    @foreach(['published', 'archived', 'draft', 'sold'] as $status)
                        <option value="{{ $status }}" @selected($listing->status->value === $status)>{{ __('messages.listing_status_'.$status) }}</option>
                    @endforeach
                </select>
            </div>
            @include('listings.auction-cancel-reason')
            <button type="submit" class="btn-secondary text-sm">{{ __('admin.update_status') }}</button>
        </form>
    </div>

    @if($listing->isAuction())
        <div class="card mb-6 p-4">
            <h2 class="font-semibold">{{ __('messages.auction_bids') }}</h2>
            <p class="mt-1 text-sm text-[var(--color-text-muted)]">
                {{ __('messages.auction_start_price') }}: {{ number_format((int) $listing->auction_start_price) }} {{ __('messages.eur') }}
                · {{ __('messages.auction_ends') }}: {{ $listing->auction_ends_at?->timezone(config('app.timezone'))->format('d.m.Y H:i') }}
            </p>
            @forelse($listing->bids->sortByDesc('amount') as $bid)
                <div class="mt-3 flex items-center justify-between gap-3 border-t border-[var(--color-border)] pt-3 text-sm">
                    <div>
                        <div>
                            <span class="font-medium">{{ $bid->user?->name }}</span>
                            @if($bid->created_at)
                                <span class="text-xs text-[var(--color-text-muted)]">{{ $bid->created_at->locale(app()->getLocale())->diffForHumans() }}</span>
                            @endif
                        </div>
                        <div class="text-xs text-[var(--color-text-muted)]">{{ $bid->user?->phone }}</div>
                    </div>
                    <div class="text-right font-semibold">
                        {{ number_format($bid->amount) }} {{ __('messages.eur') }}
                        @if((int) $listing->accepted_bid_id === (int) $bid->id)
                            <div class="text-xs font-medium text-brand-600">{{ __('messages.auction_accepted') }}</div>
                        @endif
                    </div>
                </div>
            @empty
                <p class="mt-3 text-sm text-[var(--color-text-muted)]">{{ __('messages.auction_no_bids') }}</p>
            @endforelse
        </div>
    @endif

    @include('listings._form-body', [
        'formAction' => route('admin.listings.update', $listing),
        'cancelUrl' => route('admin.listings.index'),
        'submitLabel' => __('messages.save'),
    ])
</div>
@endsection
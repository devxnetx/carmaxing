@extends('layouts.app')

@section('title', __('ads.nav'))

@section('content')
<div class="mx-auto max-w-3xl px-4 py-6 sm:py-8">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold">{{ __('ads.nav') }}</h1>
            <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('ads.company_hint') }}</p>
        </div>
        <a href="{{ route('campaigns.create') }}" class="btn-primary">{{ __('ads.create') }}</a>
    </div>

    @if($campaigns->isEmpty())
        <div class="card mt-6 p-8 text-center text-[var(--color-text-muted)]">{{ __('ads.company_empty') }}</div>
    @else
        <div class="mt-6 space-y-3">
            @foreach($campaigns as $campaign)
                <article class="card p-4">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h2 class="font-semibold">{{ $campaign->name }}</h2>
                            <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ $campaign->spot->label() }}</p>
                        </div>
                        <p class="text-sm font-medium">
                            @if($campaign->status === \App\Models\AdCampaign::PENDING)
                                {{ __('ads.status_pending') }}
                            @elseif($campaign->is_paused)
                                {{ __('ads.status_paused') }}
                            @elseif($campaign->impressions_served >= $campaign->impression_limit)
                                {{ __('ads.status_ended') }}
                            @else
                                {{ __('ads.status_active') }}
                            @endif
                        </p>
                    </div>
                    @if($campaign->status === \App\Models\AdCampaign::ACTIVE)
                        <p class="mt-3 text-sm">{{ __('ads.impressions_progress', ['served' => number_format($campaign->impressions_served), 'limit' => number_format($campaign->impression_limit)]) }}</p>
                        <p class="mt-1 text-sm">{{ __('ads.clicks_progress', ['clicks' => number_format((int) $campaign->clicks), 'rate' => $campaign->clickRate() === null ? '—' : $campaign->clickRate().'%']) }}</p>
                        <p class="mt-1 text-xs text-[var(--color-text-muted)]">{{ __('ads.clicks_exclude_owner') }}</p>
                        <div class="mt-4 flex flex-wrap gap-2">
                            <form method="POST" action="{{ route('campaigns.pause', $campaign) }}">
                                @csrf
                                <button type="submit" class="btn-secondary">{{ $campaign->is_paused ? __('ads.resume') : __('ads.pause') }}</button>
                            </form>
                            <a href="{{ route('campaigns.invoice', $campaign) }}" class="btn-secondary">
                                <x-icon name="receipt" class="h-4 w-4" />
                                {{ __('messages.payment_invoice') }}
                            </a>
                        </div>
                    @endif
                </article>
            @endforeach
        </div>
        <div class="mt-4">{{ $campaigns->links() }}</div>
    @endif
</div>
@endsection

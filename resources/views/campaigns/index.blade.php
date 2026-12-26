@extends('layouts.app')

@section('title', __('ads.nav'))

@section('content')
<div class="mx-auto max-w-3xl px-4 py-5 lg:py-8">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="page-title">{{ __('ads.nav') }}</h1>
            <p class="page-lead">{{ __('ads.company_hint') }}</p>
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
                            @elseif($campaign->status === \App\Models\AdCampaign::REVIEW)
                                {{ __('ads.status_review') }}
                            @elseif($campaign->status === \App\Models\AdCampaign::REFUSED)
                                {{ __('ads.status_refused') }}
                            @elseif($campaign->status === \App\Models\AdCampaign::CANCELED)
                                {{ __('ads.status_canceled') }}
                            @elseif($campaign->is_paused)
                                {{ __('ads.status_paused') }}
                            @elseif($campaign->isUsedUp())
                                {{ __('ads.status_ended') }}
                            @elseif($campaign->status === \App\Models\AdCampaign::ACTIVE)
                                {{ __('ads.status_active') }}
                            @endif
                        </p>
                    </div>
                    @if(in_array($campaign->status, [\App\Models\AdCampaign::REVIEW, \App\Models\AdCampaign::ACTIVE], true))
                        <p class="mt-3 text-sm">{{ __('ads.impressions_progress', ['served' => number_format($campaign->impressions_served), 'limit' => number_format($campaign->impression_limit)]) }}</p>
                        <p class="mt-1 text-sm">{{ __('ads.clicks_progress', ['clicks' => number_format((int) $campaign->clicks), 'rate' => $campaign->clickRate() === null ? '—' : $campaign->clickRate().'%']) }}</p>
                        <p class="mt-1 text-[0.8125rem] text-[var(--color-text-muted)]">{{ __('ads.clicks_exclude_owner') }}</p>
                        <p class="mt-1 text-[0.8125rem] text-[var(--color-text-muted)]">{{ __('ads.counting', ['minutes' => (int) config('ads.repeat_minutes')]) }}</p>
                        @unless($campaign->isUsedUp())
                            @if($campaign->hasWaitingChange())
                                <p class="notice-warn mt-3">{{ __('ads.change_waiting') }}</p>
                            @elseif($campaign->change_refusal_reason)
                                <div class="notice-danger mt-3">
                                    <p>{{ __('ads.change_refused_buyer') }}</p>
                                    <p class="mt-1">{{ __('ads.refusal_reason') }}: {{ $campaign->change_refusal_reason }}</p>
                                </div>
                            @endif
                        @endunless
                        <div class="mt-4 flex flex-wrap gap-2">
                            @if($campaign->status === \App\Models\AdCampaign::ACTIVE)
                                <form method="POST" action="{{ route('campaigns.pause', $campaign) }}">
                                    @csrf
                                    <button type="submit" class="btn-secondary">{{ $campaign->is_paused ? __('ads.resume') : __('ads.pause') }}</button>
                                </form>
                                @if($campaign->invoice_number || $campaign->stripe_payment_intent_id)
                                    <a href="{{ route('campaigns.invoice', $campaign) }}" class="btn-secondary">
                                        <x-icon name="receipt" class="h-4 w-4" />
                                        {{ __('messages.payment_invoice') }}
                                    </a>
                                @endif
                            @endif
                            @unless($campaign->isUsedUp())
                                <a href="{{ route('campaigns.edit', $campaign) }}" class="btn-secondary">{{ __('ads.edit_creative') }}</a>
                            @endunless
                        </div>
                    @elseif($campaign->status === \App\Models\AdCampaign::REFUSED)
                        <p class="mt-3 text-sm">{{ $campaign->refusal_reason }}</p>
                        <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('ads.money_returned', ['amount' => \App\Support\Money::euros($campaign->unusedCents())]) }}</p>
                    @endif
                </article>
            @endforeach
        </div>
        <div class="mt-4">{{ $campaigns->links() }}</div>
    @endif
</div>
@endsection

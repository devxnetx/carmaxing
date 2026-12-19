@extends('layouts.app')

@section('title', __('messages.payment_history'))

@section('content')
<div class="mx-auto max-w-3xl px-4 py-6 sm:py-8">
    <h1 class="text-2xl font-bold">{{ __('messages.payment_history') }}</h1>

    @if($payments->isEmpty() && $campaigns->isEmpty())
        <div class="card mt-6 p-8 text-center text-[var(--color-text-muted)]">{{ __('messages.payment_empty') }}</div>
    @endif

    @if($payments->isNotEmpty())
        <div class="mt-6 space-y-3">
            @foreach($payments as $payment)
                <article class="card p-4">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h2 class="font-semibold">{{ $payment->plan_name }}</h2>
                            <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ $payment->listing?->title }}</p>
                        </div>
                        <p class="shrink-0 font-semibold text-brand-600">{{ $payment->priceLabel() }}</p>
                    </div>
                    <p class="mt-3 text-sm">
                        {{ __('messages.payment_paid_on', ['date' => $payment->starts_at?->format('d.m.Y')]) }}
                    </p>
                    <p class="mt-1 text-sm font-medium" @if($payment->paymentState() === 'active') style="color: {{ $payment->safeBorderColor() }}" @endif>
                        {{ $payment->paymentState() === 'active'
                            ? __('messages.boost_active_until', ['name' => $payment->plan_name, 'date' => $payment->ends_at?->format('d.m.Y')])
                            : __('messages.payment_expired') }}
                    </p>
                    <a href="{{ route('payments.invoice', $payment) }}" class="btn-secondary mt-4">
                        <x-icon name="receipt" class="h-4 w-4" />
                        {{ __('messages.payment_invoice') }}
                    </a>
                </article>
            @endforeach
        </div>
    @endif

    @if($campaigns->isNotEmpty())
        <div class="mt-6 space-y-3">
            @foreach($campaigns as $campaign)
                <article class="card p-4">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h2 class="font-semibold">{{ $campaign->name }}</h2>
                            <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ $campaign->spot->label() }}</p>
                        </div>
                        <p class="shrink-0 font-semibold text-brand-600">{{ $campaign->priceLabel() }}</p>
                    </div>
                    <p class="mt-3 text-sm">
                        {{ __('ads.impressions_progress', ['served' => number_format($campaign->impressions_served), 'limit' => number_format($campaign->impression_limit)]) }}
                    </p>
                    <a href="{{ route('campaigns.invoice', $campaign) }}" class="btn-secondary mt-4">
                        <x-icon name="receipt" class="h-4 w-4" />
                        {{ __('messages.payment_invoice') }}
                    </a>
                </article>
            @endforeach
        </div>
    @endif
</div>
@endsection

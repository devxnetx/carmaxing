@extends('layouts.admin')

@section('title', __('admin.nav_campaigns'))

@section('content')
<div class="w-full">
    <div class="mb-8 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold">{{ __('ads.heading') }}</h1>
            <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('ads.hint') }}</p>
        </div>
        <a href="{{ route('admin.campaigns.create') }}" class="btn-primary">{{ __('ads.create') }}</a>
    </div>

    @if($campaigns->isEmpty())
        <div class="card border border-dashed border-[var(--color-border)] p-8 text-sm text-[var(--color-text-muted)]">{{ __('ads.empty') }}</div>
    @else
        <x-admin-table :headers="[__('ads.heading'), __('ads.provider'), __('ads.spot'), __('ads.type'), __('ads.buyer'), __('ads.impression_limit'), '']">
            @foreach($campaigns as $campaign)
                <tr class="bg-[var(--color-surface)]">
                    <td class="px-4 py-3 font-medium">
                        {{ $campaign->name }}
                        @if($campaign->status === \App\Models\AdCampaign::REVIEW)
                            <div class="mt-1 text-xs text-amber-700">{{ __('ads.status_review') }}</div>
                        @elseif($campaign->status === \App\Models\AdCampaign::REFUSED)
                            <div class="mt-1 text-xs text-red-600">{{ __('ads.status_refused') }}</div>
                            @if($campaign->refusal_reason)
                                <div class="mt-1 text-xs text-[var(--color-text-muted)]">{{ $campaign->refusal_reason }}</div>
                            @endif
                        @endif
                    </td>
                    <td class="px-4 py-3">{{ $campaign->provider }}</td>
                    <td class="px-4 py-3">{{ $campaign->spot->label() }}</td>
                    <td class="px-4 py-3">{{ $campaign->isImpression() ? __('ads.type_impressions') : __('ads.type_affiliate') }}</td>
                    <td class="px-4 py-3">
                        @if($campaign->user)
                            @include('admin.sales-account', ['user' => $campaign->user])
                        @else
                            <span class="text-[var(--color-text-muted)]">{{ __('ads.house') }}</span>
                        @endif
                    </td>
                    <td class="px-4 py-3">
                        @if($campaign->isImpression())
                            {{ number_format($campaign->impressions_served) }} / {{ number_format($campaign->impression_limit) }}
                        @else
                            {{ $campaign->starts_at?->format('d.m.Y H:i') }} – {{ $campaign->ends_at?->format('d.m.Y H:i') }}
                        @endif
                        <div class="mt-1 text-xs text-[var(--color-text-muted)]">{{ __('ads.clicks_progress', ['clicks' => number_format((int) $campaign->clicks), 'rate' => $campaign->clickRate() === null ? '—' : $campaign->clickRate().'%']) }}</div>
                        @if($campaign->is_paused)
                            <div class="mt-1 text-xs text-red-600">{{ __('ads.paused') }}</div>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-right">
                        @if($campaign->status === \App\Models\AdCampaign::REVIEW)
                            <form method="POST" action="{{ route('admin.campaigns.approve', $campaign) }}" class="mb-2">
                                @csrf
                                <button type="submit" class="btn-primary text-sm">{{ __('ads.approve') }}</button>
                            </form>
                            <form method="POST" action="{{ route('admin.campaigns.refuse', $campaign) }}" class="mb-2 space-y-2">
                                @csrf
                                <input name="reason" required maxlength="500" class="input text-sm" placeholder="{{ __('ads.refusal_reason') }}">
                                <button type="submit" class="btn-secondary text-sm text-red-600">{{ __('ads.refuse') }}</button>
                            </form>
                        @endif
                        <x-admin-action icon="pencil" :href="route('admin.campaigns.edit', $campaign)">{{ __('admin.plan_edit') }}</x-admin-action>
                    </td>
                </tr>
            @endforeach
        </x-admin-table>
        <p class="mt-4 text-xs text-[var(--color-text-muted)]">{{ __('ads.clicks_exclude_owner') }}</p>
        <div class="mt-4">{{ $campaigns->links() }}</div>
    @endif
</div>
@endsection

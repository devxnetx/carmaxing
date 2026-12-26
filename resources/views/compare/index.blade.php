@extends('layouts.app')

@section('title', __('messages.compare'))

@section('content')
<div class="mx-auto max-w-7xl px-4 py-5 lg:py-8" x-data="{ onlyDifferences: false }">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="page-title">{{ __('messages.compare') }}</h1>
            <p class="page-lead">{{ __('messages.compare_subtitle') }}</p>
        </div>
        @if($listings->isNotEmpty())
            <button type="button" x-data @click="fetch('{{ route('compare.clear') }}', { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content } }).then(() => location.reload())" class="btn-secondary">
                {{ __('messages.compare_clear') }}
            </button>
        @endif
    </div>

    @if($listings->isEmpty())
        <div class="card mt-6 p-12 text-center text-[var(--color-text-muted)]">
            <p>{{ __('messages.compare_empty') }}</p>
            <a href="{{ route('search') }}" class="btn-primary mt-4 inline-flex">{{ __('messages.search') }}</a>
        </div>
    @else
        @if($listings->count() > 1)
            <label class="mt-5 inline-flex min-h-[2.75rem] cursor-pointer items-center gap-2 text-sm font-medium">
                <input type="checkbox" x-model="onlyDifferences" class="h-5 w-5">
                {{ __('messages.compare_only_differences') }}
            </label>
        @endif
        <div class="mt-3 overflow-x-auto">
            <table class="w-full min-w-[720px] border-collapse text-sm">
                <thead>
                    <tr>
                        <th class="sticky left-0 z-10 bg-[var(--color-surface)] p-3 text-left font-medium text-[var(--color-text-muted)]">{{ __('messages.specifications') }}</th>
                        @foreach($listings as $listing)
                            @php $unavailable = \App\Support\ComparePresenter::unavailableLabel($listing); @endphp
                            <th class="min-w-[11rem] border-l border-[var(--color-border)] p-3 text-left align-top">
                                <a href="{{ route('listings.show', $listing) }}" class="font-semibold hover:text-brand-600">{{ $listing->vehicleName() }}</a>
                                @if($listing->ad_name)
                                    <div class="mt-0.5 line-clamp-2 text-[0.8125rem] text-[var(--color-text-muted)]">{{ $listing->ad_name }}</div>
                                @endif
                                @if($listing->images->first())
                                    <a href="{{ route('listings.show', $listing) }}" tabindex="-1" aria-hidden="true">
                                        <x-listing-image :image="$listing->images->first()" size="medium" alt="" class="mt-2 h-24 w-full rounded-lg object-cover{{ $unavailable ? ' opacity-50 grayscale' : '' }}" :width="160" :height="120" />
                                    </a>
                                @endif
                                @if($unavailable)
                                    <div class="mt-2 inline-block rounded-md bg-[var(--color-surface-3)] px-2 py-1 text-[0.8125rem] font-semibold">{{ $unavailable }}</div>
                                @endif
                                <button
                                    type="button"
                                    @click="fetch(@js(route('compare.remove', $listing)), { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content } }).then(() => location.reload())"
                                    class="mt-1 flex min-h-[2.75rem] items-center gap-1 text-[0.8125rem] font-medium text-[var(--color-text-muted)] hover:text-[var(--color-text)]"
                                    aria-label="{{ __('messages.compare_remove') }}: {{ $listing->vehicleName() }}"
                                >
                                    <x-icon name="x" class="h-4 w-4" /> {{ __('messages.compare_remove_short') }}
                                </button>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-[var(--color-border)]">
                    @foreach($sections as $section)
                        <tr class="bg-[var(--color-surface-3)]"@if(! collect($section['rows'])->contains('differs', true)) x-show="! onlyDifferences"@endif>
                            <td colspan="{{ $listings->count() + 1 }}" class="p-3 text-[0.8125rem] font-semibold uppercase tracking-wide text-[var(--color-text-muted)]">
                                {{ $section['label'] }}
                            </td>
                        </tr>
                        @foreach($section['rows'] as $row)
                            <tr @class(['compare-differs' => $row['differs']])@if(! $row['differs']) x-show="! onlyDifferences"@endif>
                                <td class="sticky left-0 z-10 bg-[var(--color-surface)] p-3 font-medium text-[var(--color-text-muted)]">{{ $row['label'] }}</td>
                                @foreach($row['values'] as $value)
                                    <td class="border-l border-[var(--color-border)] p-3 align-top">
                                        @if($value === true)
                                            <x-icon name="check" class="h-5 w-5 text-brand-600" /><span class="sr-only">{{ __('messages.compare_yes') }}</span>
                                        @elseif($value === false || $value === null)
                                            <span class="text-[var(--color-text-muted)]">—</span>
                                        @else
                                            {{ $value }}
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection

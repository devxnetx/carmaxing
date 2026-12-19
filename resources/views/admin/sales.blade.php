@extends('layouts.admin')

@section('title', __('admin.area_sales'))

@section('content')
<div class="w-full">
    <div class="mb-8 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold">{{ __('admin.area_sales') }}</h1>
            <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('admin.area_sales_hint') }}</p>
        </div>
        <a href="{{ route('admin.sales.create') }}" class="btn-primary">{{ __('admin.plan_create') }}</a>
    </div>

    @if($plans->isEmpty())
        <div class="card border border-dashed border-[var(--color-border)] p-8">
            <h2 class="text-lg font-semibold">{{ __('admin.sales_empty') }}</h2>
            <p class="mt-2 max-w-xl text-sm text-[var(--color-text-muted)]">{{ __('admin.sales_empty_hint') }}</p>
        </div>
    @else
        <div class="overflow-hidden rounded-xl border border-[var(--color-border)]">
            <table class="w-full text-sm">
                <thead class="bg-[var(--color-surface-3)]">
                    <tr>
                        <th class="px-4 py-3 text-left">{{ __('admin.plan_name') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('admin.plan_price') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('admin.plan_duration') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('admin.plan_color') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('admin.plan_priority') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('messages.status') }}</th>
                        <th class="px-4 py-3 text-right"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[var(--color-border)]">
                    @foreach($plans as $plan)
                        <tr class="bg-[var(--color-surface)]">
                            <td class="px-4 py-3">
                                <div class="font-medium">{{ $plan->name }}</div>
                                @if($plan->description)
                                    <div class="mt-1 max-w-md text-xs text-[var(--color-text-muted)]">{{ $plan->description }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3">{{ $plan->priceLabel() }}</td>
                            <td class="px-4 py-3">{{ __('messages.boost_days', ['days' => $plan->duration_days]) }}</td>
                            <td class="px-4 py-3">
                                <span class="inline-block h-5 w-5 rounded border border-[var(--color-border)]" style="background: {{ $plan->safeBorderColor() }}"></span>
                            </td>
                            <td class="px-4 py-3">{{ $plan->priority }}</td>
                            <td class="px-4 py-3">{{ $plan->is_active ? __('admin.plan_active') : __('admin.plan_hidden') }}</td>
                            <td class="px-4 py-3 text-right">
                                <x-admin-action icon="pencil" :href="route('admin.sales.edit', $plan)">{{ __('admin.plan_edit') }}</x-admin-action>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection

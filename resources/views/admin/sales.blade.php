@extends('layouts.admin')

@section('title', __('admin.nav_plans'))

@section('content')
<div class="w-full">
    <x-admin-heading :title="__('admin.nav_plans')" :hint="__('admin.plans_hint')">
        <a href="{{ route('admin.sales.create') }}" class="btn-primary">{{ __('admin.plan_create') }}</a>
    </x-admin-heading>

    @if($plans->isEmpty())
        <div class="card border border-dashed border-[var(--color-border)] p-8">
            <h2 class="text-lg font-semibold">{{ __('admin.sales_empty') }}</h2>
            <p class="mt-2 max-w-xl text-sm text-[var(--color-text-muted)]">{{ __('admin.sales_empty_hint') }}</p>
        </div>
    @else
        <x-admin-table :headers="[__('admin.plan_name'), __('admin.plan_price'), __('admin.plan_duration'), __('admin.plan_color'), __('admin.plan_priority'), __('messages.status'), '']">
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
        </x-admin-table>
        <p class="mt-4 text-xs text-[var(--color-text-muted)]">{{ __('admin.plan_priority_hint') }}</p>
    @endif
</div>
@endsection

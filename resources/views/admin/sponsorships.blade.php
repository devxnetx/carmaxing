@extends('layouts.admin')

@section('title', __('admin.sales_active_heading'))

@section('content')
<div class="w-full">
    <div class="mb-8">
        <h1 class="text-2xl font-bold">{{ __('admin.sales_active_heading') }}</h1>
        <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('admin.sales_active_hint') }}</p>
    </div>

    @if($sponsorships->isEmpty())
        <div class="card border border-dashed border-[var(--color-border)] p-8 text-sm text-[var(--color-text-muted)]">{{ __('admin.sales_active_empty') }}</div>
    @else
        <x-admin-table :headers="[
            __('admin.sales_col_car'),
            __('admin.sales_col_plan'),
            __('admin.sales_col_buyer'),
            __('admin.sales_col_time_left'),
            __('admin.sales_col_ends'),
            '',
        ]">
            @foreach($sponsorships as $sponsorship)
                <tr class="bg-[var(--color-surface)]">
                    <td class="px-4 py-3">@include('admin.sales-car', ['listing' => $sponsorship->listing])</td>
                    <td class="px-4 py-3">{{ $sponsorship->plan_name }}</td>
                    <td class="px-4 py-3">@include('admin.sales-account', ['user' => $sponsorship->user])</td>
                    <td class="px-4 py-3 font-medium">{{ $sponsorship->timeLeftLabel() }}</td>
                    <td class="px-4 py-3">{{ $sponsorship->ends_at?->format('d.m.Y H:i') }}</td>
                    <td class="px-4 py-3 text-right">
                        <x-admin-action icon="link" :href="$sponsorship->adminPaymentUrl($perPage)">{{ __('admin.sales_payment_link') }}</x-admin-action>
                    </td>
                </tr>
            @endforeach
        </x-admin-table>

        <div class="mt-4">{{ $sponsorships->links() }}</div>
    @endif
</div>
@endsection

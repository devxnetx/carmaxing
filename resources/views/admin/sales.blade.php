@extends('layouts.admin')

@section('title', __('admin.area_sales'))

@section('content')
<div class="w-full">
    <div class="mb-8">
        <h1 class="text-2xl font-bold">{{ __('admin.plans_heading') }}</h1>
        <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('admin.area_sales_hint') }}</p>
    </div>

    <form method="POST" action="{{ route('admin.sales.store') }}" class="card mb-8 space-y-4 border border-[var(--color-border)] p-5">
        @csrf
        @include('admin.sales-fields', ['plan' => null])
        <button type="submit" class="btn-primary">{{ __('admin.plan_create') }}</button>
    </form>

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
                                <a href="{{ route('admin.sales.edit', $plan) }}" class="text-brand-600 hover:underline">{{ __('admin.plan_edit') }}</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <h2 class="mb-4 mt-12 text-lg font-semibold">{{ __('admin.sales_active_heading') }}</h2>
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
                        <a href="{{ route('admin.sales') }}#payment-{{ $sponsorship->id }}" class="text-brand-600 hover:underline">{{ __('admin.sales_payment_link') }}</a>
                    </td>
                </tr>
            @endforeach
        </x-admin-table>
    @endif

    <h2 class="mb-4 mt-12 text-lg font-semibold">{{ __('admin.sales_payments_heading') }}</h2>
    @if($payments->isEmpty())
        <div class="card border border-dashed border-[var(--color-border)] p-8 text-sm text-[var(--color-text-muted)]">{{ __('admin.sales_payments_empty') }}</div>
    @else
        <x-admin-table :headers="[
            __('admin.sales_col_when'),
            __('admin.sales_col_car'),
            __('admin.sales_col_account'),
            __('admin.sales_col_plan'),
            __('admin.sales_col_amount'),
            __('messages.status'),
            __('admin.sales_col_invoice'),
        ]">
            @foreach($payments as $payment)
                <tr id="payment-{{ $payment->id }}" class="bg-[var(--color-surface)]">
                    <td class="px-4 py-3">{{ ($payment->starts_at ?? $payment->created_at)?->format('d.m.Y H:i') }}</td>
                    <td class="px-4 py-3">@include('admin.sales-car', ['listing' => $payment->listing])</td>
                    <td class="px-4 py-3">@include('admin.sales-account', ['user' => $payment->user])</td>
                    <td class="px-4 py-3">{{ $payment->plan_name }}</td>
                    <td class="px-4 py-3">{{ $payment->priceLabel() }}</td>
                    <td class="px-4 py-3">{{ $payment->paymentStatusLabel() }}</td>
                    <td class="px-4 py-3">
                        @if($payment->isPaid())
                            <a href="{{ route('payments.invoice', $payment) }}" class="inline-flex items-center gap-1 text-brand-600 hover:underline">
                                <x-icon name="receipt" class="h-4 w-4" />
                                {{ __('messages.payment_invoice') }}
                            </a>
                            @if($payment->invoice_number)
                                <div class="mt-1 text-xs text-[var(--color-text-muted)]">{{ $payment->invoice_number }}</div>
                            @endif
                        @else
                            <span class="text-[var(--color-text-muted)]">—</span>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-admin-table>
    @endif
</div>
@endsection

@extends('layouts.admin')

@section('title', __('admin.sales_payments_heading'))

@section('content')
<div class="w-full">
    <div class="mb-8">
        <h1 class="text-2xl font-bold">{{ __('admin.sales_payments_heading') }}</h1>
        <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('admin.sales_payments_hint') }}</p>
    </div>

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
                            <x-admin-action icon="receipt" :href="route('payments.invoice', $payment)">{{ __('messages.payment_invoice') }}</x-admin-action>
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

        <div class="mt-4">{{ $payments->links() }}</div>
    @endif
</div>
@endsection

@extends('layouts.admin')

@section('title', __('admin.sales_payments_heading'))

@section('content')
<div class="w-full">
    <x-admin-heading :title="__('admin.sales_payments_heading')" :hint="__('admin.sales_payments_hint')" />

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
                    <td class="px-4 py-3">{{ ($payment->starts_at ?? $payment->created_at)?->timezone('Europe/Sofia')->format('d.m.Y H:i') }}</td>
                    <td class="px-4 py-3">@include('admin.sales-car', ['listing' => $payment->listing])</td>
                    <td class="px-4 py-3">@include('admin.sales-account', ['user' => $payment->user])</td>
                    <td class="px-4 py-3">{{ $payment->plan_name }}</td>
                    <td class="px-4 py-3">{{ $payment->priceLabel() }}</td>
                    <td class="px-4 py-3">{{ $payment->paymentStatusLabel() }}</td>
                    <td class="px-4 py-3">
                        @if($payment->invoice_number)
                            <x-admin-action icon="receipt" :href="route('payments.invoice', $payment)">{{ $payment->invoice_number }}</x-admin-action>
                        @elseif($payment->isPaid())
                            <span class="text-[var(--color-text-muted)]">{{ __('admin.sales_from_balance') }}</span>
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

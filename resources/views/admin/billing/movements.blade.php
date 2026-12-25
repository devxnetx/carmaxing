@extends('layouts.admin')

@section('title', __('admin.nav_movements'))

@section('content')
<div class="w-full">
    <x-admin-heading :title="__('admin.nav_movements')" :hint="__('admin.movements_hint')" />

    <x-admin-filters :action="route('admin.movements')">
        <label class="min-w-56 flex-1 text-xs">{{ __('admin.billing_customer') }}
            <input name="q" value="{{ $search }}" class="input mt-1 w-full" placeholder="{{ __('admin.movements_search_hint') }}">
        </label>
        <label class="text-xs">{{ __('admin.movements_kind') }}
            <select name="reason" class="input mt-1">
                <option value="">{{ __('admin.billing_show_all') }}</option>
                @foreach($reasons as $option)
                    <option value="{{ $option }}" @selected($reason === $option)>{{ __('admin.movement_'.$option) }}</option>
                @endforeach
            </select>
        </label>
    </x-admin-filters>

    @if($rows->isEmpty())
        <div class="card p-8 text-sm text-[var(--color-text-muted)]">{{ __('admin.movements_empty') }}</div>
    @else
        <x-admin-table :headers="[__('admin.sales_col_when'), __('admin.billing_customer'), __('admin.movements_kind'), __('admin.billing_amount'), __('admin.movements_after'), '']">
            @foreach($rows as $row)
                @php $credit = $row->direction === \App\Models\WalletTransaction::CREDIT; @endphp
                <tr class="bg-[var(--color-surface)]">
                    <td class="px-4 py-3 whitespace-nowrap">{{ $row->created_at?->timezone('Europe/Sofia')->format('d.m.Y H:i') }}</td>
                    <td class="px-4 py-3">@include('admin.sales-account', ['user' => $row->user])</td>
                    <td class="px-4 py-3">
                        <div class="font-medium">{{ __('admin.movement_'.$row->reason) }}</div>
                        <div class="mt-1 text-xs text-[var(--color-text-muted)]">{{ $row->description }}</div>
                    </td>
                    <td class="px-4 py-3 font-medium whitespace-nowrap {{ $credit ? 'text-green-700' : '' }}">{{ $credit ? '+' : '−' }}{{ \App\Support\Money::euros((int) $row->amount_cents) }}</td>
                    <td class="px-4 py-3 whitespace-nowrap">{{ \App\Support\Money::euros((int) $row->balance_after_cents) }}</td>
                    <td class="px-4 py-3 text-right">
                        @if($row->invoice_id)
                            <x-admin-action icon="receipt" :href="route('admin.billing.show', $row->invoice_id)">{{ __('messages.invoice') }}</x-admin-action>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-admin-table>
        <div class="mt-4">{{ $rows->links() }}</div>
    @endif
</div>
@endsection

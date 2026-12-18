@extends('layouts.admin')

@section('title', __('admin.area_sales'))

@section('content')
<div class="w-full">
    <div class="mb-8">
        <h1 class="text-2xl font-bold">{{ __('admin.area_sales') }}</h1>
        <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('admin.area_sales_hint') }}</p>
    </div>

    <div class="card border border-dashed border-[var(--color-border)] p-8">
        <h2 class="text-lg font-semibold">{{ __('admin.sales_empty') }}</h2>
        <p class="mt-2 max-w-xl text-sm text-[var(--color-text-muted)]">{{ __('admin.sales_empty_hint') }}</p>
    </div>
</div>
@endsection

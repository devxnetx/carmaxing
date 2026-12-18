@extends('layouts.admin')

@section('title', __('admin.plan_create'))

@section('content')
<div class="w-full max-w-3xl">
    <a href="{{ route('admin.sales') }}" class="text-sm text-brand-600 hover:underline">← {{ __('admin.area_sales') }}</a>
    <h1 class="mt-3 text-2xl font-bold">{{ __('admin.plan_create') }}</h1>

    <form method="POST" action="{{ route('admin.sales.store') }}" class="card mt-6 space-y-4 border border-[var(--color-border)] p-5">
        @csrf
        @include('admin.sales-fields', ['plan' => null])
        <button type="submit" class="btn-primary">{{ __('admin.plan_create') }}</button>
    </form>
</div>
@endsection

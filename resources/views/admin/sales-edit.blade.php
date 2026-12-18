@extends('layouts.admin')

@section('title', $plan->name)

@section('content')
<div class="w-full max-w-3xl">
    <a href="{{ route('admin.sales') }}" class="text-sm text-brand-600 hover:underline">← {{ __('admin.plans_heading') }}</a>
    <h1 class="mt-3 text-2xl font-bold">{{ $plan->name }}</h1>

    <form method="POST" action="{{ route('admin.sales.update', $plan) }}" class="card mt-6 space-y-4 border border-[var(--color-border)] p-5">
        @csrf
        @method('PUT')
        @include('admin.sales-fields', ['plan' => $plan])
        <button type="submit" class="btn-primary">{{ __('admin.plan_save') }}</button>
    </form>
</div>
@endsection

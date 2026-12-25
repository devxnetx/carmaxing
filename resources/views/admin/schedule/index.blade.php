@extends('layouts.admin')

@section('title', __('admin.nav_schedule'))

@section('content')
<div class="w-full">
    <div class="mb-6">
        <h1 class="text-2xl font-bold">{{ __('admin.schedule_heading') }}</h1>
        <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('admin.schedule_intro') }}</p>
    </div>

    @include('admin.schedule.calendar')
</div>
@endsection

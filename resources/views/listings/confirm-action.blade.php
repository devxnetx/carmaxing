@extends('layouts.app')

@section('title', $title)

@section('content')
<div class="mx-auto max-w-lg px-4 py-10">
    <div class="card p-6">
        <h1 class="text-xl font-bold">{{ $title }}</h1>
        <p class="mt-2 text-sm text-[var(--color-text-muted)]">{{ $body }}</p>
        <form method="POST" action="{{ $action }}" class="mt-6">
            @csrf
            <button type="submit" class="btn-primary">{{ $button }}</button>
        </form>
    </div>
</div>
@endsection

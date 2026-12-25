@extends('layouts.app')

@section('title', $title)

@section('content')
<div class="mx-auto max-w-lg px-4 py-5 lg:py-8">
    <div class="card p-4 sm:p-6">
        <h1 class="page-title">{{ $title }}</h1>
        <p class="page-lead">{{ $body }}</p>
        <form method="POST" action="{{ $action }}" class="mt-6">
            @csrf
            <button type="submit" class="btn-primary">{{ $button }}</button>
        </form>
    </div>
</div>
@endsection

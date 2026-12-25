@extends('layouts.app')

@section('title', $title . ' — ' . config('app.name'))
@section('meta_description', $sections[0]['body'] ?? $title)
@section('canonical', route('pages.about'))

@section('content')
<div class="mx-auto max-w-3xl px-4 py-5 lg:py-8">
    <h1 class="page-title">{{ $title }}</h1>

    <div class="mt-8 space-y-6">
        @foreach($sections as $section)
            <section class="card p-4 sm:p-6">
                <h2 class="section-title">{{ $section['heading'] }}</h2>
                <p class="mt-3 text-sm leading-relaxed text-[var(--color-text-muted)]">{{ $section['body'] }}</p>
            </section>
        @endforeach
    </div>
</div>
@endsection
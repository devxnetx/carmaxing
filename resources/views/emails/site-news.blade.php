@extends('emails.layout')

@section('preheader', \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', $post->body), 90))
@section('reason', $important ? __('emails.news.reason_important', ['app' => config('app.name')]) : __('emails.kinds.news.why'))

@section('body')
    <x-email.title :eyebrow="$important ? __('emails.news.eyebrow_important') : __('emails.news.eyebrow')" :tone="$important ? 'warn' : 'brand'">{{ $post->title }}</x-email.title>
    <x-email.text>{{ __('emails.greeting', ['name' => $user->name]) }}</x-email.text>
    <div data-typed style="margin:0 0 24px;font-size:16px;line-height:1.65;color:#0b1220;white-space:pre-line;">{{ $post->body }}</div>
    <x-email.button :href="route('home')">{{ __('emails.news.cta') }}</x-email.button>
@endsection

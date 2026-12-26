@extends('emails.layout')

@section('reason', __('emails.letter_reason', ['app' => config('app.name')]))
@section('no_settings', '1')

@section('body')
    <div class="em-letter">{!! $messageHtml !!}</div>
@endsection

@extends('emails.layout')

@section('preheader', __('emails.deleted.text'))
@section('reason', __('emails.deleted.reason', ['app' => config('app.name')]))

@section('body')
    <x-email.title>{{ __('emails.deleted.title') }}</x-email.title>
    <x-email.text>{{ __('emails.deleted.text') }}</x-email.text>
    @if($refundCents > 0)
        <x-email.note tone="good">{{ __('messages.account_delete_refund', ['amount' => \App\Support\Money::euros($refundCents)]) }}</x-email.note>
    @endif
    @if($keepsInvoices)
        <x-email.text muted>{{ __('messages.account_delete_keeps') }}</x-email.text>
    @endif
@endsection

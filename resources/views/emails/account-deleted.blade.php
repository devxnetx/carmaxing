@extends('emails.layout')

@section('body')
    <p>{{ __('messages.account_deleted_body') }}</p>
    @if($refundCents > 0)
        <p>{{ __('messages.account_delete_refund', ['amount' => \App\Support\Money::euros($refundCents)]) }}</p>
    @endif
    @if($keepsInvoices)
        <p>{{ __('messages.account_delete_keeps') }}</p>
    @endif
@endsection

@extends('emails.layout')

@section('preheader', __('emails.withdrawal.amount', ['amount' => \App\Support\Money::euros((int) $refund->gross_cents)]))

@section('body')
    <x-email.title :eyebrow="__('emails.invoice.eyebrow')">{{ __('emails.withdrawal.title') }}</x-email.title>
    <x-email.text>{{ __('emails.withdrawal.text', ['date' => \App\Support\EmailCar::time($refund->created_at, 'd.m.Y H:i:s')]) }}</x-email.text>
    <x-email.note>{{ __('messages.withdraw_statement', ['name' => $refund->invoice->customer_name, 'number' => $refund->invoice->number, 'date' => $refund->invoice->issue_date?->format('d.m.Y')]) }}</x-email.note>
    <x-email.note tone="good">{{ __('emails.withdrawal.amount', ['amount' => \App\Support\Money::euros((int) $refund->gross_cents)]) }}</x-email.note>
@endsection

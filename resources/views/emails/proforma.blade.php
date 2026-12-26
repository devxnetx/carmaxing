@extends('emails.layout')

@section('preheader', __('emails.proforma.preheader', ['amount' => $amount, 'date' => $date]))

@section('body')
    <x-email.title :eyebrow="__('emails.proforma.subject', ['number' => $topup->proforma_number])">{{ __('emails.proforma.title', ['amount' => $amount, 'date' => $date]) }}</x-email.title>
    <x-email.text>{{ __('emails.proforma.text') }}</x-email.text>
    <x-email.facts :rows="[
        __('emails.proforma.holder') => $topup->bank_details['holder'] ?? '',
        'IBAN' => $topup->bank_details['iban'] ?? '',
        'BIC' => $topup->bank_details['bic'] ?? '',
        __('emails.proforma.reference') => $topup->bank_details['reference'] ?? '',
        __('emails.proforma.amount') => $amount,
    ]" />
    <x-email.note tone="warn">{{ __('emails.proforma.note') }}</x-email.note>
@endsection

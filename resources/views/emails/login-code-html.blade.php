@extends('emails.layout')

@section('body')
    <p>{{ __('messages.login_code_email_intro') }}</p>
    <p style="margin:24px 0;font-size:32px;font-weight:800;letter-spacing:8px;color:#18181b;">{{ $code }}</p>
    <p>{{ __('messages.login_code_email_expire') }}</p>
@endsection

{{-- Tables and inline styles, because Outlook and Gmail ignore most of modern CSS. --}}
@php
    $app = config('app.name', 'CARMAXING');
    $stopUrl ??= null;
    $reason = trim($__env->yieldContent('reason')) ?: e(__('emails.footer.account', ['app' => $app]));
    $foot = 'color:#526077;text-decoration:underline;';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <meta name="format-detection" content="telephone=no, date=no, address=no, email=no">
    <title>{{ $app }}</title>
    <style>
        .em-letter p { margin: 0 0 16px; }
        .em-letter ul, .em-letter ol { margin: 0 0 16px; padding-left: 24px; }
        @media (max-width: 520px) {
            .em-pad { padding-left: 20px !important; padding-right: 20px !important; }
            .em-title { font-size: 22px !important; }
            .em-button, .em-button a { width: 100% !important; box-sizing: border-box !important; }
            .em-thumb { width: 104px !important; }
            .em-thumb img, .em-thumb div { width: 104px !important; height: 78px !important; }
        }
    </style>
</head>
<body style="margin:0;padding:0;background:#f4f6fa;font-family:Manrope,'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;color:#0b1220;-webkit-text-size-adjust:100%;">
    <div data-preheader style="display:none;max-height:0;overflow:hidden;opacity:0;color:#f4f6fa;font-size:1px;line-height:1px;">@yield('preheader'){!! str_repeat('&#8199;&#847; ', 60) !!}</div>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f4f6fa" style="background:#f4f6fa;">
        <tr>
            <td align="center" style="padding:28px 12px 36px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;">
                    <tr>
                        <td class="em-pad" style="padding:0 32px 18px;">
                            <a href="{{ route('home') }}" style="text-decoration:none;color:#0b1220;">
                                <img src="{{ asset('email/logo.png') }}" width="36" height="36" alt="" style="display:inline-block;vertical-align:middle;border:0;width:36px;height:36px;">
                                <span style="display:inline-block;vertical-align:middle;padding-left:8px;font-size:20px;line-height:36px;font-weight:700;letter-spacing:-0.01em;color:#0b1220;">{{ $app }}</span>
                            </a>
                        </td>
                    </tr>
                    <tr>
                        <td class="em-pad" bgcolor="#ffffff" style="padding:32px 32px 14px;background:#ffffff;border:1px solid #dce3ec;border-radius:16px;font-size:16px;line-height:1.6;color:#0b1220;">
                            @yield('body')
                        </td>
                    </tr>
                    <tr>
                        <td class="em-pad" style="padding:20px 32px 0;font-size:13px;line-height:1.6;color:#526077;">
                            <p style="margin:0 0 10px;">{!! $reason !!}</p>
                            @if($stopUrl)
                                <p style="margin:0 0 10px;">
                                    <a href="{{ $stopUrl }}" style="{{ $foot }}font-weight:600;">{{ __('emails.footer.stop') }}</a>
                                    @hasSection('no_settings')
                                    @else
                                        &nbsp;·&nbsp; <a href="{{ route('subscriptions.index') }}" style="{{ $foot }}">{{ __('emails.footer.settings') }}</a>
                                    @endif
                                </p>
                            @endif
                            <p style="margin:0;">
                                <a href="{{ route('home') }}" style="{{ $foot }}">{{ __('emails.footer.site') }}</a>
                                &nbsp;·&nbsp; <a href="{{ route('pages.contact') }}" style="{{ $foot }}">{{ __('emails.footer.contact') }}</a>
                                &nbsp;·&nbsp; <a href="{{ route('legal.privacy') }}" style="{{ $foot }}">{{ __('emails.footer.privacy') }}</a>
                            </p>
                            <p style="margin:10px 0 0;">&copy; {{ date('Y') }} {{ $app }}</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>

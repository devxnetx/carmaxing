@props(['tone' => 'plain'])
@php
    [$back, $ink] = [
        'plain' => ['#f1f4f9', '#0b1220'],
        'good' => ['#e3f6ea', '#0b6b3a'],
        'warn' => ['#fdf1d8', '#8a4b00'],
        'danger' => ['#fdeceb', '#b42318'],
    ][$tone];
@endphp
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 20px;">
    <tr><td bgcolor="{{ $back }}" style="padding:14px 16px;border-radius:10px;background:{{ $back }};font-size:15px;line-height:1.55;color:{{ $ink }};">{{ $slot }}</td></tr>
</table>

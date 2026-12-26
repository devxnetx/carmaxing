@props(['eyebrow' => null, 'tone' => 'brand'])
@php
    [$back, $ink] = [
        'brand' => ['#e6eeff', '#1d4ed8'],
        'good' => ['#e3f6ea', '#0b6b3a'],
        'warn' => ['#fdf1d8', '#8a4b00'],
        'danger' => ['#fdeceb', '#b42318'],
    ][$tone];
@endphp
@if($eyebrow)
<p style="margin:0 0 12px;"><span style="display:inline-block;padding:4px 10px;border-radius:999px;background:{{ $back }};color:{{ $ink }};font-size:13px;line-height:18px;font-weight:700;">{{ $eyebrow }}</span></p>
@endif
<h1 class="em-title" style="margin:0 0 14px;font-size:25px;line-height:1.25;font-weight:700;letter-spacing:-0.01em;color:#0b1220;">{{ $slot }}</h1>

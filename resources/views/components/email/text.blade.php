@props(['muted' => false, 'gap' => 16])
<p style="margin:0 0 {{ $gap }}px;{{ $muted ? 'font-size:14px;line-height:1.55;color:#526077;' : 'font-size:16px;line-height:1.6;color:#0b1220;' }}">{{ $slot }}</p>

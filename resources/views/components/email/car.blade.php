{{-- One car with a large photo. --}}
@props(['car'])
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 22px;border:1px solid #dce3ec;border-radius:12px;border-collapse:separate;overflow:hidden;">
    @if($car['image'])
        <tr><td style="font-size:0;line-height:0;"><a href="{{ $car['url'] }}"><img src="{{ $car['image'] }}" width="534" alt="{{ $car['title'] }}" style="display:block;width:100%;max-width:100%;height:auto;max-height:340px;object-fit:cover;border:0;border-radius:11px 11px 0 0;font-size:14px;line-height:20px;color:#526077;background:#eef2f7;"></a></td></tr>
    @endif
    <tr>
        <td style="padding:16px 18px;">
            <a href="{{ $car['url'] }}" style="font-size:17px;line-height:1.35;font-weight:700;color:#0b1220;text-decoration:none;">{{ $car['title'] }}</a>
            @if($car['facts'])<div style="padding-top:3px;font-size:14px;line-height:1.5;color:#526077;">{{ $car['facts'] }}</div>@endif
            @if($car['price'])
                <div style="padding-top:8px;font-size:20px;line-height:1.3;font-weight:800;color:#0b1220;">{{ $car['price'] }}
                    @if($car['old_price'])<span style="font-size:15px;font-weight:500;color:#526077;text-decoration:line-through;">{{ $car['old_price'] }}</span>@endif
                </div>
            @endif
            @if($car['ends_at'])<div style="padding-top:6px;font-size:14px;line-height:1.5;color:#8a4b00;font-weight:600;">{{ __('emails.auction.ends') }}: {{ $car['ends_at'] }}</div>@endif
        </td>
    </tr>
</table>

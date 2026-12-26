{{-- A list of cars with small photos. --}}
@props(['cars'])
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 20px;border-top:1px solid #dce3ec;">
    @foreach($cars as $car)
        <tr>
            <td class="em-thumb" width="136" valign="top" style="width:136px;padding:14px 14px 14px 0;border-bottom:1px solid #dce3ec;">
                <a href="{{ $car['url'] }}" style="text-decoration:none;">
                    @if($car['image'])
                        <img src="{{ $car['image'] }}" width="136" height="102" alt="" style="display:block;width:136px;height:102px;object-fit:cover;border:0;border-radius:8px;background:#eef2f7;">
                    @else
                        <div style="width:136px;height:102px;border-radius:8px;background:#eef2f7;"></div>
                    @endif
                </a>
            </td>
            <td valign="top" style="padding:14px 0;border-bottom:1px solid #dce3ec;">
                <a href="{{ $car['url'] }}" style="font-size:16px;line-height:1.35;font-weight:700;color:#0b1220;text-decoration:none;">{{ $car['title'] }}</a>
                @if($car['facts'])<div style="padding-top:2px;font-size:14px;line-height:1.5;color:#526077;">{{ $car['facts'] }}</div>@endif
                @if($car['price'])
                    <div style="padding-top:5px;font-size:17px;line-height:1.35;font-weight:800;color:#0b1220;">{{ $car['price'] }}
                        @if($car['old_price'])<span style="font-size:14px;font-weight:500;color:#526077;text-decoration:line-through;">{{ $car['old_price'] }}</span>@endif
                    </div>
                @endif
                @if($car['ends_at'])<div style="padding-top:3px;font-size:14px;line-height:1.5;font-weight:600;color:#8a4b00;">{{ __('emails.auction.ends') }}: {{ $car['ends_at'] }}</div>@endif
            </td>
        </tr>
    @endforeach
</table>

@props(['rows'])
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 20px;border-top:1px solid #dce3ec;">
    @foreach($rows as $label => $value)
        @if(filled($value))
            <tr>
                <td valign="top" width="1%" style="white-space:nowrap;padding:10px 12px 10px 0;border-bottom:1px solid #dce3ec;font-size:15px;line-height:1.5;color:#526077;">{{ $label }} </td>
                <td valign="top" align="right" style="padding:10px 0;border-bottom:1px solid #dce3ec;font-size:15px;line-height:1.5;font-weight:700;color:#0b1220;word-break:break-word;">{{ $value }}</td>
            </tr>
        @endif
    @endforeach
</table>

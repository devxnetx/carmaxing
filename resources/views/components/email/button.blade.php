@props(['href', 'plain' => false])
<table role="presentation" class="em-button" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 12px;">
    <tr>
        <td align="center" bgcolor="{{ $plain ? '#ffffff' : '#1d4ed8' }}" style="border-radius:10px;background:{{ $plain ? '#ffffff' : '#1d4ed8' }};border:1px solid {{ $plain ? '#bcc7d5' : '#1d4ed8' }};">
            <a href="{{ $href }}" style="display:inline-block;padding:13px 24px;font-size:16px;line-height:20px;font-weight:700;text-decoration:none;color:{{ $plain ? '#0b1220' : '#ffffff' }};border-radius:10px;">{{ $slot }}</a>
        </td>
    </tr>
</table>

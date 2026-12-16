{{-- The email with the form link (FormLinks::send): English, plain enough for every mail program --}}
@php $accent = preg_match('/^#[0-9a-f]{3,8}$/i', (string) $company->header_color) ? $company->header_color : '#cb6b4f'; @endphp
<!doctype html>
<html lang="en">
<body style="margin:0;padding:24px 12px;background:#f4f5f7;font-family:'Segoe UI',Arial,sans-serif;font-size:15px;line-height:1.55;color:#1d2939">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center">
<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="width:100%;max-width:560px;background:#ffffff;border-radius:12px"><tr><td style="padding:28px">
    <p style="margin:0 0 18px;font-size:17px;font-weight:600">{{ $company->company_name }}</p>
    <p style="margin:0 0 14px">{{ $link->name ? 'Dear ' . $link->name . ',' : 'Hello,' }}</p>
    <p style="margin:0 0 14px">{{ $position ? 'We would like to consider you for the position of ' . $position->title . '.' : 'We would like to know more about you for our open positions.' }}
        Please fill in a short form with your details and attach your resume.</p>
    @if ($link->message)<p style="margin:0 0 14px">{!! nl2br(e($link->message)) !!}</p>@endif
    <p style="margin:22px 0"><a href="{{ $url }}" style="display:inline-block;padding:12px 22px;background:{{ $accent }};color:#ffffff;border-radius:8px;text-decoration:none;font-weight:600">Open the form</a></p>
    <p style="margin:0 0 14px;font-size:13.5px;color:#667085">The link is personal to you and works once, until {{ $until }}. If the button does not open, copy this address into your browser:<br>
        <a href="{{ $url }}" style="color:{{ $accent }};word-break:break-all">{{ $url }}</a></p>
    <p style="margin:18px 0 0">Regards,<br>HR team, {{ $company->company_name }}</p>
</td></tr></table>
</td></tr></table>
</body>
</html>

{{-- The email with the link (JoiningForms::send): English, plain enough for every mail program --}}
@php $accent = preg_match('/^#[0-9a-f]{3,8}$/i', (string) $company->header_color) ? $company->header_color : '#cb6b4f'; @endphp
<!doctype html>
<html lang="en">
<body style="margin:0;padding:24px 12px;background:#f4f5f7;font-family:'Segoe UI',Arial,sans-serif;font-size:15px;line-height:1.55;color:#1d2939">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center">
<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="width:100%;max-width:560px;background:#ffffff;border-radius:12px"><tr><td style="padding:28px">
    <p style="margin:0 0 18px;font-size:17px;font-weight:600">{{ $company->company_name }}</p>
    <p style="margin:0 0 14px">Dear {{ $form->name }},</p>
    @if ($form->returned_at)
        <p style="margin:0 0 14px">Thank you for filling in your joining form. Please correct the following and send it again:</p>
        <p style="margin:0 0 14px;padding:12px 14px;background:#fffaeb;border-radius:8px">{!! nl2br(e($form->note)) !!}</p>
        <p style="margin:0 0 14px">Everything you filled in is still there.</p>
    @else
        <p style="margin:0 0 14px">Welcome! Before you join, please fill in your details and attach your documents. Keep your PAN card, Aadhaar card, bank details, a photo and your education certificates ready.</p>
        @if ($form->message)<p style="margin:0 0 14px">{!! nl2br(e($form->message)) !!}</p>@endif
        <p style="margin:0 0 14px">You can save it and finish later.</p>
    @endif
    <p style="margin:22px 0"><a href="{{ $url }}" style="display:inline-block;padding:12px 22px;background:{{ $accent }};color:#ffffff;border-radius:8px;text-decoration:none;font-weight:600">Open my joining form</a></p>
    <p style="margin:0 0 14px;font-size:13.5px;color:#667085">The link is personal, so please do not share it. It works until {{ $until }}. If the button does not open, copy this address into your browser:<br>
        <a href="{{ $url }}" style="color:{{ $accent }};word-break:break-all">{{ $url }}</a></p>
    <p style="margin:18px 0 0">Regards,<br>HR team, {{ $company->company_name }}</p>
</td></tr></table>
</td></tr></table>
</body>
</html>

{{-- The email with a quote's link (QuoteLinks::email): the message as written, and a button. English. --}}
@php $accent = preg_match('/^#[0-9a-f]{3,8}$/i', (string) $company->header_color) && strtolower($company->header_color) !== '#1d82f5' ? $company->header_color : '#b5573a'; @endphp
<!doctype html>
<html lang="en">
<body style="margin:0;padding:24px 12px;background:#f4f5f7;font-family:'Segoe UI',Arial,sans-serif;font-size:15px;line-height:1.55;color:#1d2939">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center">
<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="width:100%;max-width:560px;background:#ffffff;border-radius:12px"><tr><td style="padding:28px">
    <p style="margin:0 0 18px;font-size:17px;font-weight:600">{{ $company->company_name }}</p>
    <p style="margin:0 0 14px">{!! str_replace(e($url), '<a href="' . e($url) . '" style="color:' . $accent . ';word-break:break-all">' . e($url) . '</a>', nl2br(e($text))) !!}</p>
    <p style="margin:22px 0 0"><a href="{{ $url }}" style="display:inline-block;padding:12px 22px;background:{{ $accent }};color:#ffffff;border-radius:8px;text-decoration:none;font-weight:600">Open the quotation</a></p>
</td></tr></table>
</td></tr></table>
</body>
</html>

{{-- One quote as it prints (QuoteController::sheet): the preview and the PDF. Tables only (DomPDF); DejaVu Sans for the rupee sign. --}}
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Quotation {{ $q->number }}</title>
<style>
    @page { margin: 12mm 12mm 30mm 12mm; }
    * { box-sizing: border-box; }
    body { font-family: "DejaVu Sans", Arial, sans-serif; font-size: 10.5px; color: #1d2433; margin: 0; line-height: 1.35; }
    body.on-screen { background: #fff; padding: 22px 26px 60px; max-width: 900px; margin: 0 auto; }
    table { border-collapse: collapse; width: 100%; }
    td, th { vertical-align: top; }
    .logo img { height: 46px; }
    .title { text-align: right; }
    .title b { display: block; font-size: 19px; letter-spacing: 1px; color: #c0603c; text-transform: uppercase; }
    .title span { font-size: 9.5px; color: #6b7280; }
    .rule { height: 3px; background: #c0603c; margin: 8px 0 10px; }
    .box { border: 1px solid #d5d9e0; } .box td { padding: 7px 9px; }
    .lbl { font-size: 8.5px; text-transform: uppercase; letter-spacing: .6px; color: #6b7280; margin-bottom: 2px; }
    .strong { font-weight: bold; font-size: 11.5px; }
    .kv td { padding: 1.5px 0; border: 0; } .kv td.k { color: #6b7280; width: 42%; }
    .items { margin-top: 10px; }
    .items th { background: #f3f4f6; border: 1px solid #d5d9e0; padding: 5px; font-size: 8.5px; text-transform: uppercase; letter-spacing: .3px; text-align: left; }
    .items td { border: 1px solid #e3e6eb; padding: 5px; font-size: 10px; }
    .items .n { text-align: right; white-space: nowrap; }
    .items .desc { color: #6b7280; font-size: 9.5px; margin-top: 2px; white-space: pre-line; }
    .totals td { padding: 3px 6px; border: 0; } .totals td.n { text-align: right; width: 130px; white-space: nowrap; }
    .totals tr.grand td { border-top: 1.5px solid #1d2433; font-weight: bold; font-size: 12.5px; padding-top: 6px; }
    .pre { white-space: pre-line; }
    .sec { margin-top: 12px; font-weight: bold; font-size: 11px; color: #c0603c; text-transform: uppercase; letter-spacing: .5px; }
    .mark { position: fixed; top: 38%; left: 0; right: 0; text-align: center; font-size: 72px; font-weight: bold; letter-spacing: 8px; color: rgba(192, 96, 60, .09); transform: rotate(-24deg); }
    .on-screen .mark { position: absolute; }
    .foot { position: fixed; left: 0; right: 0; bottom: -24mm; text-align: center; }
    .on-screen .foot { position: static; margin-top: 26px; }
    .foot .co { color: #c0603c; font-weight: bold; font-size: 12px; } .foot .addr { font-size: 8.5px; margin: 2px 0 3px; }
    .foot table td { font-size: 8.5px; width: 33%; } .foot .bar { height: 4px; background: #c0603c; margin-top: 3px; }
    .muted { color: #6b7280; }
</style>
</head>
<body class="{{ $forPdf ? 'in-pdf' : 'on-screen' }}">
@php
    use AppModules\Crm\Support\Options;
    $fmt = company()->date_format;
    $n = fn ($v) => \AppModules\Crm\Support\Money::num((float) $v, 2, $q->currency);
    $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.') . '%';
    $state = fn ($code) => $code ? (($states[$code] ?? $code) . ' (' . $code . ')') : '—';
    $final = in_array($q->status, ['approved', 'sent', 'accepted'], true);
@endphp
@if (!$final)<div class="mark">{{ $q->status === 'revised' ? 'SUPERSEDED' : (in_array($q->status, ['expired', 'declined'], true) ? strtoupper($q->status) : 'DRAFT') }}</div>@endif

<div class="foot">
    <div class="co">{{ $letter['footer_company'] }}</div>
    <div class="addr">{{ $letter['footer_address'] }}</div>
    <table><tr><td style="text-align:left">{{ $letter['footer_phone'] }}</td><td style="text-align:center">{{ $letter['footer_website'] }}</td><td style="text-align:right">{{ $letter['footer_email'] }}</td></tr></table>
    <div class="bar"></div>
</div>

<table>
    <tr>
        <td class="logo">@if ($logo)<img src="{{ $logo }}" alt="">@else<b style="font-size: 16px">{{ $letter['footer_company'] }}</b>@endif</td>
        <td class="title"><b>Quotation</b><span>{{ $q->number }} · {{ \Carbon\Carbon::parse($q->updated_at)->format($fmt) }}</span></td>
    </tr>
</table>
<div class="rule"></div>

<table class="box">
    <tr>
        <td style="width: 55%">
            <div class="lbl">To</div>
            <div class="strong">{{ $account->company_name ?? $q->client_name }}</div>
            @if ($contact)<div>Kind attn: {{ $contact->contact_name }}{{ $contact->title ? ', ' . $contact->title : '' }}</div>@endif
            @if (!empty($account->address))<div class="pre">{{ $account->address }}</div>@endif
            @if (!empty($account->gst_number))<div>GSTIN: {{ $account->gst_number }}</div>@endif
        </td>
        <td>
            <table class="kv">
                <tr><td class="k">Quote no.</td><td>{{ $q->number }}</td></tr>
                <tr><td class="k">Reference</td><td>{{ $q->opp_number }}</td></tr>
                <tr><td class="k">Valid until</td><td>{{ $q->validity_date ? \Carbon\Carbon::parse($q->validity_date)->format($fmt) : '—' }}</td></tr>
                <tr><td class="k">Place of supply</td><td>{{ $q->supply_type === 'export' ? 'Export of services' : $state($q->place_of_supply) }}</td></tr>
                @if ($gst && $gst->gstin)<tr><td class="k">Our GSTIN</td><td>{{ $gst->gstin }}</td></tr>@endif
                <tr><td class="k">Prepared by</td><td>{{ $preparer }}</td></tr>
            </table>
        </td>
    </tr>
</table>

<div style="margin-top: 10px"><b>Subject: {{ $q->opp_name }}</b></div>
@if ($q->intro)<div class="pre" style="margin-top: 6px">{{ $q->intro }}</div>@endif

<table class="items">
    <thead><tr><th style="width: 4%">#</th><th>Service</th><th style="width: 9%">SAC</th><th style="width: 8%" class="n">Qty</th><th style="width: 9%">Unit</th><th style="width: 13%" class="n">Rate</th><th style="width: 14%" class="n">Amount</th></tr></thead>
    <tbody>
        @foreach ($lines as $i => $l)
            <tr><td>{{ $i + 1 }}</td><td><b>{{ $l->service }}</b>@if ($l->description)<div class="desc">{{ $l->description }}</div>@endif</td><td>{{ $l->sac }}</td>
                <td class="n">{{ rtrim(rtrim(number_format((float) $l->qty, 3), '0'), '.') }}</td><td>{{ Options::label('unit', $l->unit) }}</td>
                <td class="n">{{ $n($l->rate) }}</td><td class="n">{{ $n($l->amount) }}</td></tr>
        @endforeach
    </tbody>
</table>

<table style="margin-top: 6px"><tr><td style="width: 50%"></td><td>
    <table class="totals">
        <tr><td>Sub-total</td><td class="n">{{ $n($q->sub_total) }}</td></tr>
        @if ((float) $q->discount_amount > 0)<tr><td>Discount ({{ $pct($q->discount_pct) }})</td><td class="n">-{{ $n($q->discount_amount) }}</td></tr>
            <tr><td>Value before tax</td><td class="n">{{ $n($q->value) }}</td></tr>@endif
        @if ($q->supply_type === 'intra')
            <tr><td>CGST @ {{ $pct($q->tax_pct / 2) }}</td><td class="n">{{ $n($q->cgst) }}</td></tr>
            <tr><td>SGST @ {{ $pct($q->tax_pct / 2) }}</td><td class="n">{{ $n($q->sgst) }}</td></tr>
        @elseif ($q->supply_type === 'inter')
            <tr><td>IGST @ {{ $pct($q->tax_pct) }}</td><td class="n">{{ $n($q->igst) }}</td></tr>
        @else
            <tr><td>GST: export under LUT{{ $q->lut_reference ? ' ' . $q->lut_reference : '' }}</td><td class="n">0.00</td></tr>
        @endif
        <tr class="grand"><td>Total ({{ $q->currency }})</td><td class="n">{{ $n($q->total) }}</td></tr>
    </table>
</td></tr></table>

<div class="sec">Terms</div>
<table class="kv">
    <tr><td class="k" style="width: 25%">Payment</td><td>{{ Options::label('payment_terms', $q->payment_terms) }}</td></tr>
    @if ($q->delivery_terms)<tr><td class="k">Delivery</td><td>{{ $q->delivery_terms }}</td></tr>@endif
    <tr><td class="k">Validity</td><td>This offer is valid until {{ $q->validity_date ? \Carbon\Carbon::parse($q->validity_date)->format($fmt) : '—' }}.</td></tr>
</table>
@if ($q->notes)<div class="pre" style="margin-top: 6px">{{ $q->notes }}</div>@endif

<table style="margin-top: 26px"><tr><td></td><td style="text-align: right; width: 45%">For {{ $letter['footer_company'] }}<div style="height: 48px"></div>Authorised signatory</td></tr></table>
</body>
</html>

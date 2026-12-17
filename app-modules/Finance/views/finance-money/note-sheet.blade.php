{{-- A GST credit / debit note as it prints (Receivables::noteHtml): the page and the PDF. Like the invoice: supplier and
     recipient GSTIN, place of supply, the original invoice's number and date, lines with HSN / SAC, CGST + SGST or IGST,
     a tax summary, the total in words. --}}
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>{{ $note->number }}</title>
@include('finance-money.sheet-style')
</head>
<body class="{{ $forPdf ? 'in-pdf' : 'on-screen' }}">
@php
    $credit = $note->type === 'credit';
    $intra = $note->supply_type !== 'inter';
    $supply = ($d['title'] ?? 'Tax Invoice') !== 'Bill of Supply';
    $state = fn ($code) => $code ? (($states[$code] ?? $code) . ' (' . $code . ')') : '—';
    $pan = $s->gstin ? substr($s->gstin, 2, 10) : null;
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    $rate = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    $tax = (float) $note->cgst + (float) $note->sgst + (float) $note->igst;
@endphp

@if ($note->status !== 'issued')<div class="mark">CANCELLED</div>@endif
@if ($forPdf)@include('finance-money.sheet-foot')@endif

<table class="head">
    <tr>
        <td class="logo">@if ($logo)<img src="{{ $logo }}" alt="">@else<b style="font-size:16px">{{ $s->company }}</b>@endif</td>
        <td class="title"><b>{{ $credit ? 'Credit Note' : 'Debit Note' }}</b><span>Under section 34 of the CGST Act · original for recipient</span></td>
    </tr>
</table>
<div class="rule"></div>

<table class="box">
    <tr>
        <td style="width:50%; border-right:1px solid #d5d9e0">
            <div class="lbl">From</div>
            <div class="strong">{{ $s->company }}</div>
            <div class="pre">{{ $s->address }}</div>
            <table class="kv" style="margin-top:4px">
                <tr><td class="k">GSTIN</td><td><b>{{ $s->gstin ?: 'Not set' }}</b></td></tr>
                @if ($pan)<tr><td class="k">PAN</td><td>{{ $pan }}</td></tr>@endif
                <tr><td class="k">State</td><td>{{ $state($s->state_code) }}</td></tr>
            </table>
        </td>
        <td style="width:50%">
            <table class="kv">
                <tr><td class="k">{{ $credit ? 'Credit' : 'Debit' }} note no.</td><td><b>{{ $note->number }}</b></td></tr>
                <tr><td class="k">Date</td><td>{{ \Carbon\Carbon::parse($note->issue_date)->format('d M Y') }}</td></tr>
                <tr><td class="k">Original invoice</td><td><b>{{ $invoice->invoice_number }}</b></td></tr>
                <tr><td class="k">Invoice date</td><td>{{ \Carbon\Carbon::parse($invoice->issue_date)->format('d M Y') }}</td></tr>
                <tr><td class="k">Place of supply</td><td>{{ $state($note->place_of_supply) }}</td></tr>
                <tr><td class="k">Reason</td><td>{{ $reasons[$note->reason] ?? $note->reason }}</td></tr>
                <tr><td class="k">Reverse charge</td><td>{{ !empty($d['reverse_charge']) ? 'Yes' : 'No' }}</td></tr>
            </table>
        </td>
    </tr>
    <tr>
        <td colspan="2" style="border-top:1px solid #d5d9e0">
            <div class="lbl">{{ $credit ? 'Issued to' : 'Bill to' }}</div>
            <div class="strong">{{ $billTo['name'] ?? '—' }}</div>
            @if (!empty($billTo['address']))<div class="pre">{{ $billTo['address'] }}</div>@endif
            <div>GSTIN: <b>{{ ($billTo['gstin'] ?? '') ?: 'Unregistered' }}</b> &nbsp;·&nbsp; State: {{ $state($billTo['state'] ?? $note->place_of_supply) }}</div>
        </td>
    </tr>
</table>

@if (!empty($d['reason_text']))<div class="intro pre">{{ $d['reason_text'] }}</div>@endif

<table class="items">
    <thead>
        <tr>
            <th style="width:18px">#</th><th>Description</th><th style="width:54px">HSN/SAC</th><th class="n" style="width:50px">Qty</th>
            <th class="n" style="width:64px">Rate</th><th class="n" style="width:74px">Taxable</th>
            @if ($supply)<th class="n" style="width:34px">GST</th><th class="n" style="width:62px">Tax</th>@endif
            <th class="n" style="width:76px">Amount</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($lines as $i => $l)
            <tr>
                <td class="c">{{ $i + 1 }}</td>
                <td><b>{{ $l->item_name }}</b>@if ($l->description)<div class="desc">{{ $l->description }}</div>@endif</td>
                <td>{{ $l->hsn }}</td>
                <td class="n">{{ $qty($l->quantity) }}{{ $l->unit ? ' ' . $l->unit : '' }}</td>
                <td class="n">{{ $money($l->rate) }}</td>
                <td class="n">{{ $money($l->taxable) }}</td>
                @if ($supply)<td class="n">{{ $rate($l->gst_rate) }}%</td><td class="n">{{ $money($l->tax) }}</td>@endif
                <td class="n">{{ $money((float) $l->taxable + (float) $l->tax) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<table style="margin-top:6px">
    <tr>
        <td style="width:55%; padding-right:12px"><div class="words"><span class="lbl">Amount in words</span><br><b>{{ $words }}</b></div></td>
        <td>
            <table class="totals">
                <tr><td>Taxable value</td><td class="n">{{ $money($note->sub_total) }}</td></tr>
                @if ($supply)
                    @if ($intra)<tr><td>CGST</td><td class="n">{{ $money($note->cgst) }}</td></tr><tr><td>SGST</td><td class="n">{{ $money($note->sgst) }}</td></tr>
                    @else<tr><td>IGST</td><td class="n">{{ $money($note->igst) }}</td></tr>@endif
                @endif
                @if (abs((float) ($d['round_off'] ?? 0)) > 0.001)<tr><td>Round off</td><td class="n">{{ $money($d['round_off']) }}</td></tr>@endif
                <tr class="grand"><td>{{ $credit ? 'Credit' : 'Debit' }} total</td><td class="n">{{ $symbol }} {{ $money($note->total) }}</td></tr>
            </table>
        </td>
    </tr>
</table>

@if ($supply && count($summary))
    <table class="sum">
        <thead><tr><th>HSN / SAC</th><th>Taxable value</th>
            @if ($intra)<th>CGST rate</th><th>CGST</th><th>SGST rate</th><th>SGST</th>@else<th>IGST rate</th><th>IGST</th>@endif<th>Total tax</th></tr></thead>
        <tbody>
            @foreach ($summary as $r)
                @php $cg = $intra ? round($r['tax'] / 2, 2) : 0; @endphp
                <tr><td>{{ $r['hsn'] ?: '—' }}</td><td>{{ $money($r['taxable']) }}</td>
                    @if ($intra)<td>{{ $rate($r['gst'] / 2) }}%</td><td>{{ $money($cg) }}</td><td>{{ $rate($r['gst'] / 2) }}%</td><td>{{ $money($r['tax'] - $cg) }}</td>
                    @else<td>{{ $rate($r['gst']) }}%</td><td>{{ $money($r['tax']) }}</td>@endif
                    <td>{{ $money($r['tax']) }}</td></tr>
            @endforeach
        </tbody>
    </table>
@endif

<p class="muted" style="margin:8px 0 0">{{ $credit ? 'This credit note reduces the value and tax of the invoice above; the recipient reduces the input tax credit taken on it accordingly.' : 'This debit note adds to the value and tax of the invoice above.' }}</p>

<table class="foot2" style="margin-top:14px">
    <tr>
        <td style="width:58%; padding-right:16px">@if (!empty($d['notes']))<div class="lbl">Notes</div><div class="pre">{{ $d['notes'] }}</div>@endif</td>
        <td class="sign">
            <div>For <b>{{ $s->company }}</b></div>
            @if ($stamp)<img src="{{ $stamp }}" alt="">@else<div class="space"></div>@endif
            <div>{{ ($d['signatory'] ?? '') ?: 'Authorised Signatory' }}</div>
            @if (!empty($d['signatory']))<div class="muted">Authorised Signatory</div>@endif
        </td>
    </tr>
</table>

@unless ($forPdf)@include('finance-money.sheet-foot')@endunless
</body>
</html>

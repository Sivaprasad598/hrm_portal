{{-- A payment receipt or a refund voucher as it prints (Receivables::voucherHtml): who, how much, how, against which
     invoice, in words, signed. --}}
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>{{ $kind === 'receipt' ? $row->receipt_number : $row->number }}</title>
@include('finance-money.sheet-style')
<style>
    .amount { margin: 14px 0 4px; padding: 12px 14px; border: 1px solid #d5d9e0; }
    .amount b { font-size: 20px; }
</style>
</head>
<body class="{{ $forPdf ? 'in-pdf' : 'on-screen' }}">
@php
    $receipt = $kind === 'receipt';
    $cancelled = $receipt ? $row->status !== 'complete' : $row->status !== 'issued';
    $date = \Carbon\Carbon::parse($receipt ? $row->paid_on : $row->refund_date);
    $pan = $s->gstin ? substr($s->gstin, 2, 10) : null;
@endphp

@if ($cancelled)<div class="mark">CANCELLED</div>@endif
@if ($forPdf)@include('finance-money.sheet-foot')@endif

<table class="head">
    <tr>
        <td class="logo">@if ($logo)<img src="{{ $logo }}" alt="">@else<b style="font-size:16px">{{ $s->company }}</b>@endif</td>
        <td class="title"><b>{{ $receipt ? 'Payment Receipt' : 'Refund Voucher' }}</b><span>{{ $receipt ? 'Money received with thanks' : 'Money paid back to the client' }}</span></td>
    </tr>
</table>
<div class="rule"></div>

<table class="box">
    <tr>
        <td style="width:50%; border-right:1px solid #d5d9e0">
            <div class="lbl">{{ $receipt ? 'Received by' : 'Paid by' }}</div>
            <div class="strong">{{ $s->company }}</div>
            <div class="pre">{{ $s->address }}</div>
            <table class="kv" style="margin-top:4px">
                <tr><td class="k">GSTIN</td><td><b>{{ $s->gstin ?: 'Not set' }}</b></td></tr>
                @if ($pan)<tr><td class="k">PAN</td><td>{{ $pan }}</td></tr>@endif
            </table>
        </td>
        <td style="width:50%">
            <table class="kv">
                <tr><td class="k">{{ $receipt ? 'Receipt no.' : 'Voucher no.' }}</td><td><b>{{ $receipt ? $row->receipt_number : $row->number }}</b></td></tr>
                <tr><td class="k">Date</td><td>{{ $date->format('d M Y') }}</td></tr>
                <tr><td class="k">Against invoice</td><td><b>{{ $invoice->invoice_number }}</b> of {{ \Carbon\Carbon::parse($invoice->issue_date)->format('d M Y') }}</td></tr>
                <tr><td class="k">Invoice total</td><td>{{ $symbol }} {{ $money($invoice->total) }}</td></tr>
                <tr><td class="k">Mode</td><td>{{ $modes[$row->mode] ?? ($row->mode ?: '—') }}</td></tr>
                @if ($row->reference)<tr><td class="k">Reference</td><td>{{ $row->reference }}</td></tr>@endif
            </table>
        </td>
    </tr>
    <tr>
        <td colspan="2" style="border-top:1px solid #d5d9e0">
            <div class="lbl">{{ $receipt ? 'Received from' : 'Paid to' }}</div>
            <div class="strong">{{ $billTo['name'] ?? '—' }}</div>
            @if (!empty($billTo['address']))<div class="pre">{{ $billTo['address'] }}</div>@endif
            @if (!empty($billTo['gstin']))<div>GSTIN: <b>{{ $billTo['gstin'] }}</b></div>@endif
        </td>
    </tr>
</table>

<div class="amount">
    <span class="lbl">{{ $receipt ? 'Amount received' : 'Amount refunded' }}</span><br>
    <b>{{ $symbol }} {{ $money($row->amount) }}</b>
    <div style="margin-top:4px">{{ $words }}</div>
</div>

@if ($receipt && ((float) $row->tds_amount > 0 || (float) $row->bank_charges > 0))
    <table class="totals" style="width:60%; margin-top:6px">
        <tr><td>Received</td><td class="n">{{ $symbol }} {{ $money($row->amount) }}</td></tr>
        @if ((float) $row->tds_amount > 0)<tr><td>TDS deducted by you</td><td class="n">{{ $symbol }} {{ $money($row->tds_amount) }}</td></tr>@endif
        @if ((float) $row->bank_charges > 0)<tr><td>Bank charges</td><td class="n">{{ $symbol }} {{ $money($row->bank_charges) }}</td></tr>@endif
        <tr class="grand"><td>Settled against the invoice</td><td class="n">{{ $symbol }} {{ $money((float) $row->amount + (float) $row->tds_amount + (float) $row->bank_charges) }}</td></tr>
    </table>
    @if ((float) $row->tds_amount > 0)<p class="muted" style="margin:6px 0 0">Please issue the TDS certificate (Form 16A) for the amount deducted.</p>@endif
@endif

@php $note = $receipt ? $row->remarks : $row->reason; @endphp
@if ($note)<div style="margin-top:10px"><div class="lbl">{{ $receipt ? 'Notes' : 'Reason' }}</div><div class="pre">{{ $note }}</div></div>@endif

<table class="foot2" style="margin-top:24px">
    <tr>
        <td style="width:58%"></td>
        <td class="sign"><div>For <b>{{ $s->company }}</b></div><div class="space"></div><div>{{ $s->signatory ?: 'Authorised Signatory' }}</div>
            @if ($s->signatory)<div class="muted">Authorised Signatory</div>@endif</td>
    </tr>
</table>

@unless ($forPdf)@include('finance-money.sheet-foot')@endunless
</body>
</html>

{{-- The client's page of a quote (QuotePageController): English, nobody is signed in; reads well on a phone. --}}
@php
    use AppModules\Crm\Support\Options;
    $accent = preg_match('/^#[0-9a-f]{3,8}$/i', (string) $company->header_color) && strtolower($company->header_color) !== '#1d82f5' ? $company->header_color : '#b5573a';
    $n = fn ($v) => \AppModules\Crm\Support\Money::num((float) $v, 2, $q->currency);
    $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.') . '%';
    $day = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('d M Y') : null;
    $taxes = $q->supply_type === 'intra' ? ['CGST ' . $pct($q->tax_pct / 2) => $q->cgst, 'SGST ' . $pct($q->tax_pct / 2) => $q->sgst]
        : ($q->supply_type === 'inter' ? ['IGST ' . $pct($q->tax_pct) => $q->igst] : ['GST (export under LUT)' => 0]);
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<title>Quotation {{ $q->number }} · {{ $company->company_name }}</title>
<style>
    * { box-sizing: border-box; }
    body { margin: 0; background: #f4f5f7; color: #1d2939; font: 15px/1.55 'Segoe UI', system-ui, Arial, sans-serif; }
    main { max-width: 820px; margin: 0 auto; padding: 20px 14px 60px; }
    header { display: flex; align-items: center; justify-content: space-between; gap: 14px; margin-bottom: 14px; }
    header img { height: 40px; max-width: 60vw; object-fit: contain; }
    .card { background: #fff; border-radius: 12px; padding: 22px; margin-bottom: 14px; box-shadow: 0 1px 3px rgba(16, 24, 40, .08); }
    h1 { margin: 0; font-size: 22px; line-height: 1.3; } h2 { margin: 0 0 12px; font-size: 16px; }
    .muted { color: #667085; font-size: 13.5px; } .pre { white-space: pre-line; overflow-wrap: anywhere; }
    .total { font-size: 28px; font-weight: 700; margin-top: 12px; }
    .btn { display: inline-block; border: 0; border-radius: 8px; padding: 12px 20px; font: inherit; font-weight: 600; cursor: pointer; text-decoration: none; }
    .btn.main { background: {{ $accent }}; color: #fff; } .btn.line { background: #fff; color: #344054; border: 1px solid #d0d5dd; }
    .item { display: grid; grid-template-columns: 1fr auto; gap: 4px 16px; padding: 12px 0; border-top: 1px solid #eaecf0; }
    .item b { overflow-wrap: anywhere; } .item .amt { font-weight: 600; white-space: nowrap; text-align: right; } .item .sub { grid-column: 1 / -1; }
    .sum { display: grid; grid-template-columns: 1fr auto; gap: 6px 24px; max-width: 360px; margin: 14px 0 0 auto; padding-top: 14px; border-top: 1px solid #eaecf0; }
    .sum span:nth-child(even) { text-align: right; white-space: nowrap; } .sum .grand { font-weight: 700; font-size: 17px; }
    dl { display: grid; grid-template-columns: minmax(110px, 170px) 1fr; gap: 8px 16px; margin: 0; } dt { color: #667085; } dd { margin: 0; overflow-wrap: anywhere; }
    label { display: block; font-size: 13.5px; font-weight: 600; margin: 12px 0 4px; } .tick { display: flex; gap: 8px; font-weight: 400; align-items: flex-start; } .tick input { margin-top: 4px; }
    input[type=text], textarea { width: 100%; border: 1px solid #d0d5dd; border-radius: 8px; padding: 11px 12px; font: inherit; }
    .acts { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 16px; }
    .note { border-radius: 10px; padding: 14px 16px; margin-bottom: 14px; } .note.ok { background: #ecfdf3; color: #05603a; } .note.info { background: #eff8ff; color: #175cd3; } .note.bad { background: #fef3f2; color: #b42318; }
    :focus-visible { outline: 2px solid {{ $accent }}; outline-offset: 2px; }
</style>
</head>
<body>
<main>
    <header>
        @if ($logo)<img src="{{ $logo }}" alt="{{ $company->company_name }}">@else<b>{{ $company->company_name }}</b>@endif
        <a class="btn line" href="{{ route('quote-link.pdf', $token) }}">Download PDF</a>
    </header>

    @if ($error)<div class="note bad" role="alert">{{ $error }}</div>@endif
    @if ($q->status === 'accepted')
        <div class="note ok"><b>Accepted{{ $link->response_name ? ' by ' . $link->response_name : '' }}{{ $q->decision_date ? ' on ' . $day($q->decision_date) : '' }}.</b> Thank you. We will contact you about the next steps.</div>
    @elseif ($q->status === 'declined')
        <div class="note info"><b>Declined{{ $q->decision_date ? ' on ' . $day($q->decision_date) : '' }}.</b> Thank you for letting us know.</div>
    @elseif (!$open)
        <div class="note info"><b>This quotation is no longer valid.</b> Please contact us for a new one.</div>
    @endif

    <div class="card">
        <div class="muted">Quotation {{ $q->number }}</div>
        <h1>{{ $q->opp_name }}</h1>
        <div class="muted">For {{ $account->company_name ?? $q->client_name }}@if ($contact) · {{ $contact->contact_name }}@endif</div>
        <div class="total">{{ $q->currency }} {{ $n($q->total) }}</div>
        <div class="muted">Including tax{{ $q->validity_date ? ' · valid until ' . $day($q->validity_date) : '' }}</div>
        @if ($q->intro)<p class="pre" style="margin-bottom: 0">{{ $q->intro }}</p>@endif
    </div>

    <div class="card">
        <h2>What is included</h2>
        @foreach ($lines as $l)
            <div class="item"><b>{{ $l->service }}</b><span class="amt">{{ $n($l->amount) }}</span>
                <div class="sub muted">{{ rtrim(rtrim(number_format((float) $l->qty, 3), '0'), '.') }} {{ Options::label('unit', $l->unit) }} × {{ $n($l->rate) }}{{ $l->sac ? ' · SAC ' . $l->sac : '' }}</div>
                @if ($l->description)<div class="sub pre">{{ $l->description }}</div>@endif</div>
        @endforeach
        <div class="sum">
            <span>Sub-total</span><span>{{ $n($q->sub_total) }}</span>
            @if ((float) $q->discount_amount > 0)<span>Discount ({{ $pct($q->discount_pct) }})</span><span>-{{ $n($q->discount_amount) }}</span>@endif
            @foreach ($taxes as $name => $amount)<span>{{ $name }}</span><span>{{ $n($amount) }}</span>@endforeach
            <span class="grand">Total ({{ $q->currency }})</span><span class="grand">{{ $n($q->total) }}</span>
        </div>
    </div>

    <div class="card">
        <h2>Terms</h2>
        <dl>
            <dt>Payment</dt><dd>{{ Options::label('payment_terms', $q->payment_terms) }}</dd>
            @if ($q->delivery_terms)<dt>Delivery</dt><dd>{{ $q->delivery_terms }}</dd>@endif
            @if ($preparer)<dt>Prepared by</dt><dd>{{ $preparer }}</dd>@endif
        </dl>
        @if ($q->notes)<p class="pre" style="margin-bottom: 0">{{ $q->notes }}</p>@endif
    </div>

    @if ($open)
        <div class="card" id="answer">
            <h2>Your answer</h2>
            <form method="POST" action="{{ route('quote-link.answer', $token) }}">
                <label for="name">Your name *</label>
                <input type="text" id="name" name="name" maxlength="150" autocomplete="name" required value="{{ $old['name'] ?? '' }}">
                <label for="note">Message (optional)</label>
                <textarea id="note" name="note" rows="3" maxlength="2000">{{ $old['note'] ?? '' }}</textarea>
                <label class="tick" for="confirm"><input type="checkbox" id="confirm" name="confirm" value="1"> <span>I accept this quotation for {{ $account->company_name ?? $q->client_name }} and may do so. (Only needed to accept.)</span></label>
                <div class="acts">
                    <button class="btn main" name="answer" value="accepted">Accept quotation</button>
                    <button class="btn line" name="answer" value="declined">Decline</button>
                </div>
            </form>
        </div>
    @endif
    <p class="muted" style="text-align: center">{{ $letter['footer_company'] }}<br>{{ $letter['footer_phone'] }} · {{ $letter['footer_email'] }}</p>
</main>
</body>
</html>

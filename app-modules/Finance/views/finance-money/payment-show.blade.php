{{-- One receipt (side panel, PaymentController::show): what came in, against which invoice; the PDF; cancel. --}}
@include('finance-expenses.styles')
@php
    use AppModules\Finance\Services\Receivables;
    $p = $payment;
@endphp
<div class="bg-white rounded">
    <div class="p-20 border-bottom-grey d-flex align-items-start justify-content-between flex-wrap" style="gap:10px">
        <div><h4 class="mb-1 f-21 font-weight-normal">{{ __('Receipt :v1', ['v1' => $p->receipt_number]) }}</h4>
            <span class="iv-pill {{ $p->status === 'complete' ? 'iv-pill--green' : 'iv-pill--red' }}">{{ $p->status === 'complete' ? __('Received') : __('Cancelled') }}</span></div>
        <div class="text-right"><div style="font-size:24px;font-weight:600;color:#101828">{{ Receivables::money($p->amount, $invoice) }}</div>
            @if ((float) $p->tds_amount > 0)<div class="fx-muted">{{ __('+ TDS :v1 = :v2 settled', ['v1' => Receivables::money($p->tds_amount, $invoice), 'v2' => Receivables::money($p->amount + $p->tds_amount, $invoice)]) }}</div>@endif</div>
    </div>
    <div class="p-20">
        <dl class="fx-dl">
            <dt>{{ __('Received on') }}</dt><dd>{{ \Carbon\Carbon::parse($p->paid_on)->translatedFormat('d M Y') }}</dd>
            <dt>{{ __('From') }}</dt><dd>{{ $billTo['name'] ?? '—' }}</dd>
            <dt>{{ __('Invoice') }}</dt><dd>@if ($invoice)<a href="{{ route('invoices.show', $invoice->id) }}">{{ $invoice->invoice_number }}</a> · {{ Receivables::money($invoice->total, $invoice) }} · {{ __('now') }} {{ $invoice->status === 'paid' ? 'paid' : Receivables::money($invoice->due_amount, $invoice) . ' owed' }}@else — @endif</dd>
            <dt>{{ __('How') }}</dt><dd>{{ __t(Receivables::MODES[$p->mode] ?? ($p->mode ?: '—')) }}{{ $p->reference ? ' · ' . $p->reference : '' }}</dd>
            @if ($p->inr_received)<dt>{{ __('Reached the bank') }}</dt><dd>{{ Receivables::money($p->inr_received) }} · {{ __('rate :v1', ['v1' => round((float) $p->exchange_rate, 4)]) }}</dd>@endif
            @if ((float) $p->bank_charges > 0)<dt>{{ __('Bank charges') }}</dt><dd>{{ Receivables::money($p->bank_charges, $invoice) }}</dd>@endif
            @if ($p->allocation)<dt>{{ __('Split over projects') }}</dt><dd>@foreach (json_decode($p->allocation, true) ?: [] as $pid => $part)<div>{{ \Illuminate\Support\Facades\DB::table('projects')->where('id', $pid)->value('project_name') }}: {{ Receivables::money($part, $invoice) }}</div>@endforeach</dd>@endif
            <dt>{{ __('Recorded by') }}</dt><dd>{{ \Illuminate\Support\Facades\DB::table('users')->where('id', $p->added_by)->value('name') ?: '—' }}</dd>
            @if ($p->remarks)<dt>{{ __('Notes') }}</dt><dd style="white-space:pre-line">{{ $p->remarks }}</dd>@endif
            @if ($p->status !== 'complete')<dt>{{ __('Cancelled') }}</dt><dd>{{ $p->canceled_at ? \Carbon\Carbon::parse($p->canceled_at)->translatedFormat('d M Y') : '' }}{{ $p->cancel_reason ? ' · ' . $p->cancel_reason : '' }}</dd>@endif
        </dl>
        @if ($canUndo)
            <div class="fx-box">
                <h6>{{ __('Cancel this receipt') }}</h6>
                <p class="fx-muted mb-2">If it was recorded by mistake or the cheque bounced. The invoice owes the amount again; the number stays used.</p>
                <textarea id="fm-why" class="form-control f-14 mb-2" rows="2" maxlength="500" placeholder="{{ __('Why (needed)') }}"></textarea>
                <button type="button" class="btn btn-secondary" id="fm-cancel-rcpt"><i class="fa fa-ban mr-1"></i>{{ __('Cancel receipt') }}</button>
            </div>
        @endif
    </div>
    <div class="p-20 border-top-grey fx-actions">
        <a href="{{ route('finance.payments.receipt', $p->id) }}" class="btn btn-primary"><i class="fa fa-file-pdf mr-1"></i>{{ __('Receipt PDF') }}</a>
        <a href="{{ route('finance.payments.receipt', [$p->id, 'inline' => 1]) }}" target="_blank" class="btn btn-secondary"><i class="fa fa-print mr-1"></i>{{ __('Open to print') }}</a>
        <button type="button" class="btn btn-secondary ml-auto" id="fm-close">{{ __('Close') }}</button>
    </div>
</div>
@include('recruitment.partials.submit-js')
<script>
    $(function () {
        $('#fm-cancel-rcpt').on('click', function () {
            if (!$.trim($('#fm-why').val())) { $('#fm-why').addClass('is-invalid').focus(); return; }
            fxPost(@json(route('finance.payments.cancel', $p->id)), { reason: $('#fm-why').val() }, '#fm-cancel-rcpt');
        });
        $('#fm-close').on('click', function () { recruitClose(@json(route('finance.payments.index'))); });
    });
</script>

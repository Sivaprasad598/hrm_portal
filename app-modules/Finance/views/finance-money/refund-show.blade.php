{{-- One refund voucher (side panel, RefundController::show): details, PDF, cancel. --}}
@include('finance-expenses.styles')
@php
    use AppModules\Finance\Services\Receivables;
    $r = $refund;
@endphp
<div class="bg-white rounded">
    <div class="p-20 border-bottom-grey d-flex align-items-start justify-content-between flex-wrap" style="gap:10px">
        <div><h4 class="mb-1 f-21 font-weight-normal">{{ __('Refund :v1', ['v1' => $r->number]) }}</h4>
            <span class="iv-pill {{ $r->status === 'issued' ? 'iv-pill--green' : 'iv-pill--red' }}">{{ $r->status === 'issued' ? __('Paid back') : __('Cancelled') }}</span></div>
        <div style="font-size:24px;font-weight:600;color:#101828">{{ Receivables::money($r->amount, $r) }}</div>
    </div>
    <div class="p-20">
        <dl class="fx-dl">
            <dt>{{ __('Paid on') }}</dt><dd>{{ \Carbon\Carbon::parse($r->refund_date)->translatedFormat('d M Y') }}</dd>
            <dt>{{ __('To') }}</dt><dd>{{ $billTo['name'] ?? '—' }}</dd>
            <dt>{{ __('Invoice') }}</dt><dd>@if ($invoice)<a href="{{ route('invoices.show', $invoice->id) }}">{{ $invoice->invoice_number }}</a>@else — @endif</dd>
            <dt>{{ __('How') }}</dt><dd>{{ __t(Receivables::MODES[$r->mode] ?? $r->mode) }}{{ $r->reference ? ' · ' . $r->reference : '' }}</dd>
            @if ($r->reason)<dt>{{ __('Reason') }}</dt><dd style="white-space:pre-line">{{ $r->reason }}</dd>@endif
            @if ($r->status !== 'issued')<dt>{{ __('Cancelled') }}</dt><dd>{{ $r->cancel_reason }}</dd>@endif
        </dl>
        @if ($canUndo)
            <div class="fx-box">
                <h6>{{ __('Cancel this refund') }}</h6>
                <textarea id="fm-why" class="form-control f-14 mb-2" rows="2" maxlength="500" placeholder="{{ __('Why (needed)') }}"></textarea>
                <button type="button" class="btn btn-secondary" id="fm-cancel-ref"><i class="fa fa-ban mr-1"></i>{{ __('Cancel refund') }}</button>
            </div>
        @endif
    </div>
    <div class="p-20 border-top-grey fx-actions">
        <a href="{{ route('finance.refunds.download', $r->id) }}" class="btn btn-primary"><i class="fa fa-file-pdf mr-1"></i>{{ __('Voucher PDF') }}</a>
        <button type="button" class="btn btn-secondary ml-auto" id="fm-close">{{ __('Close') }}</button>
    </div>
</div>
@include('recruitment.partials.submit-js')
<script>
    $(function () {
        $('#fm-cancel-ref').on('click', function () {
            if (!$.trim($('#fm-why').val())) { $('#fm-why').addClass('is-invalid').focus(); return; }
            fxPost(@json(route('finance.refunds.cancel', $r->id)), { reason: $('#fm-why').val() }, '#fm-cancel-ref');
        });
        $('#fm-close').on('click', function () { recruitClose(@json(route('finance.refunds.index'))); });
    });
</script>

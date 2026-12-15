{{-- Record a payment (side panel, PaymentController::create): choose the invoice (or come from it), then what came in,
     the TDS the client kept, how and when. Received + TDS settle the invoice; no more than what is owed. --}}
@include('finance-expenses.styles')
@php
    use AppModules\Finance\Services\Receivables;
    $money = fn ($v) => Receivables::money($v);
@endphp
<div class="row">
    <div class="col-sm-12">
        <x-form id="fm-pay-form" method="POST">
            <div class="add-client bg-white rounded rc-form">
                <h4 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">{{ __('Record payment') }}</h4>
                <div class="p-20">
                    @if (!$invoice)
                        <div class="form-group"><label data-label class="f-14 text-dark-grey">{{ __('Invoice') }}<sup>*</sup></label>
                            <select id="fm-pick" class="form-control select-picker" data-live-search="true" data-size="10">
                                <option value="">{{ __('Choose the invoice paid') }}</option>
                                @foreach ($invoices as $i)<option value="{{ $i->id }}">{{ $i->invoice_number }} · {{ $i->client }} · {{ $money($i->due_amount) }} {{ __('owed') }}</option>@endforeach
                            </select>
                            <span class="rc-help">{{ $invoices->count() ? __('Issued invoices with something still owed.') : __('No issued invoice has anything owed.') }}</span></div>
                    @else
                        @php $bt = Receivables::billTo($invoice); @endphp
                        <input type="hidden" name="invoice_id" value="{{ $invoice->id }}">
                        <div class="fx-box mt-0 mb-3">
                            <div class="d-flex justify-content-between flex-wrap" style="gap:8px">
                                <div><b>{{ $invoice->invoice_number }}</b> · {{ $bt['name'] ?? '—' }}<div class="fx-muted">{{ __('dated :v1, due :v2', ['v1' => \Carbon\Carbon::parse($invoice->issue_date)->translatedFormat('d M Y'), 'v2' => \Carbon\Carbon::parse($invoice->due_date)->translatedFormat('d M Y')]) }}</div></div>
                                <div class="text-right"><span class="fx-muted">{{ __('Owed now') }}</span><div style="font-size:20px;font-weight:600">{{ $money(max(0, $balance['due'])) }}</div></div>
                            </div>
                            <div class="fx-muted mt-1">{{ __('Invoice') }} {{ $money($balance['total']) }}@if ($balance['debits'] > 0) + {{ __('debit notes') }} {{ $money($balance['debits']) }}@endif @if ($balance['credits'] > 0) {{ __('− credit notes') }} {{ $money($balance['credits']) }}@endif @if ($balance['settled'] > 0) {{ __('− settled') }} {{ $money($balance['settled']) }}@endif</div>
                        </div>
                        @if ($balance['due'] <= 0)
                            <div class="rc-form-intro mb-0">{{ __('Nothing is owed on this invoice.') }}</div>
                        @else
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group mb-1"><label data-label class="f-14 text-dark-grey">{{ __('Amount received (₹)') }}<sup>*</sup></label>
                                        <input type="number" step="0.01" min="0" name="amount" id="fm_amount" class="form-control" placeholder="0.00"></div>
                                    <div class="fx-rates mb-3"><button type="button" id="fm-rest">{{ __('The rest of the bill') }}</button></div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group mb-1"><label data-label class="f-14 text-dark-grey">{{ __('TDS kept by the client (₹)') }}</label>
                                        <input type="number" step="0.01" min="0" name="tds_amount" id="fm_tds" class="form-control" placeholder="{{ __('0 if none') }}"></div>
                                    <div class="fx-rates mb-3"><span class="fx-muted mr-1">{{ __('On the taxable :v1 at', ['v1' => $money($invoice->sub_total)]) }}</span>
                                        @foreach ([1, 2, 10] as $r)<button type="button" data-fm-tds="{{ $r }}">{{ $r }}%</button>@endforeach</div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group"><label data-label class="f-14 text-dark-grey">{{ __('Received on') }}<sup>*</sup></label>
                                        <input type="date" name="paid_on" class="form-control" value="{{ now()->toDateString() }}" min="{{ $invoice->issue_date }}" max="{{ now()->toDateString() }}"></div>
                                </div>
                                <div class="col-md-6">
                                    <x-forms.select fieldId="fm_mode" :fieldLabel="__('How')" fieldName="mode" :fieldRequired="true">
                                        @foreach (Receivables::MODES as $k => $l)<option value="{{ $k }}">{{ __t($l) }}</option>@endforeach
                                    </x-forms.select>
                                </div>
                                <div class="col-md-12">
                                    <x-forms.text fieldId="fm_ref" :fieldLabel="__('Reference')" fieldName="reference" :fieldPlaceholder="__('UTR / cheque no. / UPI ref')" />
                                </div>
                                <div class="col-md-12">
                                    <x-forms.textarea fieldId="fm_rem" :fieldLabel="__('Notes')" fieldName="remarks" :fieldPlaceholder="__('Anything to remember (printed on the receipt)')" />
                                </div>
                            </div>
                            <div class="fx-muted" id="fm-left"></div>
                        @endif
                    @endif
                </div>
                <x-form-actions>
                    @if ($invoice && $balance['due'] > 0)<x-forms.button-primary id="fm-pay-save" class="mr-3" icon="check">{{ __('Record payment') }}</x-forms.button-primary>@endif
                    <x-forms.button-cancel id="fm-pay-cancel" class="border-0">@lang('app.cancel')</x-forms.button-cancel>
                </x-form-actions>
            </div>
        </x-form>
    </div>
</div>

@include('recruitment.partials.submit-js')
<script>
    $(function () {
        var due = {{ $invoice ? max(0, $balance['due']) : 0 }}, taxable = {{ $invoice ? (float) $invoice->sub_total : 0 }};
        function left() {
            var a = parseFloat($('#fm_amount').val()) || 0, t = parseFloat($('#fm_tds').val()) || 0, l = Math.round((due - a - t) * 100) / 100;
            $('#fm-left').text(a || t ? (l > 0 ? 'Left owed after this: ₹' + l.toLocaleString('en-IN', {minimumFractionDigits: 2}) : (l < 0 ? 'That is more than is owed.' : 'This settles the invoice.')) : '');
        }
        $('#fm_amount, #fm_tds').on('input', left);
        $('[data-fm-tds]').on('click', function () { $('#fm_tds').val((taxable * $(this).data('fm-tds') / 100).toFixed(2)); left(); });
        $('#fm-rest').on('click', function () { $('#fm_amount').val(Math.max(0, due - (parseFloat($('#fm_tds').val()) || 0)).toFixed(2)); left(); });
        $('#fm-pick').on('change', function () {
            if (!this.value) { return; }
            $.easyAjax({ url: @json(route('finance.payments.create')) + '?invoice=' + this.value, type: 'GET', blockUI: true,
                success: function (r) { if (r.status === 'success') { $(RIGHT_MODAL_CONTENT).html(r.html); } } });
        });
        $('#fm-pay-save').on('click', function () { recruitSubmit('fm-pay-form', @json(route('finance.payments.store')), 'fm-pay-save'); });
        $('#fm-pay-cancel').on('click', function () { recruitClose(@json(route('finance.payments.index'))); });
        init(RIGHT_MODAL);
    });
</script>

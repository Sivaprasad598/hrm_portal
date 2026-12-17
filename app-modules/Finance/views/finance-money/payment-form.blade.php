{{-- Record a payment (side panel, PaymentController::create): choose the invoice (or come from it), then what came in,
     the TDS the client kept, how and when. Received + TDS settle the invoice; no more than what is owed. --}}
@include('finance-expenses.styles')
@php
    use AppModules\Finance\Services\Receivables;
    $money = fn ($v) => Receivables::money($v, $invoice);
    $cur = \AppModules\Finance\Services\InvoiceKinds::symbol($invoice);
    $foreign = $cur !== '₹';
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
                                @foreach ($invoices as $i)<option value="{{ $i->id }}">{{ $i->invoice_number }} · {{ $i->client }} · {{ Receivables::money($i->due_amount, $i) }} {{ __('owed') }}</option>@endforeach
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
                                    <div class="form-group mb-1"><label data-label class="f-14 text-dark-grey">{{ __('Amount received (:v1)', ['v1' => $cur]) }}<sup>*</sup></label>
                                        <input type="number" step="0.01" min="0" name="amount" id="fm_amount" class="form-control" placeholder="0.00"></div>
                                    <div class="fx-rates mb-3"><button type="button" id="fm-rest">{{ __('The rest of the bill') }}</button></div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group mb-1"><label data-label class="f-14 text-dark-grey">{{ __('TDS kept by the client (:v1)', ['v1' => $cur]) }}</label>
                                        <input type="number" step="0.01" min="0" name="tds_amount" id="fm_tds" class="form-control" placeholder="{{ __('0 if none') }}"></div>
                                    <div class="fx-rates mb-3"><span class="fx-muted mr-1">{{ __('On the taxable :v1 at', ['v1' => $money($invoice->sub_total)]) }}</span>
                                        @foreach ([1, 2, 10] as $r)<button type="button" data-fm-tds="{{ $r }}">{{ $r }}%</button>@endforeach</div>
                                </div>
                                @if ($foreign)
                                    <div class="col-md-6"><div class="form-group"><label data-label class="f-14 text-dark-grey">{{ __('Rupees that reached the bank (₹)') }}<sup>*</sup></label>
                                        <input type="number" step="0.01" min="0" name="inr_received" id="fm_inr" class="form-control" placeholder="0.00">
                                        <span class="rc-help" id="fm-rate"></span></div></div>
                                @endif
                                <div class="col-md-6"><div class="form-group"><label data-label class="f-14 text-dark-grey">{{ __('Bank charges / short payment (:v1)', ['v1' => $cur]) }}</label>
                                    <input type="number" step="0.01" min="0" name="bank_charges" id="fm_charges" class="form-control" placeholder="{{ __('0 if none') }}"></div></div>
                                <div class="col-md-6">
                                    <div class="form-group"><label data-label class="f-14 text-dark-grey">{{ __('Received on') }}<sup>*</sup></label>
                                        <input type="date" name="paid_on" class="form-control" value="{{ now()->toDateString() }}" min="{{ $invoice->issue_date }}" max="{{ now()->toDateString() }}"></div>
                                </div>
                                <div class="col-md-6">
                                    <x-forms.select fieldId="fm_mode" :fieldLabel="__('How')" fieldName="mode" :fieldRequired="true">
                                        @foreach (Receivables::MODES as $k => $l)<option value="{{ $k }}" @selected($foreign && $k === 'swift')>{{ __t($l) }}</option>@endforeach
                                    </x-forms.select>
                                </div>
                                <div class="col-md-12">
                                    <x-forms.text fieldId="fm_ref" :fieldLabel="__('UTR / transaction ID')" fieldName="reference" :fieldRequired="true" :fieldPlaceholder="__('UTR / cheque no. / UPI ref / cash voucher no.')" />
                                    <span class="rc-help d-block mt-n3 mb-3">{{ __('Each one can be used once.') }}</span>
                                </div>
                                <div class="col-md-12">
                                    <x-forms.textarea fieldId="fm_rem" :fieldLabel="__('Notes')" fieldName="remarks" :fieldPlaceholder="__('Anything to remember (printed on the receipt)')" />
                                </div>
                            </div>
                            @if ($split)
                                <div class="fx-box mt-0 mb-3">
                                    <h6>{{ __('Over the projects on this invoice') }}</h6>
                                    @foreach ($split as $sp)
                                        <div class="d-flex justify-content-between align-items-center mb-2" style="gap:10px"><span>{{ $sp['name'] }}</span>
                                            <input type="number" step="0.01" min="0" class="form-control" style="max-width:150px" name="allocation[{{ $sp['id'] }}]" data-fm-part="{{ $sp['part'] }}" disabled></div>
                                    @endforeach
                                    <label class="f-13 mb-0"><input type="checkbox" name="split_by_hand" value="1" id="fm-hand"> {{ __('Split it by hand (otherwise it follows the lines)') }}</label>
                                </div>
                            @endif
                            <div class="fx-muted" id="fm-left"></div>
                            <label class="f-13 mt-2" id="fm-over" style="display:none"><input type="checkbox" name="over_paid" value="1"> {{ __('The client paid more than is owed: record it, the extra is owed back') }}</label>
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
        var cur = @json($cur), t = {!! json_encode(['left' => __('Left owed after this: :v1'), 'over' => __('That is :v1 more than is owed.'), 'done' => __('This settles the invoice.'), 'rate' => __('Exchange rate: 1 :v1 = ₹:v2')]) !!};
        function num(id) { return parseFloat($(id).val()) || 0; }
        function show(v) { return cur + v.toLocaleString(cur === '₹' ? 'en-IN' : 'en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}); }
        function left() {
            var paid = num('#fm_amount') + num('#fm_tds') + num('#fm_charges'), l = Math.round((due - paid) * 100) / 100;
            $('#fm-left').text(paid ? (l > 0 ? t.left.replace(':v1', show(l)) : (l < 0 ? t.over.replace(':v1', show(-l)) : t.done)) : '');
            $('#fm-over').toggle(l < 0).find('input').prop('checked', function (i, on) { return l < 0 && on; });
            $('#fm-rate').text(num('#fm_amount') && num('#fm_inr') ? t.rate.replace(':v1', cur).replace(':v2', (num('#fm_inr') / num('#fm_amount')).toFixed(4)) : '');
            if (!$('#fm-hand').is(':checked')) {
                var $p = $('[data-fm-part]'), rest = Math.round(paid * 100) / 100;
                $p.each(function (i) { var v = i === $p.length - 1 ? rest : Math.round(paid * $(this).data('fm-part') * 100) / 100; rest = Math.round((rest - v) * 100) / 100; $(this).val(paid ? v.toFixed(2) : ''); });
            }
        }
        $('#fm_inr, #fm_charges').on('input', left);
        $('#fm-hand').on('change', function () { $('[data-fm-part]').prop('disabled', !this.checked); left(); });
        $('#fm_amount, #fm_tds').on('input', left);
        $('[data-fm-tds]').on('click', function () { $('#fm_tds').val((taxable * $(this).data('fm-tds') / 100).toFixed(2)); left(); });
        $('#fm-rest').on('click', function () { $('#fm_amount').val(Math.max(0, due - num('#fm_tds') - num('#fm_charges')).toFixed(2)); left(); });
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

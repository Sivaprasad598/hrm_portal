{{-- Refund voucher (side panel, RefundController::create): pay back what a client is owed on an invoice. --}}
@include('finance-expenses.styles')
@php
    use AppModules\Finance\Services\Receivables;
    $money = fn ($v) => Receivables::money($v, $invoice ?? null);
@endphp
<div class="row">
    <div class="col-sm-12">
        <x-form id="fm-ref-form" method="POST">
            <div class="add-client bg-white rounded rc-form">
                <h4 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">{{ __('Refund voucher') }}</h4>
                <div class="p-20">
                    @if (!$invoice)
                        @if ($owed->count())
                            <div class="form-group"><label data-label class="f-14 text-dark-grey">{{ __('Invoice') }}<sup>*</sup></label>
                                <select id="fm-pick" class="form-control select-picker" data-live-search="true" data-size="10">
                                    <option value="">{{ __('Choose the invoice') }}</option>
                                    @foreach ($owed as $i)<option value="{{ $i->id }}">{{ __(':v1 · :v2 · :v3 owed back', ['v1' => $i->invoice_number, 'v2' => $i->client, 'v3' => Receivables::money($i->credit, $i)]) }}</option>@endforeach
                                </select></div>
                        @else
                            <div class="rc-form-intro mb-0">{{ __('No client is owed money back. A refund follows a credit note on an invoice that was already paid - issue the credit note first.') }}</div>
                        @endif
                    @else
                        @php $bt = Receivables::billTo($invoice); @endphp
                        <input type="hidden" name="invoice_id" value="{{ $invoice->id }}">
                        <div class="fx-box mt-0 mb-3 d-flex justify-content-between flex-wrap" style="gap:8px">
                            <div><b>{{ $invoice->invoice_number }}</b> · {{ $bt['name'] ?? '—' }}</div>
                            <div class="text-right"><span class="fx-muted">{{ __('Owed back') }}</span><div style="font-size:20px;font-weight:600">{{ $money($credit) }}</div></div>
                        </div>
                        @if ($credit <= 0)
                            <div class="rc-form-intro mb-0">{{ __('Nothing is owed back on this invoice.') }}</div>
                        @else
                            <div class="row">
                                <div class="col-md-6"><div class="form-group"><label data-label class="f-14 text-dark-grey">{{ __('Amount paid back (:v1)', ['v1' => \AppModules\Finance\Services\InvoiceKinds::symbol($invoice)]) }}<sup>*</sup></label>
                                    <input type="number" step="0.01" min="0" max="{{ $credit }}" name="amount" class="form-control" value="{{ number_format($credit, 2, '.', '') }}"></div></div>
                                <div class="col-md-6"><div class="form-group"><label data-label class="f-14 text-dark-grey">{{ __('Paid on') }}<sup>*</sup></label>
                                    <input type="date" name="refund_date" class="form-control" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}"></div></div>
                                <div class="col-md-6">
                                    <x-forms.select fieldId="fm_rmode" :fieldLabel="__('How')" fieldName="mode" :fieldRequired="true">
                                        @foreach (Receivables::MODES as $k => $l)<option value="{{ $k }}">{{ __t($l) }}</option>@endforeach
                                    </x-forms.select>
                                </div>
                                <div class="col-md-6"><x-forms.text fieldId="fm_rref" :fieldLabel="__('Reference')" fieldName="reference" :fieldPlaceholder="__('UTR / cheque no.')" /></div>
                                <div class="col-md-12"><x-forms.textarea fieldId="fm_rwhy" :fieldLabel="__('Reason (printed)')" fieldName="reason" :fieldPlaceholder="__('e.g. Excess paid after credit note CN/26-27/004')" /></div>
                            </div>
                        @endif
                    @endif
                </div>
                <x-form-actions>
                    @if ($invoice && $credit > 0)<x-forms.button-primary id="fm-ref-save" class="mr-3" icon="check">{{ __('Make refund voucher') }}</x-forms.button-primary>@endif
                    <x-forms.button-cancel id="fm-ref-cancel" class="border-0">@lang('app.cancel')</x-forms.button-cancel>
                </x-form-actions>
            </div>
        </x-form>
    </div>
</div>
@include('recruitment.partials.submit-js')
<script>
    $(function () {
        $('#fm-pick').on('change', function () {
            if (!this.value) { return; }
            $.easyAjax({ url: @json(route('finance.refunds.create')) + '?invoice=' + this.value, type: 'GET', blockUI: true,
                success: function (r) { if (r.status === 'success') { $(RIGHT_MODAL_CONTENT).html(r.html); } } });
        });
        $('#fm-ref-save').on('click', function () { recruitSubmit('fm-ref-form', @json(route('finance.refunds.store')), 'fm-ref-save'); });
        $('#fm-ref-cancel').on('click', function () { recruitClose(@json(route('finance.refunds.index'))); });
        init(RIGHT_MODAL);
    });
</script>

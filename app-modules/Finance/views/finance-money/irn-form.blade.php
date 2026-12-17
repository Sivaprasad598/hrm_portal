{{-- E-invoice details (side panel, IrnController::edit): what the IRP gave for this invoice, entered by hand. --}}
@include('finance-expenses.styles')
@php
    $ack = $invoice->irn_ack_date ? \Carbon\Carbon::parse($invoice->irn_ack_date) : null;
@endphp
<div class="row">
    <div class="col-sm-12">
        <x-form id="fm-irn-form" method="POST">
            <div class="add-client bg-white rounded rc-form">
                <h4 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">{{ __('E-invoice (IRN)') }}</h4>
                <div class="p-20">
                    <div class="fx-box mt-0 mb-3"><b>{{ $invoice->invoice_number }}</b> · {{ $bt['name'] ?? '—' }}
                        <div class="fx-muted">{{ __(':v1 · GSTIN :v2', ['v1' => \Carbon\Carbon::parse($invoice->issue_date)->translatedFormat('d M Y'), 'v2' => ($bt['gstin'] ?? '') ?: 'unregistered']) }}</div></div>
                    @php $irpOn = \Illuminate\Support\Facades\Schema::hasTable('finance_irp_settings') && \AppModules\Finance\Services\Irp::ready((int) ($invoice->billing_entity_id ?? 0) ?: null); @endphp
                    @if ($irpOn && !$invoice->irn)
                        <div class="fx-box mt-0 mb-3 d-flex align-items-center" style="gap: 10px"><span>{{ __('The e-invoice portal is linked: it gives the IRN, acknowledgement and QR at once.') }}</span>
                            <button type="button" class="btn btn-primary btn-sm ml-auto" id="fm-irp-get"><i class="fa fa-cloud-upload-alt mr-1"></i>{{ __('Get IRN from the portal') }}</button></div>
                    @elseif ($irpOn && $invoice->irn && $invoice->irn_ack_date && \Carbon\Carbon::parse($invoice->irn_ack_date)->gt(now()->subHours(24)) && \AppModules\Finance\Services\Receivables::canUndo())
                        <div class="fx-box mt-0 mb-3"><div class="mb-2">{{ __('Cancel the IRN on the portal (within 24 hours of the acknowledgement):') }}</div>
                            <div class="d-flex flex-wrap" style="gap: 8px"><select id="fm-irp-reason" class="form-control form-control-sm" style="max-width: 200px">@foreach (\AppModules\Finance\Services\Irp::REASONS as $k => $r)<option value="{{ $k }}">{{ __($r) }}</option>@endforeach</select>
                                <input type="text" id="fm-irp-remark" class="form-control form-control-sm" style="max-width: 260px" maxlength="100" placeholder="{{ __('Remark') }}">
                                <button type="button" class="btn btn-secondary btn-sm" id="fm-irp-cancel"><i class="fa fa-ban mr-1"></i>{{ __('Cancel IRN') }}</button></div></div>
                    @endif
                    <div class="rc-form-intro">Report the invoice on the e-invoice portal (IRP) or your GSP tool, then copy what it returns here. It prints on the invoice and its PDF, with the QR code.
                        @if (!($bt['gstin'] ?? ''))<br><b>{{ __('The client has no GSTIN:') }}</b> {{ __('e-invoicing is for business-to-business invoices.') }}@endif</div>
                    <div class="row">
                        <div class="col-md-12"><div class="form-group"><label data-label class="f-14 text-dark-grey">IRN<sup>*</sup></label>
                            <input type="text" name="irn" class="form-control f-13" maxlength="70" value="{{ $invoice->irn }}" placeholder="{{ __('64 characters') }}" style="font-family:monospace"></div></div>
                        <div class="col-md-6"><x-forms.text fieldId="fm_irn_ack" :fieldLabel="__('Ack. no.')" fieldName="ack_no" :fieldValue="$invoice->irn_ack_no" :fieldRequired="true" fieldPlaceholder="e.g. 112610012345678" /></div>
                        <div class="col-md-3"><div class="form-group"><label data-label class="f-14 text-dark-grey">{{ __('Ack. date') }}<sup>*</sup></label>
                            <input type="date" name="ack_date" class="form-control" value="{{ $ack?->toDateString() }}" max="{{ now()->toDateString() }}"></div></div>
                        <div class="col-md-3"><div class="form-group"><label data-label class="f-14 text-dark-grey">{{ __('Time') }}</label>
                            <input type="time" name="ack_time" class="form-control" value="{{ $ack?->format('H:i') }}"></div></div>
                        <div class="col-md-12"><div class="form-group"><label data-label class="f-14 text-dark-grey">{{ __('Signed QR code (text)') }}</label>
                            <textarea name="qr" rows="5" class="form-control f-12" style="font-family:monospace" placeholder="{{ __('The SignedQRCode the IRP returned - the QR on the invoice is drawn from it') }}">{{ $invoice->irn_qr }}</textarea></div></div>
                    </div>
                    <div class="fx-muted f-12">{{ __('An IRN can be cancelled on the IRP only within 24 hours. Cancelling the invoice here does not cancel its IRN.') }}</div>
                </div>
                <x-form-actions>
                    <x-forms.button-primary id="fm-irn-save" class="mr-3" icon="check">{{ __('Save') }}</x-forms.button-primary>
                    @if ($invoice->irn && \AppModules\Finance\Services\Receivables::canUndo())
                        <button type="button" id="fm-irn-clear" class="btn btn-secondary mr-3"><i class="fa fa-trash mr-1"></i>{{ __('Remove') }}</button>
                    @endif
                    <x-forms.button-cancel id="fm-irn-cancel" class="border-0">@lang('app.cancel')</x-forms.button-cancel>
                </x-form-actions>
            </div>
        </x-form>
    </div>
</div>
@include('recruitment.partials.submit-js')
<script>
    $(function () {
        $('#fm-irn-save').on('click', function () { recruitSubmit('fm-irn-form', @json(route('finance.irn.save', $invoice->id)), 'fm-irn-save'); });
        $('#fm-irn-clear').on('click', function () { fxDelete(@json(route('finance.irn.clear', $invoice->id)), {!! json_encode(__('Remove the e-invoice details from this invoice?')) !!}); });
        $('#fm-irp-get').on('click', function () { $.easyAjax({ url: @json(route('finance.irp.generate', $invoice->id)), type: 'POST', blockUI: true, data: { _token: '{{ csrf_token() }}' } }); });
        $('#fm-irp-cancel').on('click', function () { $.easyAjax({ url: @json(route('finance.irp.cancel', $invoice->id)), type: 'POST', blockUI: true, data: { _token: '{{ csrf_token() }}', reason: $('#fm-irp-reason').val(), remark: $('#fm-irp-remark').val() } }); });
        $('#fm-irn-cancel').on('click', function () { recruitClose(@json(route('invoices.show', $invoice->id))); });
        init(RIGHT_MODAL);
    });
</script>

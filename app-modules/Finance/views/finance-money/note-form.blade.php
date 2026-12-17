{{-- New credit / debit note (side panel, NoteController::create): the invoice it is against (same client, place of
     supply, GST split), the reason, and the lines - started from the invoice's lines. Totals shown as typed; the server
     works them out again. --}}
@include('finance-expenses.styles')
@php
    use AppModules\Finance\Services\GstInvoice;
    use AppModules\Finance\Services\Receivables;
    $money = fn ($v) => Receivables::money($v, $invoice ?? null);
    $credit = $type === 'credit';
    $first = $lines->first();
    $copy = $lines->map(fn ($l) => ['name' => $l->item_name, 'hsn' => $l->hsn_sac_code, 'unit' => $l->unit_label, 'qty' => (float) $l->quantity, 'rate' => (float) $l->unit_price, 'gst' => (float) $l->gst_rate,
        'discount' => (float) $l->discount_amount ?: ''])->values();
    $inv = json_decode((string) ($invoice->details ?? ''), true) ?: [];
    if ((float) ($inv['other']['amount'] ?? 0) > 0) {   // the whole invoice includes its other charges
        $copy->push(['name' => $inv['other']['label'], 'hsn' => $lines->first()->hsn_sac_code ?? '', 'unit' => '', 'qty' => 1, 'rate' => (float) $inv['other']['amount'], 'gst' => (float) $inv['other']['gst']]);
    }
    $cur = \AppModules\Finance\Services\InvoiceKinds::symbol($invoice);
    $taxAdded = empty($inv['reverse_charge']) || (int) ($inv['v'] ?? 1) < 2;
    $intra = $invoice && $invoice->supply_type !== 'inter';
@endphp
<div class="row">
    <div class="col-sm-12">
        <x-form id="fm-note-form" method="POST">
            <input type="hidden" name="type" value="{{ $type }}">
            <div class="add-client bg-white rounded rc-form">
                <h4 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">{{ $credit ? __('New credit note') : __('New debit note') }}</h4>
                <div class="p-20">
                    @if (!$invoice)
                        <div class="rc-form-intro">{{ __(':v1 GST follows the invoice.', ['v1' => $credit ? __('A credit note lowers what the client owes on an invoice - a discount, a correction, work withdrawn.') : 'A debit note adds to an invoice - charged too little, extra work.']) }}</div>
                        <div class="form-group"><label data-label class="f-14 text-dark-grey">{{ __('Against invoice') }}<sup>*</sup></label>
                            <select id="fm-pick" class="form-control select-picker" data-live-search="true" data-size="10">
                                <option value="">{{ __('Choose the invoice') }}</option>
                                @foreach ($invoices as $i)<option value="{{ $i->id }}">{{ $i->invoice_number }} · {{ $i->client }} · {{ Receivables::money($i->total, $i) }}</option>@endforeach
                            </select></div>
                    @else
                        @php $bt = Receivables::billTo($invoice); @endphp
                        <input type="hidden" name="invoice_id" value="{{ $invoice->id }}">
                        <div class="fx-box mt-0 mb-3">
                            <div class="d-flex justify-content-between flex-wrap" style="gap:8px">
                                <div><b>{{ $invoice->invoice_number }}</b> · {{ $bt['name'] ?? '—' }}<div class="fx-muted">{{ \Carbon\Carbon::parse($invoice->issue_date)->translatedFormat('d M Y') }} · {{ __t(GstInvoice::STATES[$invoice->place_of_supply] ?? '') }} · {{ $intra ? __('CGST + SGST') : 'IGST' }}</div></div>
                                <div class="text-right"><span class="fx-muted">{{ __('Billed after notes') }}</span><div style="font-size:18px;font-weight:600">{{ $money($balance['billed']) }}</div>
                                    <span class="fx-muted">{{ __('owed') }} {{ $money(max(0, $balance['due'])) }}</span></div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-group"><label data-label class="f-14 text-dark-grey">{{ __('Note date') }}<sup>*</sup></label>
                                    <input type="date" name="issue_date" class="form-control" value="{{ now()->toDateString() }}" min="{{ $invoice->issue_date }}" max="{{ now()->toDateString() }}"></div>
                            </div>
                            <div class="col-md-8">
                                <x-forms.select fieldId="fm_reason" :fieldLabel="__('Reason')" fieldName="reason" :fieldRequired="true">
                                    @foreach (Receivables::REASONS[$type] as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                                </x-forms.select>
                            </div>
                        </div>

                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <label data-label class="f-14 text-dark-grey mb-0">{{ __('Lines') }}<sup>*</sup></label>
                            @if ($credit && $copy->count())<div class="fx-rates mt-0"><button type="button" id="fm-copy">{{ __('Credit the whole invoice') }}</button></div>@endif
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm mb-2" id="fm-lines">
                                <thead><tr class="f-12 text-dark-grey"><th>{{ __('Item / description') }}</th><th style="width:90px">{{ __('HSN/SAC') }}</th><th style="width:80px">{{ __('Qty') }}</th><th style="width:110px">{{ __('Rate (:v1)', ['v1' => $cur]) }}</th><th style="width:80px">{{ __('GST %') }}</th><th style="width:30px"></th></tr></thead>
                                <tbody></tbody>
                            </table>
                        </div>
                        <div class="fx-rates mb-3 mt-0"><button type="button" id="fm-add-line"><i class="fa fa-plus mr-1"></i>{{ __('Line') }}</button></div>
                        <div class="fx-box mt-0 mb-3" id="fm-totals"></div>
                        <div class="row">
                            <div class="col-md-12">
                                <x-forms.textarea fieldId="fm_rtext" :fieldLabel="__('In words (printed)')" fieldName="reason_text" :fieldPlaceholder="__('e.g. 5% discount agreed on 10 Dec for early completion')" />
                            </div>
                        </div>
                    @endif
                </div>
                <x-form-actions>
                    @if ($invoice)<x-forms.button-primary id="fm-note-save" class="mr-3" icon="check">{{ __('Issue :v1 note', ['v1' => $credit ? 'credit' : 'debit']) }}</x-forms.button-primary>@endif
                    <x-forms.button-cancel id="fm-note-cancel" class="border-0">@lang('app.cancel')</x-forms.button-cancel>
                </x-form-actions>
            </div>
        </x-form>
    </div>
</div>

@include('recruitment.partials.submit-js')
<script>
    $(function () {
        var cur = @json($cur), taxAdded = @json($taxAdded);
        var n = 0, rates = @json(\AppModules\Finance\Services\GstRates::all(0, ...collect($copy)->pluck('gst')->all())), intra = @json($intra), billOfSupply = @json($title === 'Bill of Supply'), copy = @json($copy);
        function esc(v) { return $('<div>').text(v == null ? '' : v).html(); }
        function line(l) {
            l = l || {}; var i = n++;
            var opts = rates.map(function (r) { return '<option value="' + r + '"' + (parseFloat(l.gst) === r ? ' selected' : '') + '>' + r + '%</option>'; }).join('');
            $('#fm-lines tbody').append('<tr>'
                + '<td><input class="form-control f-14" name="lines[' + i + '][name]" value="' + esc(l.name) + '" placeholder="What is credited / charged"><input type="hidden" name="lines[' + i + '][unit]" value="' + esc(l.unit) + '"><input type="hidden" name="lines[' + i + '][discount_text]" value="' + esc(l.discount || '') + '"></td>'
                + '<td><input class="form-control f-14" name="lines[' + i + '][hsn]" value="' + esc(l.hsn) + '"></td>'
                + '<td><input type="number" step="0.001" min="0" class="form-control f-14" name="lines[' + i + '][qty]" value="' + (l.qty != null ? l.qty : 1) + '"></td>'
                + '<td><input type="number" step="0.01" min="0" class="form-control f-14" name="lines[' + i + '][rate]" value="' + (l.rate != null ? l.rate : '') + '"></td>'
                + '<td><select class="form-control f-14" name="lines[' + i + '][gst]">' + opts + '</select></td>'
                + '<td><a href="javascript:;" class="iv-icon" data-fm-del title="Remove"><i class="fa fa-times"></i></a></td></tr>');
        }
        function inr(v) { return cur + (Math.round(v * 100) / 100).toLocaleString(cur === '₹' ? 'en-IN' : 'en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}); }
        function totals() {
            var taxable = 0, tax = 0;
            $('#fm-lines tbody tr').each(function () {
                var q = parseFloat($(this).find('[name$="[qty]"]').val()) || 0, r = parseFloat($(this).find('[name$="[rate]"]').val()) || 0, g = parseFloat($(this).find('[name$="[gst]"]').val()) || 0;
                var t = Math.round(q * r * 100) / 100 - (parseFloat($(this).find('[name$="[discount_text]"]').val()) || 0); taxable += t; tax += billOfSupply ? 0 : Math.round(t * g) / 100;
            });
            var total = taxable + (taxAdded ? tax : 0); total = cur === '₹' ? Math.round(total) : Math.round(total * 100) / 100;
            $('#fm-totals').html('<div class="d-flex justify-content-between flex-wrap" style="gap:8px"><span>Taxable ' + inr(taxable) + ' + ' + (intra ? 'CGST ' + inr(tax / 2) + ' + SGST ' + inr(tax / 2) : 'IGST ' + inr(tax))
                + '</span><b style="font-size:16px">Note total ' + inr(total) + '</b></div>');
        }
        @if ($invoice)
            @if ($first) line({name: '', hsn: @json($first->hsn_sac_code), unit: '', qty: 1, rate: '', gst: {{ (float) $first->gst_rate }}}); @else line({gst: 18}); @endif
            totals();
        @endif
        $('#fm-add-line').on('click', function () { var last = $('#fm-lines tbody tr:last'); line({hsn: last.find('[name$="[hsn]"]').val(), gst: last.find('[name$="[gst]"]').val() || 18}); totals(); });
        $('#fm-copy').on('click', function () { $('#fm-lines tbody').empty(); copy.forEach(function (l) { line(l); }); totals(); });
        $('#fm-lines').on('input change', 'input, select', totals).on('click', '[data-fm-del]', function () { if ($('#fm-lines tbody tr').length > 1) { $(this).closest('tr').remove(); totals(); } });
        $('#fm-pick').on('change', function () {
            if (!this.value) { return; }
            $.easyAjax({ url: @json(route('finance.notes.create', ['type' => $type])) + '&invoice=' + this.value, type: 'GET', blockUI: true,
                success: function (r) { if (r.status === 'success') { $(RIGHT_MODAL_CONTENT).html(r.html); } } });
        });
        $('#fm-note-save').on('click', function () { recruitSubmit('fm-note-form', @json(route('finance.notes.store')), 'fm-note-save'); });
        $('#fm-note-cancel').on('click', function () { recruitClose(@json(route('finance.notes.index'))); });
        init(RIGHT_MODAL);
    });
</script>

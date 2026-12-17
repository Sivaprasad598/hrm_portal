{{-- On the invoice form (invoices/form.blade.php, in the Invoice card): domestic / export / SEZ, the currency and its rate, the LUT,
     payment terms (they set the due date) and the PO milestone billed. InvoiceKinds does the same on saving. --}}
@php
    use AppModules\Finance\Services\InvoiceKinds;
    $ik = $f['invoice_kind'] ?? 'domestic';
    $ic = $f['currency'] ?? 'INR';
@endphp
<div class="col-12 form-group">
    <label for="iv_kind">{{ __('Kind of supply') }}</label>
    <select class="form-control select-picker" id="iv_kind" name="invoice_kind">
        @foreach (InvoiceKinds::KINDS as $k => $l)<option value="{{ $k }}" @selected($ik === $k)>{{ __t($l) }}</option>@endforeach
    </select>
</div>
<div class="col-12 iv-foreign" style="display:none">
    <div class="row">
        <div class="col-6 form-group">
            <label for="iv_currency">{{ __('Currency') }}</label>
            <select class="form-control" id="iv_currency" name="currency">
                @foreach (InvoiceKinds::CURRENCIES as $code => $x)<option value="{{ $code }}" data-symbol="{{ $x[0] }}" @selected($ic === $code)>{{ $code }}</option>@endforeach
            </select>
        </div>
        <div class="col-6 form-group iv-rate">
            <label for="iv_xrate">{{ __('Rupees for 1') }} <span class="iv-code"></span></label>
            <input type="number" step="0.0001" min="0" class="form-control" id="iv_xrate" name="exchange_rate" value="{{ $ic === 'INR' ? '' : rtrim(rtrim(number_format((float) ($f['exchange_rate'] ?? 0), 6, '.', ''), '0'), '.') }}" placeholder="84.25">
        </div>
        <div class="col-6 form-group iv-lut">
            <label for="iv_lut">{{ __('LUT reference') }}</label>
            <input type="text" class="form-control" id="iv_lut" name="lut" value="{{ ($f['lut'] ?? '') ?: $settings->lut }}" maxlength="60" placeholder="AD3704260012345">
        </div>
        <div class="col-6 form-group iv-country">
            <label for="iv_country">{{ __('Country') }}</label>
            <input type="text" class="form-control" id="iv_country" name="country" value="{{ $f['country'] ?? '' }}" maxlength="60" placeholder="{{ __('e.g. New Zealand') }}">
        </div>
        @if (!$settings->lut || ($settings->lut_until && $settings->lut_until < now()->toDateString()))
            <div class="col-12 iv-lut"><small class="lg-hint d-block mb-2 text-danger">{{ $settings->lut ? __('The LUT in Invoice settings has expired: renew it before issuing.') : __('No LUT is set in Invoice settings yet; type it here for now.') }}</small></div>
        @endif
    </div>
</div>
<div class="col-12 form-group">
    <label for="iv_terms_days">{{ __('Payment terms') }}</label>
    <select class="form-control" id="iv_terms_days" name="payment_terms">
        <option value="">{{ __('As dated below') }}</option>
        @foreach (InvoiceKinds::TERMS as $t => $days)<option value="{{ $t }}" data-days="{{ $days }}" @selected(($f['payment_terms'] ?? '') === $t)>{{ __t($t) }}</option>@endforeach
        <option value="Milestone" @selected(($f['payment_terms'] ?? '') === 'Milestone')>{{ __('Milestone') }}</option>
    </select>
</div>
<input type="hidden" name="crm_milestone_id" id="iv_milestone" value="{{ $f['crm_milestone_id'] ?? '' }}">

@push('scripts')
<script>
    (function () {
        var form = $('#iv-form'), banks = window.ivBanks = @js(['inr' => (string) $settings->bank, 'foreign' => (string) $settings->bank_foreign]);
        var t = @js(['lut' => __('Export: no GST, under the LUT'), 'igst' => __('Export: IGST on every line'), 'sez' => __('SEZ: always IGST; choose 0% on the lines when it goes under the LUT')]);
        var fmt = @js(company()->moment_date_format ?: 'DD-MM-YYYY'), was = null;
        function kind() { return $('#iv_kind').val(); }
        window.ivCurrency = function () { return kind() === 'domestic' ? 'INR' : $('#iv_currency').val(); };
        window.ivKindText = function () { return { export_lut: t.lut, export_igst: t.igst, sez: t.sez }[kind()] || ''; };

        function draw() {
            var k = kind(), abroad = k === 'export_lut' || k === 'export_igst', code = ivCurrency(), symbol = $('#iv_currency option[value="' + code + '"]').data('symbol') || '₹';
            $('.iv-foreign').toggle(k !== 'domestic');
            $('.iv-rate').toggle(code !== 'INR');
            $('.iv-lut').toggle(k === 'export_lut' || k === 'sez');
            $('.iv-country').toggle(abroad);
            $('.iv-code').text(code);
            $('.iv-cur').text(symbol);
            $('#iv_pos').closest('.form-group').find('.bootstrap-select').toggle(!abroad);
            // under the LUT each line is 0%; going back gives the usual rate again
            var $gst = $('#iv-lines [data-f=gst], #iv_other_gst');
            $gst.prop('disabled', k === 'export_lut');
            if (k === 'export_lut') { $gst.val('0'); } else if (was === 'export_lut') { $('#iv-lines [data-f=gst]').val('18'); }
            // the account the money goes to follows the currency, unless someone typed their own
            var $bank = $('#iv_bank'), now = $.trim($bank.val()), want = code === 'INR' ? banks.inr : (banks.foreign || banks.inr);
            if (was !== null && (now === '' || now === $.trim(banks.inr) || now === $.trim(banks.foreign))) { $bank.val(want); }
            was = k;
        }
        $('#iv_kind').on('change', function () {
            if (this.value.indexOf('export') === 0 && $('#iv_currency').val() === 'INR') { $('#iv_currency').val('USD'); }
            draw();
        });
        $('#iv_currency').on('change', draw);
        $('#iv-add').on('click', function () { setTimeout(function () { draw(); many(); }, 0); });

        // payment terms -> due date
        function due() {
            var days = $('#iv_terms_days option:selected').data('days'), from = moment($('#iv_issue').val(), fmt, true);
            if (days !== undefined && from.isValid()) { $('#iv_due').val(from.add(days, 'days').format(fmt)); }
        }
        $('#iv_terms_days').on('change', due);
        $('#iv_issue').on('change blur', due);

        // one invoice, several projects
        function many() {
            var on = $('#iv-many').is(':checked');
            $('.iv-line-project').toggle(on);
            if (!on) { $('#iv-lines [data-f=project_id]').val(''); }
        }
        $('#iv-many').on('change', function () { many(); $('#iv_po').trigger('change'); });

        // a PO chosen: its currency and payment terms
        $(document).off('iv:po').on('iv:po', function (e, po) {
            if (po.currency_code !== 'INR') {
                if (kind() === 'domestic') { $('#iv_kind').selectpicker('val', 'export_lut'); }
                $('#iv_currency').val(po.currency_code);
                if (!$('#iv_xrate').val()) { $('#iv_xrate').val(po.factor); }
            }
            if ($('#iv_terms_days option[value="' + po.payment_terms + '"]').length) { $('#iv_terms_days').val(po.payment_terms); due(); }
            draw();
        });
        $('#iv_client').on('change', function () { setTimeout(draw, 0); });
        draw();
        many();
    })();
</script>
@endpush

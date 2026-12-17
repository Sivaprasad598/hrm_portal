@include('crm::partials.styles')
@include('crmopportunities::opportunities.styles')
@php
    use AppModules\Crm\Support\Options;
    use AppModules\CrmOpportunities\Services\Quotes;
    $q = $quote;
    $o = $opportunity;
    $url = $q->id ? route('crm.quotes.update', $q->id) : route('crm.quotes.store');
    $units = Options::choices('unit');
    $num = fn ($v) => $v === null || $v === '' ? '' : rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
@endphp
{{-- The quote builder (SRS 5.4): lines, discount, tax, the margin panel and live totals. --}}
<div class="crm-panel">
    <div class="crm-panel-head"><h4>{{ $q->id ? __('Edit') . ' ' . $q->number : __('New quote') }}</h4><span class="crm-muted">{{ $o->number }} · {{ $o->name }} · {{ $o->client_name }}</span></div>
    @if ($q->id && $q->status === 'rejected')
        <div class="op-banner is-rejected"><i class="fa fa-times-circle"></i><span>{{ __('Rejected: :v1. Change it and submit again.', ['v1' => $q->approval_comments]) }}</span></div>
    @endif
    @if (($q->version ?? 1) > 1)<div class="op-banner is-info"><i class="fa fa-code-branch"></i><span>{{ __('Version :v1 - :v2', ['v1' => $q->version, 'v2' => $q->revision_reason]) }}</span></div>@endif
    @if (Route::has('crm-ai.quote.rates'))@include('crmai::quote', ['o' => $o])@endif
    <form id="qt-form" class="crm-form" onsubmit="event.preventDefault(); qtSave(this)">
        @csrf
        @if ($q->id)<input type="hidden" name="_method" value="PUT">@endif
        <input type="hidden" name="opportunity_id" value="{{ $o->id }}">
        <div class="form-group"><label for="qt-intro">{{ __('Introduction') }}</label><textarea name="intro" id="qt-intro" class="form-control" rows="2">{{ $q->intro }}</textarea></div>
        <div class="crm-section">{{ __('Lines (:v1)', ['v1' => $o->currency]) }}</div>
        <div class="table-responsive">
            <table class="crm-table qt-lines" id="qt-lines">
                <thead><tr><th style="min-width: 220px">{{ __('Service / description') }}</th><th>SAC</th><th>{{ __('Unit') }}</th><th class="n">{{ __('Qty') }}</th><th class="n">{{ __('Rate') }}</th><th class="n">{{ __('Amount') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($lines as $i => $l)
                        <tr>
                            <td><input type="text" class="form-control mb-1" name="lines[{{ $i }}][service]" value="{{ $l->service }}" maxlength="191" placeholder="{{ __('Service') }}">
                                <textarea class="form-control" name="lines[{{ $i }}][description]" rows="1" placeholder="{{ __('Description') }}">{{ $l->description }}</textarea></td>
                            <td style="width: 100px"><input type="text" class="form-control" name="lines[{{ $i }}][sac]" value="{{ $l->sac }}" maxlength="20"></td>
                            <td style="width: 120px"><select class="form-control" name="lines[{{ $i }}][unit]"><option value="">--</option>@foreach ($units as $k => $v)<option value="{{ $k }}" @selected($l->unit === $k)>{{ $v }}</option>@endforeach</select></td>
                            <td style="width: 90px"><input type="text" class="form-control text-right qt-qty" name="lines[{{ $i }}][qty]" value="{{ $num($l->qty) }}"></td>
                            <td style="width: 130px"><input type="text" class="form-control text-right qt-rate" name="lines[{{ $i }}][rate]" value="{{ $num($l->rate) }}"></td>
                            <td class="n qt-amt" style="width: 120px"></td>
                            <td style="width: 30px"><a href="#" class="text-danger qt-del" title="{{ __('Remove line') }}"><i class="fa fa-times"></i></a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <a href="#" id="qt-add" class="f-13"><i class="fa fa-plus mr-1"></i>{{ __('Add line') }}</a>
        <div class="row mt-3">
            <div class="col-md-6">
                <div class="row">
                    <div class="col-6 form-group"><label for="qt-dpct">{{ __('Discount %') }}</label><input type="text" name="discount_pct" id="qt-dpct" class="form-control qt-calc" value="{{ $num($q->discount_pct) }}"></div>
                    <div class="col-6 form-group"><label for="qt-damt">{{ __('or amount') }}</label><input type="text" name="discount_amount" id="qt-damt" class="form-control qt-calc" value="{{ (float) $q->discount_amount > 0 ? $num($q->discount_amount) : '' }}"></div>
                    <div class="col-6 form-group"><label for="qt-tax">{{ __('GST %') }}</label>
                        <select name="tax_pct" id="qt-tax" class="form-control qt-calc">@foreach (\AppModules\Crm\Support\TaxCodes::rates($q->tax_pct) as $r)<option value="{{ $r }}" @selected((float) $q->tax_pct === (float) $r)>{{ $r }}%</option>@endforeach</select></div>
                    <div class="col-6 form-group"><label class="d-flex align-items-center mt-4" style="gap: 8px"><input type="checkbox" name="export_lut" value="1" id="qt-lut" class="qt-calc" @checked($q->export_lut)> {{ __('Export under LUT (0%)') }}</label></div>
                    <div class="col-12 form-group" id="qt-lut-row" @if (!$q->export_lut) style="display: none" @endif><label for="qt-lutref">{{ __('LUT reference') }} <sup>*</sup></label>
                        <input type="text" name="lut_reference" id="qt-lutref" class="form-control" maxlength="120" value="{{ $q->lut_reference ?? '' }}"></div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="qt-sum" id="qt-sum"></div>
            </div>
        </div>
        <div class="qt-margin mt-3">
                <div class="crm-section mt-0">{{ __(':v1 (internal - not on the quote)', ['v1' => $margins ? __('Cost and margin') : __('Estimated cost')]) }}</div>
                <div class="row">
                    <div class="col-md-4 col-6 form-group"><label for="qt-ci">{{ __('Internal cost') }} <sup>*</sup></label><input type="text" name="cost_internal" id="qt-ci" class="form-control qt-calc" value="{{ $num($q->cost_internal) }}"></div>
                    <div class="col-md-4 col-6 form-group"><label for="qt-co">{{ __('Outsourcing cost') }}</label><input type="text" name="cost_outsource" id="qt-co" class="form-control qt-calc" value="{{ $num($q->cost_outsource) }}"></div>
                    @if ($margins)<div class="col-md-4 col-12 form-group"><label>{{ __('Margin (before tax)') }}</label><div class="f-18" id="qt-margin">--</div></div>@endif
                </div>
                <div id="qt-approval" class="f-13"></div>
        </div>
        <div class="crm-section">{{ __('Terms') }}</div>
        <div class="row">
            <div class="col-md-4 form-group"><label for="qt-valid">{{ __('Valid until') }} <sup>*</sup></label><input type="date" name="validity_date" id="qt-valid" class="form-control" value="{{ $q->validity_date }}"></div>
            <div class="col-md-4 form-group"><label for="qt-pay">{{ __('Payment terms') }} <sup>*</sup></label>
                <select name="payment_terms" id="qt-pay" class="form-control"><option value="">{{ __('Choose') }}</option>
                    @foreach (Options::choices('payment_terms') as $k => $v)<option value="{{ $k }}" @selected((string) $q->payment_terms === (string) $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="col-md-4 form-group"><label for="qt-del">{{ __('Delivery terms') }}</label>
                <input type="text" name="delivery_terms" id="qt-del" class="form-control" maxlength="500" list="qt-del-list" value="{{ $q->delivery_terms }}">
                <datalist id="qt-del-list">@foreach (Options::pairs('delivery_terms') as $v)<option value="{{ $v }}">@endforeach</datalist></div>
            <div class="col-12 form-group"><label for="qt-notes">{{ __('Notes / terms and conditions') }}</label><textarea name="notes" id="qt-notes" class="form-control" rows="3">{{ $q->notes }}</textarea></div>
            <div class="col-12 form-group"><label for="qt-dev">{{ __('Contract terms other than our standard (internal - not on the quote)') }}</label>
                <textarea name="contract_deviation" id="qt-dev" class="form-control qt-calc" rows="2" maxlength="1000" placeholder="{{ __('e.g. penalty clause, unlimited liability, 10% retention. Leave empty if none.') }}">{{ $q->contract_deviation ?? '' }}</textarea>
                <span class="crm-help">{{ __('Filled in, the quote needs approval whatever its value.') }}</span></div>
        </div>
        <div class="crm-actions">
            <button type="submit" class="btn btn-primary" data-submit="1"><i class="fa fa-paper-plane mr-1"></i>{{ __('Save & submit for approval') }}</button>
            <button type="submit" class="btn btn-secondary" data-submit="0">{{ __('Save draft') }}</button>
            <a href="#" class="btn btn-link" onclick="event.preventDefault(); crmReloadPanel('{{ $q->id ? route('crm.quotes.show', $q->id) : route('crm.opportunities.show', $o->id) . '?tab=quotes' }}')">{{ __('Cancel') }}</a>
        </div>
    </form>
</div>
<script>
    $(function () {
        var $t = $('#qt-lines tbody'), timer = null, units = @json($units), sac = @json(\AppModules\Crm\Support\TaxCodes::sac($o->service_line));
        var fmt = function (v) { return (parseFloat(v) || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
        var renumber = function () {
            $t.find('tr').each(function (i) { $(this).find('[name]').each(function () { this.name = this.name.replace(/lines\[\d+\]/, 'lines[' + i + ']'); }); });
        };
        var refresh = function () {
            $t.find('tr').each(function () {
                var q = parseFloat(String($(this).find('.qt-qty').val()).replace(/,/g, '')) || 0, r = parseFloat(String($(this).find('.qt-rate').val()).replace(/,/g, '')) || 0;
                $(this).find('.qt-amt').text(fmt(q * r));
            });
            clearTimeout(timer);
            timer = setTimeout(function () {
                $.easyAjax({ url: '{{ route('crm.quotes.preview') }}', type: 'POST', data: $('#qt-form').serialize().replace(/(^|&)_method=PUT/, ''), success: function (r) {
                    var c = r.c, cur = @json($o->currency), rows = [['Lines', c.sub_total]];
                    if (c.discount_amount > 0) { rows.push(['Discount (' + c.discount_pct + '%)', -c.discount_amount]); }
                    rows.push(['Value before tax', c.value]);
                    if (c.supply_type === 'export') { rows.push(['GST (export under LUT)', 0]); }
                    else if (c.supply_type === 'intra') { rows.push(['CGST ' + (c.tax_pct / 2) + '%', c.cgst], ['SGST ' + (c.tax_pct / 2) + '%', c.sgst]); }
                    else { rows.push(['IGST ' + c.tax_pct + '%', c.igst]); }
                    var html = rows.map(function (x) { return '<span>' + x[0] + '</span><span class="text-right">' + fmt(x[1]) + '</span>'; }).join('');
                    html += '<span class="grand">Total (' + cur + ')</span><span class="grand text-right">' + fmt(c.total) + '</span>';
                    $('#qt-sum').html(html);
                    if (c.margin_pct !== undefined) {
                        var low = r.reasons.some(function (x) { return x.indexOf('Margin') === 0; });
                        $('#qt-margin').html(c.margin_pct === null ? '--' : '<b class="' + (low ? 'low' : 'ok') + '">' + c.margin_pct + '%</b>');
                    }
                    $('#qt-approval').html(r.reasons.length ? '<i class="fa fa-user-check text-warning mr-1"></i>Needs approval (' + r.levels.join(' then ') + '): ' + r.reasons.join('; ') + '.'
                        : '<i class="fa fa-check-circle text-success mr-1"></i>Within the approval limits: approved on submit.');
                } });
            }, 350);
        };
        $('#qt-add').on('click', function (e) {
            e.preventDefault();
            var opts = '<option value="">--</option>' + Object.keys(units).map(function (k) { return '<option value="' + k + '">' + units[k] + '</option>'; }).join('');
            $t.append('<tr><td><input type="text" class="form-control mb-1" name="lines[0][service]" maxlength="191" placeholder="Service"><textarea class="form-control" name="lines[0][description]" rows="1" placeholder="Description"></textarea></td>'
                + '<td><input type="text" class="form-control" name="lines[0][sac]" value="' + sac + '" maxlength="20"></td><td><select class="form-control" name="lines[0][unit]">' + opts + '</select></td>'
                + '<td><input type="text" class="form-control text-right qt-qty" name="lines[0][qty]" value="1"></td><td><input type="text" class="form-control text-right qt-rate" name="lines[0][rate]"></td>'
                + '<td class="n qt-amt"></td><td><a href="#" class="text-danger qt-del" title="Remove line"><i class="fa fa-times"></i></a></td></tr>');
            renumber(); refresh();
        });
        $t.on('click', '.qt-del', function (e) { e.preventDefault(); $(this).closest('tr').remove(); renumber(); refresh(); });
        $('#qt-form').on('input change', '.qt-qty, .qt-rate, .qt-calc', function () {
            if (this.id === 'qt-dpct' && this.value) { $('#qt-damt').val(''); }
            if (this.id === 'qt-damt' && this.value) { $('#qt-dpct').val(''); }
            $('#qt-lut-row').toggle($('#qt-lut').is(':checked')); $('#qt-tax').prop('disabled', $('#qt-lut').is(':checked'));
            refresh();
        });
        $('#qt-form [type="submit"]').on('click', function () { $('#qt-form').data('submit', $(this).data('submit') || 0); });
        $('#qt-tax').prop('disabled', $('#qt-lut').is(':checked'));
        refresh();
    });
    window.qtSave = function (form) { opSubmit(form, '{{ $url }}', '&submit=' + ($(form).data('submit') || 0)); };
</script>

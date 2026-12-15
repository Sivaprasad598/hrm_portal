@include('crm::partials.styles')
@include('crmopportunities::opportunities.styles')
@include('crmpurchaseorders::pos.styles')
@php
    use AppModules\Crm\Support\Options;
    use AppModules\CrmOpportunities\Services\Opportunities;
    $p = $po;
    $o = $opportunity;
    $url = $p->id ? route('crm.pos.update', $p->id) : route('crm.pos.store');
    $triggers = Options::choices('milestone_trigger');
@endphp
<div class="crm-panel">
    <div class="crm-panel-head"><h4>{{ $p->id ? __('Edit') . ' ' . $p->number : __('Record a purchase order') }}</h4>
        @if ($o)<span class="op-stage" style="--c: {{ Opportunities::STAGES[$o->stage][1] }}">{{ __t(Opportunities::label($o->stage)) }}</span>@endif</div>

    @if (!$o)
        <div class="form-group"><label for="po-opp">{{ __('Opportunity') }} <sup>*</sup></label>
            <select id="po-opp" class="form-control select-picker" data-live-search="true" data-size="10"><option value="">{{ __('Choose the won / closing deal') }}</option>
                @foreach ($opportunities as $x)<option value="{{ $x->id }}">{{ $x->number }} · {{ $x->name }}{{ $x->client_name ? ' · ' . $x->client_name : '' }}{{ $x->pending_po ? ' (' . __('waits for PO') . ')' : ' (' . __t(Opportunities::label($x->stage)) . ')' }}</option>@endforeach</select>
            <span class="crm-help">{{ __('A PO is recorded for an opportunity at Propose, Negotiate or Closed Won; a deal not yet won is closed won with it.') }}</span></div>
        <script>$(function () { $('#po-opp').selectpicker().on('change', function () { if (this.value) { crmReloadPanel(@json(route('crm.pos.create')) + '?opportunity=' + this.value); } }); });</script>
    @else
        <div class="crm-muted mb-3">{{ $o->number }} · {{ $o->name }} · {{ $o->client_name ?: '--' }} · Owner {{ $o->owner_name ?: '--' }}
            @if (!$p->id && $o->stage !== 'closed_won') · <b>{{ __('saving closes it won') }}</b>@endif</div>
        @if (!$p->id && Route::has('crm-ai.fill'))@include('crmai::fill', ['kind' => 'po', 'form' => '#po-form', 'ref' => $o->id])@endif
        <form id="po-form" class="crm-form" enctype="multipart/form-data" onsubmit="event.preventDefault(); poSubmit(this, '{{ $url }}')">
            @csrf
            @if ($p->id)<input type="hidden" name="_method" value="PUT">@endif
            <input type="hidden" name="opportunity_id" value="{{ $o->id }}">
            <div class="crm-section">{{ __('The PO') }}</div>
            <div class="row">
                <div class="col-md-6 form-group"><label for="po-num">{{ __('Client PO number') }} <sup>*</sup></label>
                    <input type="text" name="client_po_number" id="po-num" class="form-control" maxlength="120" value="{{ $p->client_po_number }}" placeholder="{{ __('As printed on the PO') }}">
                    <div class="custom-control custom-checkbox mt-1"><input type="checkbox" class="custom-control-input" name="award_evidence" id="po-award" value="1" @checked($p->award_evidence)>
                        <label class="custom-control-label f-13" for="po-award">{{ __('No formal PO: an email / letter award (give the client\'s reference)') }}</label></div></div>
                <div class="col-md-6 form-group"><label for="po-contact">{{ __('Client PO contact') }}</label>
                    <select name="contact_id" id="po-contact" class="form-control"><option value="">--</option>
                        @foreach ($contacts as $c)<option value="{{ $c->id }}" @selected((int) $p->contact_id === (int) $c->id)>{{ $c->contact_name }}{{ $c->title ? ' - ' . $c->title : '' }}</option>@endforeach</select></div>
                <div class="col-md-4 col-6 form-group"><label for="po-date">{{ __('PO date') }} <sup>*</sup></label><input type="date" name="po_date" id="po-date" class="form-control" value="{{ $p->po_date }}"></div>
                <div class="col-md-4 col-6 form-group"><label for="po-recv">{{ __('Received on') }} <sup>*</sup></label><input type="date" name="received_date" id="po-recv" class="form-control" value="{{ $p->received_date }}"></div>
                <div class="col-md-4 col-6 form-group"><label for="po-exp">{{ __('Valid until') }}</label><input type="date" name="expiry_date" id="po-exp" class="form-control" value="{{ $p->expiry_date }}">
                    <span class="crm-help">{{ __('Reminder :v1 days before.', ['v1' => \AppModules\Crm\Support\CrmSettings::int('po.expiry_days', 30)]) }}</span></div>
                <div class="col-md-4 col-6 form-group"><label for="po-value">{{ __('PO value (before tax)') }} <sup>*</sup></label>
                    <input type="text" name="value" id="po-value" class="form-control" value="{{ $p->value }}"></div>
                <div class="col-md-2 col-6 form-group"><label for="po-cur">{{ __('Currency') }}</label>
                    <select name="currency" id="po-cur" class="form-control">@foreach (Options::choices('currency') as $k => $v)<option value="{{ $k }}" @selected(($p->currency ?: 'INR') === $k)>{{ $k }}</option>@endforeach</select></div>
                <div class="col-md-2 col-6 form-group" id="po-rate-row" @if (($p->currency ?: 'INR') === 'INR') style="display: none" @endif><label for="po-rate">{{ __('Rate to INR') }} <sup>*</sup></label>
                    <input type="text" name="exchange_rate" id="po-rate" class="form-control" value="{{ $p->exchange_rate }}"></div>
                <div class="col-md-4 form-group"><label for="po-terms">{{ __('Payment terms') }}</label>
                    <select name="payment_terms" id="po-terms" class="form-control"><option value="">--</option>
                        @foreach (Options::choices('payment_terms') as $k => $v)<option value="{{ $k }}" @selected((string) $p->payment_terms === (string) $k)>{{ $v }}</option>@endforeach</select></div>
                <div class="col-md-4 form-group"><label for="po-bd">{{ __('BD member credited') }} <sup>*</sup></label>
                    <select name="bd_member_id" id="po-bd" class="form-control select-picker" data-live-search="true" data-size="8"><option value="">{{ __('Choose') }}</option>
                        @foreach ($staffList as $u)<option value="{{ $u->id }}" @selected((int) $p->bd_member_id === (int) $u->id)>{{ $u->name }}</option>@endforeach</select>
                    <span class="crm-help">{{ __('Counts toward their quarterly target.') }}</span></div>
                <div class="col-md-4 form-group"><label for="po-src">{{ __('Business generated through') }}</label>
                    <select name="source" id="po-src" class="form-control"><option value="">--</option>
                        @foreach (Options::choices('lead_source') as $k => $v)<option value="{{ $k }}" @selected((string) $p->source === (string) $k)>{{ $v }}</option>@endforeach</select></div>
                <div class="col-md-12 form-group"><label for="po-bill">{{ __('Billing address') }}</label>
                    <textarea name="billing_address" id="po-bill" class="form-control" rows="2" maxlength="1000">{{ $p->billing_address }}</textarea></div>
                <div class="col-md-12 form-group"><label for="po-doc">{{ $p->award_evidence ? __('Award evidence') : __('PO document') }} {!! $hasDocument ? '' : '<sup>*</sup>' !!}</label>
                    <input type="file" name="document" id="po-doc" class="form-control" accept=".pdf,.png,.jpg,.jpeg,.doc,.docx,.msg,.eml">
                    <span class="crm-help">{{ $hasDocument ? __('Already attached; choose a file only to add a newer one.') : __('The PO, or the award email / letter.') }} Up to {{ \AppModules\Crm\Services\Files::maxMb() }} MB.</span></div>
            </div>

            @include('crmpurchaseorders::pos.items-form')

            <div class="crm-section">{{ __('Payment milestones') }} <span class="crm-muted f-12 ml-1" id="po-ms-sum"></span></div>
            <div class="table-responsive">
                <table class="table table-sm po-ms" id="po-ms">
                    <thead><tr><th>{{ __('Milestone') }}</th><th style="width: 90px">{{ __('% of PO') }}</th><th style="width: 120px" class="text-right">{{ __('Amount') }}</th><th style="width: 150px">{{ __('Trigger') }}</th><th style="width: 150px">{{ __('Due date') }}</th><th style="width: 36px"></th></tr></thead>
                    <tbody>
                        @foreach ($milestones as $i => $m)
                            <tr>
                                <td><input type="text" name="milestones[{{ $i }}][name]" class="form-control form-control-sm" maxlength="191" value="{{ $m->name }}"></td>
                                <td><input type="text" name="milestones[{{ $i }}][percent]" class="form-control form-control-sm po-pct" value="{{ rtrim(rtrim(number_format((float) $m->percent, 2, '.', ''), '0'), '.') }}"></td>
                                <td class="text-right po-amt"></td>
                                <td><select name="milestones[{{ $i }}][trigger]" class="form-control form-control-sm"><option value="">--</option>
                                    @foreach ($triggers as $k => $v)<option value="{{ $k }}" @selected($m->trigger === $k)>{{ $v }}</option>@endforeach</select></td>
                                <td><input type="date" name="milestones[{{ $i }}][due_date]" class="form-control form-control-sm" value="{{ $m->due_date }}"></td>
                                <td><button type="button" class="btn btn-link btn-sm text-danger p-0 po-ms-del" title="{{ __('Remove') }}"><i class="fa fa-times"></i></button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <button type="button" class="btn btn-outline-secondary btn-sm mb-3" id="po-ms-add"><i class="fa fa-plus mr-1"></i>{{ __('Milestone') }}</button>

            @if (!$p->id)
                <div class="crm-section">{{ __('The project') }}</div>
                <div class="d-flex flex-wrap mb-2" style="gap: 16px">
                    <div class="custom-control custom-radio"><input type="radio" class="custom-control-input" name="project_mode" id="po-pm-new" value="new" checked>
                        <label class="custom-control-label" for="po-pm-new">{{ __('Make a new project') }}</label></div>
                    @if ($linkable->count())
                        <div class="custom-control custom-radio"><input type="radio" class="custom-control-input" name="project_mode" id="po-pm-old" value="existing">
                            <label class="custom-control-label" for="po-pm-old">{{ __('Fund an existing project of the account') }}</label></div>
                    @endif
                </div>
                <div class="row po-pm" data-mode="new">
                    <div class="col-md-4 form-group"><label for="po-line">{{ __('Service line') }} <sup>*</sup></label>
                        <select name="project_line" id="po-line" class="form-control"><option value="">{{ __('Choose') }}</option>
                            @foreach ($lines as $k => $v)<option value="{{ $k }}" data-next="{{ $peek[$k] ?? '' }}" @selected($project['line'] === $k)>{{ $v }}</option>@endforeach</select>
                        <span class="crm-help" id="po-next"></span></div>
                    <div class="col-md-8 form-group"><label for="po-pname">{{ __('Project name') }}</label>
                        <input type="text" name="project_name" id="po-pname" class="form-control" maxlength="191" value="{{ $project['name'] }}"></div>
                    <div class="col-md-4 form-group"><label for="po-pe">{{ __('Project engineer (PE)') }} <sup>*</sup></label>
                        <select name="pe_id" id="po-pe" class="form-control select-picker" data-live-search="true" data-size="8"><option value="">{{ __('Choose') }}</option>
                            @foreach ($staffList as $u)<option value="{{ $u->id }}" @selected((int) $project['pe_id'] === (int) $u->id)>{{ $u->name }}</option>@endforeach</select>
                        <span class="crm-help">{{ __('Accepts the handoff.') }}</span></div>
                    <div class="col-md-4 col-6 form-group"><label for="po-prio">{{ __('Priority') }}</label>
                        <select name="priority" id="po-prio" class="form-control">@foreach (Options::choices('project_priority') as $k => $v)<option value="{{ $k }}" @selected($project['priority'] === $k)>{{ $v }}</option>@endforeach</select></div>
                    <div class="col-md-4 col-6 form-group"><label for="po-start">{{ __('Planned start') }} <sup>*</sup></label>
                        <input type="date" name="start_date" id="po-start" class="form-control" value="{{ $project['start_date'] }}"></div>
                </div>
                @if ($linkable->count())
                    <div class="row po-pm" data-mode="existing" style="display: none">
                        <div class="col-md-12 form-group"><label for="po-exist">{{ __('Project') }} <sup>*</sup></label>
                            <select name="existing_project" id="existing_project" class="form-control"><option value="">{{ __('Choose') }}</option>
                                @foreach ($linkable as $x)<option value="{{ $x->id }}">{{ $x->project_short_code ? $x->project_short_code . ' · ' : '' }}{{ $x->project_name }} ({{ $x->status }})</option>@endforeach</select></div>
                    </div>
                @endif
                <p class="crm-muted">{{ __('The project starts as Not started with its delivery handoff checklist; it moves to In progress once the checklist is ticked and the PE accepts it. Finance verifies the PO before any invoice.') }}</p>
            @endif

            <div class="form-group"><label for="po-notes">{{ __('Notes') }}</label><textarea name="notes" id="po-notes" class="form-control" rows="2">{{ $p->notes }}</textarea></div>
            <div class="crm-actions"><button type="submit" class="btn btn-primary">{{ $p->id ? __('Save') : __('Record PO') }}</button></div>
        </form>
    @endif
</div>
@if ($o)
<script>
    $(function () {
        var $f = $('#po-form'), triggers = @json($triggers), n = {{ $milestones->count() }};
        $('#po-bd, #po-pe').selectpicker();
        var num = function (v) { v = parseFloat(String(v || '').replace(/,/g, '')); return isNaN(v) ? 0 : v; };
        var recalc = function () {
            var value = num($('#po-value').val()), total = 0;
            $('#po-ms tbody tr').each(function () {
                var pct = num($(this).find('.po-pct').val());
                total += pct;
                $(this).find('.po-amt').text((value * pct / 100).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
            });
            total = Math.round(total * 100) / 100;
            $('#po-ms-sum').text('total ' + total + ' %' + (total === 100 ? '' : ' - must be 100 %')).toggleClass('text-danger', total !== 100);
        };
        $('#po-ms-add').on('click', function () {
            var opts = '<option value="">--</option>' + Object.keys(triggers).map(function (k) { return '<option value="' + k + '">' + $('<i>').text(triggers[k]).html() + '</option>'; }).join('');
            $('#po-ms tbody').append('<tr><td><input type="text" name="milestones[' + n + '][name]" class="form-control form-control-sm" maxlength="191"></td>'
                + '<td><input type="text" name="milestones[' + n + '][percent]" class="form-control form-control-sm po-pct"></td><td class="text-right po-amt"></td>'
                + '<td><select name="milestones[' + n + '][trigger]" class="form-control form-control-sm">' + opts + '</select></td>'
                + '<td><input type="date" name="milestones[' + n + '][due_date]" class="form-control form-control-sm"></td>'
                + '<td><button type="button" class="btn btn-link btn-sm text-danger p-0 po-ms-del" title="Remove"><i class="fa fa-times"></i></button></td></tr>');
            n++;
            recalc();
        });
        $f.on('click', '.po-ms-del', function () { $(this).closest('tr').remove(); recalc(); });
        $f.on('input', '.po-pct, #po-value', recalc);
        $('#po-cur').on('change', function () { $('#po-rate-row').toggle(this.value !== 'INR'); });
        $('input[name="project_mode"]').on('change', function () { $('.po-pm').hide().filter('[data-mode="' + this.value + '"]').show(); });
        var next = function () { var t = $('#po-line option:selected').data('next'); $('#po-next').text(t ? 'Project number: ' + t : ''); };
        $('#po-line').on('change', next);
        next();
        recalc();
    });
</script>
@endif

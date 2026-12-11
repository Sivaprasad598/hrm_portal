@include('crm::partials.styles')
@include('crmopportunities::opportunities.styles')
@php
    use AppModules\CrmOpportunities\Services\Opportunities;
    use AppModules\Crm\Support\Options;
    $o = $opportunity;
    $url = $o->id ? route('crm.opportunities.update', $o->id) : route('crm.opportunities.store');
    $stage = $o->stage ?? 'discover';
    $default = Opportunities::probability($stage);
    $others = array_filter(explode(',', (string) ($o->other_contact_ids ?? '')));
    $closed = in_array($stage, ['closed_won', 'closed_lost'], true);
@endphp
<div class="crm-panel">
    <div class="crm-panel-head"><h4>{{ $o->id ? 'Edit ' . $o->number : 'New opportunity' }}</h4>
        @if ($o->id)<span class="op-stage" style="--c: {{ Opportunities::STAGES[$stage][1] }}">{{ Opportunities::label($stage) }}</span>@endif</div>
    <form id="op-form" class="crm-form" onsubmit="event.preventDefault(); opSubmit(this, '{{ $url }}')">
        @csrf
        @if ($o->id)<input type="hidden" name="_method" value="PUT">@endif
        <div class="crm-section">The opportunity</div>
        <div class="row">
            <div class="col-md-8 form-group"><label for="op-name">Name <sup>*</sup></label>
                <input type="text" name="name" id="op-name" class="form-control" maxlength="255" value="{{ $o->name ?? '' }}" placeholder="e.g. IRONLINE - Bus Duct Supports BDS-9"></div>
            <div class="col-md-4 form-group"><label for="op-type">Type <sup>*</sup></label>
                <select name="opp_type" id="op-type" class="form-control">@foreach (Options::pairs('opportunity_type') as $k => $v)<option value="{{ $k }}" @selected(($o->opp_type ?? 'new_business') === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="col-md-12 form-group"><label for="op-desc">Description of the requirement</label>
                <textarea name="description" id="op-desc" class="form-control" rows="3" placeholder="Problem, scope, deliverables - needed before Solve">{{ $o->description ?? '' }}</textarea></div>
            <div class="col-md-6 form-group" id="op-parent-row" @if (!in_array($o->opp_type ?? '', ['expansion', 'change_order'], true)) style="display: none" @endif>
                <label for="op-parent">Parent opportunity <sup>*</sup></label>
                <select name="parent_id" id="op-parent" class="form-control select-picker" data-live-search="true" data-size="8"><option value="">--</option>
                    @foreach ($parents as $p)<option value="{{ $p->id }}" @selected((int) ($o->parent_id ?? 0) === (int) $p->id)>{{ $p->number }} · {{ $p->name }}</option>@endforeach</select></div>
            <div class="col-md-6 form-group"><label for="op-loc">Location / site</label><input type="text" name="location" id="op-loc" class="form-control" maxlength="191" value="{{ $o->location ?? '' }}"></div>
        </div>
        <div class="crm-section">Account and people</div>
        <div class="row">
            <div class="col-md-6 form-group"><label for="op-client">Account <sup>*</sup></label>
                <select name="client_id" id="op-client" class="form-control select-picker" data-live-search="true" data-size="8"><option value="">Choose</option>
                    @foreach ($accounts as $a)<option value="{{ $a->user_id }}" @selected((int) ($o->client_id ?? 0) === (int) $a->user_id)>{{ $a->company_name }}{{ $a->client_code ? ' (' . $a->client_code . ')' : '' }}</option>@endforeach</select></div>
            <div class="col-md-6 form-group"><label for="op-contact">Primary contact</label>
                <select name="contact_id" id="op-contact" class="form-control op-contacts" data-value="{{ $o->contact_id ?? '' }}"><option value="">--</option></select></div>
            <div class="col-md-6 form-group"><label for="op-dm">Decision maker</label>
                <select name="decision_maker_id" id="op-dm" class="form-control op-contacts" data-value="{{ $o->decision_maker_id ?? '' }}"><option value="">--</option></select>
                <span class="crm-help">Needed before Propose.</span></div>
            <div class="col-md-6 form-group"><label for="op-others">Other contacts</label>
                <select name="other_contact_ids[]" id="op-others" class="form-control op-contacts" multiple data-value="{{ implode(',', $others) }}"></select></div>
            <div class="col-md-4 form-group"><label for="op-owner">Owner <sup>*</sup></label>
                <select name="owner_id" id="op-owner" class="form-control select-picker" data-live-search="true" data-size="8">
                    @foreach ($owners as $u)<option value="{{ $u->id }}" @selected((int) ($o->owner_id ?? 0) === (int) $u->id)>{{ $u->name }}</option>@endforeach</select></div>
            <div class="col-md-4 form-group"><label for="op-fu">Follow-up owner</label>
                <select name="followup_owner_id" id="op-fu" class="form-control select-picker" data-live-search="true" data-size="8"><option value="">Same as owner</option>
                    @foreach ($owners as $u)<option value="{{ $u->id }}" @selected((int) ($o->followup_owner_id ?? 0) === (int) $u->id)>{{ $u->name }}</option>@endforeach</select></div>
            <div class="col-md-4 form-group"><label for="op-rev">Technical reviewer {!! $stage !== 'discover' ? '<sup>*</sup>' : '' !!}</label>
                <select name="reviewer_id" id="op-rev" class="form-control select-picker" data-live-search="true" data-size="8"><option value="">--</option>
                    @foreach ($owners as $u)<option value="{{ $u->id }}" @selected((int) ($o->reviewer_id ?? 0) === (int) $u->id)>{{ $u->name }}</option>@endforeach</select>
                <span class="crm-help">Needed from Solve.</span></div>
        </div>
        <div class="crm-section">Scope, value and dates</div>
        <div class="row">
            <div class="col-md-4 form-group"><label for="op-line">Service line <sup>*</sup></label>
                <select name="service_line" id="op-line" class="form-control"><option value="">Choose</option>
                    @foreach (Options::pairs('service_line') + ['multiple' => 'Multiple'] as $k => $v)<option value="{{ $k }}" @selected(($o->service_line ?? null) === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="col-md-4 form-group"><label for="op-proc">Procurement type</label>
                <select name="procurement_type" id="op-proc" class="form-control"><option value="">--</option>
                    @foreach (Options::pairs('procurement_type') as $k => $v)<option value="{{ $k }}" @selected(($o->procurement_type ?? null) === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="col-md-4 form-group"><label for="op-budget">Budget status</label>
                <select name="budget_status" id="op-budget" class="form-control"><option value="">--</option>
                    @foreach (Options::pairs('budget_status') as $k => $v)<option value="{{ $k }}" @selected(($o->budget_status ?? null) === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="col-md-4 form-group"><label for="op-value">Estimated value <sup>*</sup></label>
                <input type="text" name="estimated_value" id="op-value" class="form-control" value="{{ $o->estimated_value ?? '' }}" placeholder="Total contract value"></div>
            <div class="col-md-2 col-6 form-group"><label for="op-cur">Currency</label>
                <select name="currency" id="op-cur" class="form-control">@foreach (Options::pairs('currency') as $k => $v)<option value="{{ $k }}" @selected(($o->currency ?? 'INR') === $k)>{{ $k }}</option>@endforeach</select></div>
            <div class="col-md-2 col-6 form-group" id="op-rate-row" @if (($o->currency ?? 'INR') === 'INR') style="display: none" @endif><label for="op-rate">Rate to INR <sup>*</sup></label>
                <input type="text" name="exchange_rate" id="op-rate" class="form-control" value="{{ $o->exchange_rate ?? '' }}"></div>
            <div class="col-md-4 form-group"><label for="op-prob">Probability %</label>
                <input type="number" name="probability" id="op-prob" class="form-control" min="{{ $closed ? 0 : max(0, $default - 20) }}" max="{{ $closed ? 100 : min(100, $default + 20) }}" value="{{ $o->probability ?? $default }}" @readonly($closed)>
                <span class="crm-help">{{ Opportunities::label($stage) }} default {{ $default }}%; you may move it up to 20 points.</span></div>
            <div class="col-md-4 form-group"><label for="op-close">Expected close date <sup>*</sup></label><input type="date" name="expected_close_date" id="op-close" class="form-control" value="{{ $o->expected_close_date ?? '' }}"></div>
            <div class="col-md-4 form-group"><label for="op-start">Expected start date</label><input type="date" name="expected_start_date" id="op-start" class="form-control" value="{{ $o->expected_start_date ?? '' }}"></div>
            <div class="col-md-4 form-group"><label for="op-comp">Competitor / incumbent</label><input type="text" name="competitor" id="op-comp" class="form-control" maxlength="191" value="{{ $o->competitor ?? '' }}"></div>
        </div>
        <div class="crm-section">Next step</div>
        <div class="row">
            <div class="col-md-8 form-group"><label for="op-next">Next step {!! $closed ? '' : '<sup>*</sup>' !!}</label><input type="text" name="next_step" id="op-next" class="form-control" maxlength="191" value="{{ $o->next_step ?? '' }}"></div>
            <div class="col-md-4 form-group"><label for="op-next-d">Date {!! $closed ? '' : '<sup>*</sup>' !!}</label><input type="date" name="next_step_date" id="op-next-d" class="form-control" value="{{ $o->next_step_date ?? '' }}"></div>
        </div>
        <div class="crm-actions"><button type="submit" class="btn btn-primary">Save</button></div>
    </form>
</div>
<script>
    $(function () {
        var contacts = @json($allContacts);
        $('#op-client, #op-owner, #op-fu, #op-rev, #op-parent').selectpicker();
        var fill = function () {
            var client = parseInt($('#op-client').val() || 0, 10);
            $('.op-contacts').each(function () {
                var sel = $(this), keep = String(sel.data('value') || '').split(','), current = sel.val();
                if (current) { keep = [].concat(current); }
                sel.find('option[value!=""]').remove();
                contacts.filter(function (c) { return c.user_id === client; }).forEach(function (c) {
                    sel.append($('<option>').val(c.id).text(c.contact_name + (c.title ? ' - ' + c.title : '')).prop('selected', keep.indexOf(String(c.id)) !== -1));
                });
            });
        };
        fill();
        $('#op-client').on('change', function () { $('.op-contacts').data('value', '').val(''); fill(); });
        $('#op-cur').on('change', function () { $('#op-rate-row').toggle(this.value !== 'INR'); });
        $('#op-type').on('change', function () { $('#op-parent-row').toggle(['expansion', 'change_order'].indexOf(this.value) !== -1); });
    });
</script>

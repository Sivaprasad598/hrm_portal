@include('crm::partials.styles')
@include('crmleads::leads.styles')
@php
    use AppModules\Crm\Support\Options;
    use AppModules\CrmLeads\Services\Leads;
    $l = $lead;
    $back = route('crm.leads.show', $l->id);
    $blocking = collect($problems)->except(['override'])->all();
@endphp
<div class="crm-panel" id="ld-move">
    <div class="crm-panel-head">
        <h4>{{ $l->number }}: {{ Leads::STATUSES[$l->status][0] }} → {{ Leads::STATUSES[$to][0] }}</h4>
        <a href="{{ $back }}" class="ml-auto f-13" onclick="event.preventDefault(); crmReloadPanel(this.href)"><i class="fa fa-arrow-left mr-1"></i>Back to the lead</a>
    </div>

    @if (isset($blocking['status']))
        <div class="crm-warn mb-3">{{ $blocking['status'] }}</div>
        <a href="{{ $to === 'contacted' ? $back . '?tab=activities' : route('crm.leads.edit', $l->id) }}" class="btn btn-outline-secondary btn-sm" onclick="event.preventDefault(); crmReloadPanel(this.href)">
            {{ $to === 'contacted' ? 'Log an activity' : 'Edit the lead' }}</a>
    @else
        <form id="ld-move-form" class="crm-form pt-2" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.leads.move', $l->id) }}', {panel: '{{ $back }}'})">
            @csrf
            <input type="hidden" name="to" value="{{ $to }}">

            @if ($to === 'qualified')
                <p class="crm-muted">Qualifying hands the lead to Sales: the person below accepts or rejects it within {{ \AppModules\Crm\Support\CrmSettings::int('lead_accept_sla_days', 2) }} working day(s).</p>
                <div class="form-group">
                    <label for="m-handoff">Sales owner</label>
                    <select name="handoff_to_id" id="m-handoff" class="form-control select-picker" data-live-search="true" data-size="8" data-dropup-auto="false">
                        <option value="">-- Sales Manager queue (assign later)</option>
                        @foreach ($owners as $o)<option value="{{ $o->id }}" @selected((int) $suggested === (int) $o->id)>{{ $o->name }}</option>@endforeach
                    </select>
                    <span class="crm-help">Suggested: the account owner, else the service line's default owner.</span>
                </div>
                @if ($belowThreshold)
                    <div class="crm-warn mb-3">Fit score {{ $l->fit_score }} is below {{ $threshold }}.</div>
                    @if (isset($problems['override']) && !\AppModules\CrmLeads\Services\LeadAccess::isManager())
                        <p class="text-danger f-13">{{ $problems['override'] }}</p>
                    @else
                        <div class="form-group">
                            <label for="m-override">Why qualify it anyway? <sup>*</sup></label>
                            <input type="text" name="override" id="m-override" class="form-control" maxlength="255">
                        </div>
                    @endif
                @endif
            @endif

            @if ($to === 'nurture')
                <div class="row">
                    <div class="col-md-6 form-group">
                        <label for="m-nr">Reason <sup>*</sup></label>
                        <select name="nurture_reason" id="m-nr" class="form-control select-picker" data-dropup-auto="false"><option value="">--</option>
                            @foreach (Options::pairs('nurture_reason') as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="m-rc">Re-check on <sup>*</sup></label>
                        <input type="date" name="recheck_date" id="m-rc" class="form-control" min="{{ now(company()->timezone)->toDateString() }}" value="{{ now(company()->timezone)->addMonth()->toDateString() }}">
                    </div>
                    <div class="col-12 form-group"><label for="m-nn">Note</label><input type="text" name="nurture_note" id="m-nn" class="form-control" maxlength="255"></div>
                </div>
                @if ($l->nurture_cycles >= 2)<div class="crm-warn mb-3">This will be nurture cycle {{ $l->nurture_cycles + 1 }}. Consider disqualifying instead.</div>@endif
            @endif

            @if ($to === 'disqualified')
                <div class="row">
                    <div class="col-md-6 form-group">
                        <label for="m-dr">Reason <sup>*</sup></label>
                        <select name="disqualify_reason" id="m-dr" class="form-control select-picker" data-dropup-auto="false"><option value="">--</option>
                            @foreach (Options::pairs('disqualify_reason') as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                    </div>
                    <div class="col-12 form-group"><label for="m-dn">Note</label><input type="text" name="disqualify_note" id="m-dn" class="form-control" maxlength="255"></div>
                </div>
            @endif

            @if ($to === 'returned')
                <div class="form-group"><label for="m-rr">Reason <sup>*</sup></label><input type="text" name="return_reason" id="m-rr" class="form-control" maxlength="255"></div>
            @endif

            @if (in_array($to, ['researching', 'contacted'], true))
                <p class="crm-muted">{{ $l->status === 'disqualified' ? 'Reopen the lead and research it again.' : 'Confirm the move.' }}</p>
            @endif

            <div class="crm-actions"><button type="submit" class="btn btn-primary rounded f-14"><i class="fa fa-check mr-1"></i>Move to {{ Leads::STATUSES[$to][0] }}</button></div>
        </form>
    @endif
</div>
<script>$(function () { $('#ld-move .select-picker').selectpicker(); });</script>

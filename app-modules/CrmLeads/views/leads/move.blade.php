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
        <h4>{{ $l->number }}: {{ __t(Leads::STATUSES[$l->status][0]) }} → {{ __t(Leads::STATUSES[$to][0]) }}</h4>
        <a href="{{ $back }}" class="ml-auto f-13" onclick="event.preventDefault(); crmReloadPanel(this.href)"><i class="fa fa-arrow-left mr-1"></i>{{ __('Back to the lead') }}</a>
    </div>

    @if (isset($blocking['status']))
        <div class="crm-warn mb-3">{{ $blocking['status'] }}</div>
        <a href="{{ $to === 'contacted' ? $back . '?tab=activities' : route('crm.leads.edit', $l->id) }}" class="btn btn-outline-secondary btn-sm" onclick="event.preventDefault(); crmReloadPanel(this.href)">
            {{ $to === 'contacted' ? __('Log an activity') : __('Edit the lead') }}</a>
    @else
        <form id="ld-move-form" class="crm-form pt-2" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.leads.move', $l->id) }}', {panel: '{{ $back }}'})">
            @csrf
            <input type="hidden" name="to" value="{{ $to }}">

            @if ($to === 'qualified')
                <p class="crm-muted">{{ __('Qualifying hands the lead to Sales: the person below accepts or rejects it within :v1 working day(s).', ['v1' => \AppModules\Crm\Support\CrmSettings::int('lead_accept_sla_days', 2)]) }}</p>
                <div class="form-group">
                    <label for="m-handoff">{{ __('Sales owner') }}</label>
                    <select name="handoff_to_id" id="m-handoff" class="form-control select-picker" data-live-search="true" data-size="8" data-dropup-auto="false">
                        <option value="">-- {{ __('Sales Manager queue (assign later)') }}</option>
                        @foreach ($owners as $o)<option value="{{ $o->id }}" @selected((int) $suggested === (int) $o->id)>{{ $o->name }}</option>@endforeach
                    </select>
                    <span class="crm-help">{{ __('Suggested: the account owner, else the service line\'s default owner.') }}</span>
                </div>
                @if ($belowThreshold)
                    <div class="crm-warn mb-3">{{ __('Fit score :v1 is below :v2.', ['v1' => $l->fit_score, 'v2' => $threshold]) }}</div>
                    @if (isset($problems['override']) && !\AppModules\CrmLeads\Services\LeadAccess::isManager())
                        <p class="text-danger f-13">{{ $problems['override'] }}</p>
                    @else
                        <div class="form-group">
                            <label for="m-override">{{ __('Why qualify it anyway?') }} <sup>*</sup></label>
                            <input type="text" name="override" id="m-override" class="form-control" maxlength="255">
                        </div>
                    @endif
                @endif
            @endif

            @if ($to === 'nurture')
                <div class="row">
                    <div class="col-md-6 form-group">
                        <label for="m-nr">{{ __('Reason') }} <sup>*</sup></label>
                        <select name="nurture_reason" id="m-nr" class="form-control select-picker" data-dropup-auto="false"><option value="">--</option>
                            @foreach (Options::choices('nurture_reason') as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="m-rc">{{ __('Re-check on') }} <sup>*</sup></label>
                        <input type="date" name="recheck_date" id="m-rc" class="form-control" min="{{ now(company()->timezone)->toDateString() }}" value="{{ now(company()->timezone)->addMonth()->toDateString() }}">
                    </div>
                    <div class="col-12 form-group"><label for="m-nn">{{ __('Note') }}</label><input type="text" name="nurture_note" id="m-nn" class="form-control" maxlength="255"></div>
                </div>
                @if ($l->nurture_cycles >= 2)<div class="crm-warn mb-3">{{ __('This will be nurture cycle :v1. Consider disqualifying instead.', ['v1' => $l->nurture_cycles + 1]) }}</div>@endif
            @endif

            @if ($to === 'disqualified')
                <div class="row">
                    <div class="col-md-6 form-group">
                        <label for="m-dr">{{ __('Reason') }} <sup>*</sup></label>
                        <select name="disqualify_reason" id="m-dr" class="form-control select-picker" data-dropup-auto="false"><option value="">--</option>
                            @foreach (Options::choices('disqualify_reason') as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                    </div>
                    <div class="col-12 form-group"><label for="m-dn">{{ __('Note') }}</label><input type="text" name="disqualify_note" id="m-dn" class="form-control" maxlength="255"></div>
                </div>
            @endif

            @if ($to === 'returned')
                <div class="form-group"><label for="m-rr">{{ __('Reason') }} <sup>*</sup></label><input type="text" name="return_reason" id="m-rr" class="form-control" maxlength="255"></div>
            @endif

            @if (in_array($to, ['researching', 'contacted'], true))
                <p class="crm-muted">{{ $l->status === 'disqualified' ? __('Reopen the lead and research it again.') : __('Confirm the move.') }}</p>
            @endif

            <div class="crm-actions"><button type="submit" class="btn btn-primary rounded f-14"><i class="fa fa-check mr-1"></i>{{ __('Move to :v1', ['v1' => __t(Leads::STATUSES[$to][0])]) }}</button></div>
        </form>
    @endif
</div>
<script>$(function () { $('#ld-move .select-picker').selectpicker(); });</script>

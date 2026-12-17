{{-- Edit a project's delivery details. The status has its own buttons on the panel. --}}
@include('crm::partials.styles')
@include('crmopportunities::opportunities.styles')
@include('crmdelivery::delivery.styles')
@php
    use AppModules\CrmDelivery\Services\Delivery;
    use AppModules\Crm\Support\Options;
    $back = route('crm.delivery.show', $p->id);
    $select = function (string $name, array $choices, $value, bool $empty = true) {
        $out = '<select name="' . $name . '" class="form-control select-picker" data-dropup-auto="false" data-size="8">' . ($empty ? '<option value="">--</option>' : '');
        foreach ($choices + ($value && !isset($choices[$value]) ? [$value => $value] : []) as $k => $v) { $out .= '<option value="' . e($k) . '"' . ((string) $k === (string) $value ? ' selected' : '') . '>' . e($v) . '</option>'; }
        return $out . '</select>';
    };
@endphp
<div class="crm-panel">
    <div class="crm-panel-head"><h4>{{ $p->project_short_code ?: '#' . $p->id }} · {{ $p->project_name }}</h4></div>
    <form id="dl-form" class="crm-form" onsubmit="event.preventDefault(); dlSubmit(this, '{{ route('crm.delivery.update', $p->id) }}')">
        @csrf
        <div class="crm-section">{{ __('Schedule') }}</div>
        <div class="row">
            <div class="col-md-4 col-12 form-group"><label>{{ __('Start date (planned)') }} <sup>*</sup></label><input type="date" name="start_date" class="form-control" value="{{ substr((string) $p->start_date, 0, 10) }}"></div>
            <div class="col-md-4 col-12 form-group"><label>{{ __('Scheduled date') }}</label><input type="date" name="deadline" class="form-control" value="{{ substr((string) $p->deadline, 0, 10) }}">
                <div class="custom-control custom-checkbox mt-1"><input type="checkbox" class="custom-control-input" id="dl-per" name="per_client" value="1" @checked($p->per_client)><label class="custom-control-label f-13" for="dl-per">{{ __('Per client (no fixed date)') }}</label></div></div>
            <div class="col-md-4 col-12 form-group"><label>{{ __('Progress') }} %</label><input type="number" min="0" max="100" name="completion_percent" class="form-control" value="{{ (int) $p->completion_percent }}" @disabled($progressFromTasks)>
                @if ($progressFromTasks)<span class="crm-help">{{ __('Counted from the tasks in Work.') }}</span>@endif</div>
            <div class="col-md-4 col-12 form-group"><label>{{ __('Sub-status') }}</label>{!! $select('sub_status', array_map(fn ($v) => __t($v), Delivery::SUB), $p->sub_status) !!}</div>
            <div class="col-md-8 col-12 form-group"><label>{{ __('Delay reason') }}</label><input type="text" name="delay_reason" class="form-control" maxlength="1000" value="{{ $p->delay_reason }}">
                <span class="crm-help">{{ __('Needed when the scheduled date has passed.') }}</span></div>
        </div>
        <div class="crm-section">{{ __('Project') }}</div>
        <div class="row">
            <div class="col-md-4 col-12 form-group"><label>{{ __('Priority') }} <sup>*</sup></label>{!! $select('priority', Options::choices('project_priority'), $p->priority, false) !!}</div>
            <div class="col-md-4 col-12 form-group"><label>{{ __('Software version') }}</label>{!! $select('software_version', Options::choices('software_version'), $p->software_version) !!}</div>
            <div class="col-md-4 col-12 form-group"><label>{{ __('Environment / standard') }}</label>{!! $select('environment', Options::choices('environment_standard'), $p->environment) !!}</div>
            <div class="col-md-8 col-12 form-group"><label>{{ __('Project location') }}</label><input type="text" name="location" class="form-control" maxlength="191" value="{{ $p->location }}"></div>
            <div class="col-md-4 col-12 form-group"><label>{{ __('Data security level') }}</label>{!! $select('security_level', array_map(fn ($v) => __t($v), Delivery::SECURITY), $p->security_level) !!}
                <span class="crm-help">{{ __('Confidential, Restricted: files for the team only.') }}</span></div>
        </div>
        <div class="crm-section">{{ __('Team') }}</div>
        <div class="row">
            <div class="col-md-4 col-12 form-group"><label>{{ __('Project engineer') }} <sup>*</sup></label><select name="pe_id" class="form-control select-picker" data-live-search="true" data-size="8" data-dropup-auto="false"><option value="">--</option>
                @foreach ($staffList as $u)<option value="{{ $u->id }}" @selected((int) $p->pe_id === (int) $u->id)>{{ $u->name }}</option>@endforeach</select></div>
            <div class="col-md-4 col-12 form-group"><label>{{ __('Client project manager') }}</label>{!! $select('client_pm_contact_id', $contacts->mapWithKeys(fn ($c) => [$c->id => $c->contact_name . ($c->title ? ' · ' . $c->title : '')])->all(), $p->client_pm_contact_id) !!}</div>
            <div class="col-md-4 col-12 form-group"><label>{{ __('Office') }}</label>{!! $select('office', Options::choices('office_location'), $p->office) !!}</div>
            <div class="col-12 form-group"><div class="custom-control custom-checkbox"><input type="checkbox" class="custom-control-input" id="dl-out" name="outsourced" value="1" @checked($p->outsourced)><label class="custom-control-label" for="dl-out">{{ __('Outsourced (all or part)') }}</label></div></div>
            <div class="col-md-8 col-12 form-group dl-out"><label>{{ __('Vendor') }} <sup>*</sup></label><input type="text" name="vendor" class="form-control" maxlength="191" value="{{ $p->vendor }}"></div>
            @if ($canSeeCost)
                <div class="col-md-4 col-12 form-group dl-out"><label>{{ __('Outsource cost (INR)') }}</label><input type="number" step="0.01" min="0" name="outsource_cost" class="form-control" value="{{ $p->outsource_cost }}"></div>
                <div class="col-md-4 col-12 form-group"><label>{{ __('Approved budget, cost (INR)') }}</label><input type="number" step="0.01" min="0" name="budget_cost" class="form-control" value="{{ $p->budget_cost }}"></div>
            @endif
            <div class="col-12 form-group"><label>{{ __('Remarks') }}</label><textarea name="remarks" class="form-control" rows="2">{{ $p->remarks }}</textarea></div>
        </div>
        <div class="crm-actions"><button type="submit" class="btn btn-primary rounded f-14">{{ __('Save') }}</button>
            <a href="{{ $back }}" class="btn btn-link" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ __('Back') }}</a></div>
    </form>
</div>
<script>
    $(function () {
        $('#dl-form .select-picker').selectpicker();
        var out = function () { $('.dl-out').toggle($('#dl-out').is(':checked')); };
        $('#dl-out').on('change', out); out();
    });
</script>

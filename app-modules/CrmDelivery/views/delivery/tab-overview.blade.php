{{-- The project's details, and moving it to the next status with what that status needs. --}}
@php
    use AppModules\CrmDelivery\Services\Delivery;
    use AppModules\Crm\Support\Options;
    $next = $canWork ? Delivery::NEXT[$status] : [];
    $needsReason = $delayed && !$p->delay_reason;
    $buttons = ['in_progress' => [$status === 'on_hold' ? __('Resume') : __('Start the project'), 'btn-primary'], 'on_hold' => [__('Put on hold'), 'btn-outline-secondary'],
        'completed' => [__('Complete'), 'btn-success'], 'closed' => [__('Close the project'), 'btn-primary'], 'cancelled' => [__('Cancel the project'), 'btn-outline-danger']];
    $today = now(company()->timezone)->toDateString();
@endphp
@if ($next)
    <div class="d-flex flex-wrap mb-3" style="gap: 8px">
        @foreach ($next as $to)
            @php $blocked = ($to === 'in_progress' && $p->handoff_status !== 'accepted') || ($to === 'closed' && $closeProblem); @endphp
            <button type="button" class="btn btn-sm {{ $buttons[$to][1] }}" @disabled($blocked)
                onclick="{{ $to === 'closed' || ($to === 'in_progress' && !$needsReason) ? "opPost('" . route('crm.delivery.move', $p->id) . "', { to: '" . $to . "' })" : "dlOpen('dl-to-" . $to . "')" }}">{{ $buttons[$to][0] }}</button>
        @endforeach
    </div>
    @if ($status === 'completed' && $closeProblem)<p class="crm-muted">{{ __t($closeProblem) }}</p>@endif
    @foreach (array_diff($next, ['closed']) as $to)
        <form id="dl-to-{{ $to }}" class="crm-form crm-card p-3 mb-3 dl-part" style="display: none" onsubmit="event.preventDefault(); dlSubmit(this, '{{ route('crm.delivery.move', $p->id) }}')">
            @csrf<input type="hidden" name="to" value="{{ $to }}">
            <div class="row">
                @if ($needsReason && $to !== 'cancelled')
                    <div class="col-12 form-group"><label>{{ __('Reason of the delay') }} <sup>*</sup></label><textarea name="delay_reason" class="form-control" rows="2" maxlength="1000"></textarea></div>
                @endif
                @if ($to === 'on_hold')
                    <div class="col-md-8 col-12 form-group"><label>{{ __('Why is it put on hold?') }} <sup>*</sup></label><textarea name="hold_reason" class="form-control" rows="2" maxlength="1000"></textarea></div>
                    <div class="col-md-4 col-12 form-group"><label>{{ __('Expected to resume') }} <sup>*</sup></label><input type="date" name="resume_date" class="form-control" min="{{ $today }}"></div>
                @elseif ($to === 'completed')
                    <div class="col-md-6 col-12 form-group"><label>{{ __('Delivery date') }} <sup>*</sup></label><input type="date" name="delivery_date" class="form-control" max="{{ $today }}" value="{{ $p->delivery_date ?: $p->latest_submission }}">
                        <span class="crm-help">{{ __('The final deliverables were issued.') }}</span></div>
                    <div class="col-md-6 col-12 form-group"><label>{{ __('Actual completion') }} <sup>*</sup></label><input type="date" name="completion_date" class="form-control" max="{{ $today }}" value="{{ $p->completion_date }}">
                        <span class="crm-help">{{ __('The client accepted them.') }}</span></div>
                @elseif ($to === 'cancelled')
                    <div class="col-md-8 col-12 form-group"><label>{{ __('Reason') }} <sup>*</sup></label><textarea name="cancel_reason" class="form-control" rows="2" maxlength="1000"></textarea></div>
                    <div class="col-md-4 col-12 form-group"><label>{{ __('Billable work to date') }} ({{ $cur }}) <sup>*</sup></label><input type="number" step="0.01" min="0" name="billable_to_date" class="form-control"></div>
                @endif
            </div>
            <div class="crm-actions"><button type="submit" class="btn {{ $to === 'cancelled' ? 'btn-danger' : 'btn-primary' }} btn-sm">{{ $buttons[$to][0] }}</button>
                <button type="button" class="btn btn-link btn-sm" onclick="dlOpen('dl-to-{{ $to }}')">{{ __('Back') }}</button></div>
        </form>
    @endforeach
@endif

<div class="row">
    <div class="col-lg-6">
        <div class="crm-section">{{ __('Schedule') }}</div>
        {!! $kv(['Start date (planned)' => $d($p->start_date), 'Scheduled date' => $p->per_client ? __('Per client') : $d($p->deadline), 'Actual start' => $d($p->actual_start),
            'Latest submission' => $d($p->latest_submission), 'Delivery date' => $d($p->delivery_date), 'Actual completion' => $d($p->completion_date), 'Delay reason' => $p->delay_reason]) !!}
        <div class="crm-section mt-4">{{ __('Team') }}</div>
        {!! $kv(['Project engineer' => $p->pe_name, 'Team' => $members->implode(', '), 'Office' => Options::show('office_location', $p->office),
            'Outsourced' => $p->outsourced ? __('Yes') . ' · ' . $p->vendor : __('No'), 'Client project manager' => $p->cpm_name]) !!}
    </div>
    <div class="col-lg-6">
        <div class="crm-section">{{ __('Project') }}</div>
        {!! $kv(['Service line' => Options::show('service_line', $p->service_line), 'Priority' => Options::show('project_priority', $p->priority), 'Location' => $p->location,
            'Software version' => Options::show('software_version', $p->software_version), 'Environment / standard' => Options::show('environment_standard', $p->environment),
            'Data security level' => $p->security_level ? __t(Delivery::SECURITY[$p->security_level]) : null, 'Quote' => $p->quote_number ?: $p->quote_ref, 'Client PO number' => $p->client_po_number ?: $p->po_ref,
            'Awarded' => $money($p->awarded_amount), 'Handoff' => $handoffLabel ? __t($handoffLabel[0]) : null, 'Closed on' => $d($p->closed_at)]) !!}
        @if ($p->remarks)<div class="crm-section mt-4">{{ __('Remarks') }}</div><div class="f-13" style="white-space: pre-line">{{ $p->remarks }}</div>@endif
    </div>
</div>
@if ($p->project_summary)<div class="crm-section mt-4">{{ __('Scope') }}</div><div class="f-13">{!! nl2br(e(trim(strip_tags(str_replace(['<br />', '<br>', '<br/>'], "\n", (string) $p->project_summary))))) !!}</div>@endif

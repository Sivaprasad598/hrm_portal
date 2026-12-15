{{-- Activities of a CRM record: log one (when allowed), then the timeline. Needs $activities, $canEdit, $subjectType, $subjectId, $panelUrl. --}}
@php
    $tz = company()->timezone;
    $fmt = company()->date_format;
    $formId = 'crm-activity-form-' . $subjectType;
@endphp
@if ($canEdit)
    <form id="{{ $formId }}" class="crm-form crm-card p-3 mb-4" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.activities.store') }}', {panel: '{{ $panelUrl }}'})">
        @csrf
        <input type="hidden" name="subject_type" value="{{ $subjectType }}">
        <input type="hidden" name="subject_id" value="{{ $subjectId }}">
        <div class="row">
            <div class="col-md-4 col-12 form-group">
                <label>{{ __('Type') }} <sup>*</sup></label>
                <select name="type" class="form-control select-picker" data-dropup-auto="false">
                    @foreach (\AppModules\Crm\Support\Options::choices('activity_type') as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-4 col-6 form-group">
                <label>{{ __('Date') }} <sup>*</sup></label>
                <input type="date" name="date" class="form-control" value="{{ now($tz)->toDateString() }}" max="{{ now($tz)->toDateString() }}">
            </div>
            <div class="col-md-4 col-6 form-group">
                <label>{{ __('Time') }} <sup>*</sup></label>
                <input type="time" name="time" class="form-control" value="{{ now($tz)->format('H:i') }}">
            </div>
            <div class="col-12 form-group">
                <label>{{ __('What was discussed') }} <sup>*</sup></label>
                <textarea name="summary" class="form-control" rows="3" placeholder="{{ __('Key points, decisions, what the client asked for') }}"></textarea>
            </div>
            <div class="col-md-4 col-12 form-group">
                <label>{{ __('Outcome') }}</label>
                <select name="outcome" class="form-control select-picker" data-dropup-auto="false">
                    <option value="">--</option>
                    @foreach (\AppModules\Crm\Support\Options::choices('activity_outcome') as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-5 col-12 form-group">
                <label>{{ __('Next action') }}</label>
                <input type="text" name="next_action" class="form-control" maxlength="191" placeholder="{{ __('e.g. Send revised scope') }}">
            </div>
            <div class="col-md-3 col-12 form-group">
                <label>{{ __('Next action date') }}</label>
                <input type="date" name="next_action_date" class="form-control" min="{{ now($tz)->toDateString() }}">
            </div>
        </div>
        <div class="crm-actions"><button type="submit" class="btn btn-primary rounded f-14"><i class="fa fa-plus mr-1"></i>{{ __('Log activity') }}</button></div>
    </form>
@endif

@if ($activities->isEmpty())
    <x-cards.no-record icon="comments" message="{{ __('No activities logged yet.') }}" />
@else
    <ul class="crm-timeline">
        @foreach ($activities as $a)
            <li>
                <span class="crm-dot"></span>
                <div class="crm-when">
                    <b class="text-dark">{{ \AppModules\Crm\Support\Options::show('activity_type', $a->type) }}</b>
                    · {{ \Carbon\Carbon::parse($a->happened_at)->timezone($tz)->format($fmt . ' H:i') }} · {{ $a->by_name ?: '--' }}
                    @if ($a->subject_type !== $subjectType)<span class="crm-badge ml-1">{{ ucfirst($a->subject_type) }}</span>@endif
                    @if ($a->outcome)<span class="crm-badge ml-1">{{ \AppModules\Crm\Support\Options::show('activity_outcome', $a->outcome) }}</span>@endif
                    @if ($canEdit && \AppModules\Crm\Services\Activities::canRemove($a))
                        <a href="#" class="ml-2 text-danger" title="{{ __('Remove') }}" onclick="event.preventDefault(); crmDelete('{{ route('crm.activities.destroy', $a->id) }}', '{{ __('Remove this activity?') }}', '{{ $panelUrl }}')"><i class="fa fa-trash-alt"></i></a>
                    @endif
                </div>
                <div class="crm-what">{{ $a->summary }}</div>
                @if ($a->next_action)
                    <span class="crm-next"><i class="fa fa-flag mr-1"></i>{{ $a->next_action }}{{ $a->next_action_date ? ' · ' . \Carbon\Carbon::parse($a->next_action_date)->translatedFormat($fmt) : '' }}</span>
                @endif
            </li>
        @endforeach
    </ul>
@endif
<script>$(function () { $('#{{ $formId }} .select-picker').selectpicker(); });</script>

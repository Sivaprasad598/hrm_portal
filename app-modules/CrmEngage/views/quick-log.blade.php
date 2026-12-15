@include('crm::partials.styles')
@php
    use AppModules\Crm\Support\Options;
    $tz = company()->timezone;
    $isLead = $type === 'lead';
@endphp
{{-- "How did it go?": log the call / message in seconds and set the next step (an open lead always keeps one). --}}
<div class="crm-panel">
    <div class="crm-panel-head">
        <h4>{{ __('How did it go?') }}</h4>
        <span class="crm-muted">{{ $isLead ? $record->number . ' · ' . $record->company_name : ($record->company_name ?: $record->name) }}</span>
    </div>
    @if ($isLead && $record->next_action)
        <div class="crm-note mb-3"><i class="fa fa-flag mr-1"></i>{{ __('Was:') }} <b>{{ $record->next_action }}</b>{{ $record->next_action_date ? ' · ' . \Carbon\Carbon::parse($record->next_action_date)->format(company()->date_format) : '' }}</div>
    @endif
    @if (Route::has('crm-ai.tidy'))@include('crmai::tidy')@endif
    <form id="eg-quick-log" class="crm-form" onsubmit="event.preventDefault(); egQuickLog(this)">
        @csrf
        <input type="hidden" name="back" value="{{ $backUrl }}">
        <div class="row">
            <div class="col-md-6 form-group">
                <label for="ql-type">{{ __('What was it') }} <sup>*</sup></label>
                <select name="type" id="ql-type" class="form-control">
                    @foreach (Options::choices('activity_type') as $k => $v)<option value="{{ $k }}" @selected($channel === $k)>{{ $v }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-6 form-group">
                <label>{{ __('Outcome') }}</label>
                <div class="d-flex flex-wrap" style="gap: 6px">
                    @foreach (Options::choices('activity_outcome') as $k => $v)
                        <label class="btn btn-outline-secondary btn-sm mb-0 ql-outcome"><input type="radio" name="outcome" value="{{ $k }}" class="d-none">{{ $v }}</label>
                    @endforeach
                </div>
            </div>
            <div class="col-12 form-group">
                <label for="ql-summary">{{ __('What was discussed') }} <sup>*</sup></label>
                <textarea name="summary" id="ql-summary" class="form-control" rows="3" placeholder="{{ __('Spoke to ... agreed to ...') }}">{{ $summary }}</textarea>
            </div>
            <div class="col-md-7 form-group">
                <label for="ql-next">{{ __('Next step') }} {!! $needsNext ? '<sup>*</sup>' : '' !!}</label>
                <input type="text" name="next_action" id="ql-next" class="form-control" maxlength="191" placeholder="{{ __('e.g. Send the proposal') }}">
            </div>
            <div class="col-md-5 form-group">
                <label for="ql-next-date">{{ __('When') }} {!! $needsNext ? '<sup>*</sup>' : '' !!}</label>
                <input type="date" name="next_action_date" id="ql-next-date" class="form-control" min="{{ now($tz)->toDateString() }}">
                <div class="d-flex flex-wrap mt-1" style="gap: 6px">
                    @foreach (['Tomorrow' => \AppModules\CrmEngage\Services\MyDay::nextWorkingDay(), 'In 3 days' => now($tz)->addDays(3)->toDateString(), 'Next week' => now($tz)->addWeek()->toDateString()] as $label => $value)
                        <a href="#" class="crm-muted ql-quick" data-v="{{ $value }}">{{ __t($label) }}</a>
                    @endforeach
                </div>
            </div>
        </div>
        <div class="crm-actions">
            <button type="submit" class="btn btn-primary"><i class="fa fa-check mr-1"></i>{{ __('Save') }}</button>
            <a href="{{ $backUrl }}" class="btn btn-secondary" onclick="event.preventDefault(); egBack()">{{ __('Cancel') }}</a>
        </div>
    </form>
</div>
<script>
    window.egBack = function () {
        var back = @json($backUrl);
        // from My Day (a page) the panel closes and the page reloads; from a lead / account the panel shows it again
        if (back.indexOf('/my-day') !== -1 || back.indexOf('/crm/accounts/') !== -1 && back.indexOf('/360') !== -1) { PageSwap.reload(); } else { crmReloadPanel(back); }
    };
    window.egQuickLog = function (form) {
        $.easyAjax({ url: '{{ route('crm.quick-log.store', [$type, $isLead ? $record->id : $record->user_id]) }}', container: '#eg-quick-log', type: 'POST', blockUI: true,
            disableButton: true, buttonSelector: '#eg-quick-log [type="submit"]', data: $(form).serialize(),
            success: function (r) { if (r.status === 'success') { egBack(); } } });
    };
    $(function () {
        @if (request()->ajax()) $(RIGHT_MODAL_TITLE).text('How did it go?'); @endif
        $('.ql-outcome').on('click', function () { $('.ql-outcome').removeClass('active btn-primary').addClass('btn-outline-secondary'); $(this).addClass('active btn-primary').removeClass('btn-outline-secondary'); });
        $('.ql-quick').on('click', function (e) { e.preventDefault(); $('#ql-next-date').val($(this).data('v')); });
        $('#ql-summary').trigger('focus');
    });
</script>

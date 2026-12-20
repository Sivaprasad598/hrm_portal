{{-- Attendance Settings -> Shift Requests & Alerts. --}}
@php
    $s = \AppModules\Shifts\Services\ShiftSettings::get();
    $ticked = json_decode((string) $s->approval_levels, true) ?: [];
    $steps = ['manager' => [__('Manager'), __('The top manager above the employee, else the person they report to. A manager\'s own request goes to the CEO.')],
        'department_head' => [__('Division head'), __('The head of the employee\'s division.')], 'hr' => [__('HR'), __('Anyone who can approve leave (HR, Admin).')]];
@endphp
@include('attendance-settings.ajax.rules-style')
<div class="w-100 p-4 rules-tab">
    <x-form id="shift-settings-form">
        <div class="rules-head">
            <h3>{{ __('Shift Requests & Alerts') }}</h3>
            <p>{{ __('Who approves a shift change, and who is told about early and missing logins. Leave Settings are not touched.') }}</p>
        </div>

        <div class="rules-group">
            <h4>{{ __('Shift change requests') }}</h4>
            <div class="rule-row">
                <div class="rule-label"><strong>{{ __('Employees can ask for another shift') }}</strong><span>{{ __('From My Attendance: selected days, a period, or a permanent change.') }}</span></div>
                <div class="rule-control"><div class="custom-control custom-switch"><input type="checkbox" class="custom-control-input" id="ss-ask" name="allow_shift_change" value="1" @checked(\AppModules\Shifts\Services\ShiftSettings::employeesMayAsk())><label class="custom-control-label" for="ss-ask"></label></div></div>
            </div>
            @foreach ($steps as $key => [$name, $help])
                <div class="rule-row">
                    <div class="rule-label"><strong>{{ $loop->iteration }}. {{ $name }}</strong><span>{{ $help }}</span></div>
                    <div class="rule-control"><div class="custom-control custom-switch"><input type="checkbox" class="custom-control-input" id="ss-{{ $key }}" name="levels[]" value="{{ $key }}" @checked(in_array($key, $ticked, true))><label class="custom-control-label" for="ss-{{ $key }}"></label></div></div>
                </div>
            @endforeach
            <div class="rule-row">
                <div class="rule-label"><strong>{{ __('Move on when not decided in') }}</strong><span>{{ __('The request goes to the next step. 0: it waits. A step with nobody for it is skipped.') }}</span></div>
                <div class="rule-control"><div class="input-group"><input type="number" min="0" max="30" name="escalate_after_days" class="form-control" value="{{ (int) $s->escalate_after_days }}"><div class="input-group-append"><span class="input-group-text">{{ __('days') }}</span></div></div></div>
            </div>
        </div>

        <div class="rules-group">
            <h4>{{ __('Alerts (bell)') }}</h4>
            @foreach (['early' => [__('Came early'), __('HR is told when somebody logs in this long before their shift.')], 'late' => [__('Not logged in'), __('The employee is told when no login is recorded this long after their shift started. Not on leave, holidays or week offs. Goes by the last pull of punches.')]] as $key => [$name, $help])
                <div class="rule-row">
                    <div class="rule-label"><strong>{{ $name }}</strong><span>{{ $help }}</span></div>
                    <div class="rule-control d-flex align-items-center">
                        <div class="custom-control custom-switch mr-3"><input type="checkbox" class="custom-control-input" id="ss-{{ $key }}" name="{{ $key }}_on" value="1" @checked($s->{$key . '_on'})><label class="custom-control-label" for="ss-{{ $key }}"></label></div>
                        <div class="input-group"><input type="number" min="5" max="240" name="{{ $key }}_minutes" class="form-control" value="{{ (int) $s->{$key . '_minutes'} }}"><div class="input-group-append"><span class="input-group-text">{{ __('minutes') }}</span></div></div>
                    </div>
                </div>
            @endforeach
        </div>
    </x-form>
</div>
<div class="w-100 border-top-grey set-btns">
    <x-setting-form-actions>
        <x-forms.button-primary id="save-shift-settings" icon="check">@lang('app.save')</x-forms.button-primary>
    </x-setting-form-actions>
</div>
<script>
    $('#save-shift-settings').on('click', function () {
        $.easyAjax({ url: @json(route('shift-settings.save')), container: '#shift-settings-form', type: 'POST', blockUI: true, disableButton: true, buttonSelector: '#save-shift-settings', data: $('#shift-settings-form').serialize() });
    });
</script>

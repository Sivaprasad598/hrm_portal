{{-- Attendance Settings -> Permissions: the same limits as Permission Requests -> Limits. --}}
@php $limits = \AppModules\TimePermissions\Services\TimePermissions::limits(); @endphp
@include('attendance-settings.ajax.rules-style')
<div class="w-100 p-4 rules-tab">
    <x-form id="permission-limits-form">
        <div class="rules-head">
            <h3>{{ __('Permission Settings') }}</h3>
            <p>{{ __('Short time off within a working day. HR approves; no salary or leave is deducted.') }}</p>
        </div>

        <div class="rules-group">
            <h4>{{ __('Permission limits') }}</h4>
            <div class="rule-row">
                <div class="rule-label"><strong>{{ __('Permission hours a month') }}</strong><span>{{ __('All permissions of one employee in a month together. One permission may use them all.') }}</span></div>
                <div class="rule-control"><div class="input-group"><input type="number" min="0.5" max="24" step="0.5" name="max_hours" class="form-control" value="{{ rtrim(rtrim(number_format($limits->max_minutes / 60, 2), '0'), '.') }}"><div class="input-group-append"><span class="input-group-text">{{ __('hours') }}</span></div></div></div>
            </div>
            <div class="rule-row">
                <div class="rule-label"><strong>{{ __('Permissions a month') }}</strong><span>{{ __('The hours can be split over this many.') }} {{ __('For every employee. Pending and approved requests count; rejected and withdrawn ones do not.') }}</span></div>
                <div class="rule-control"><div class="input-group"><input type="number" min="1" max="31" name="max_per_month" class="form-control" value="{{ (int) $limits->max_per_month }}"><div class="input-group-append"><span class="input-group-text">{{ __('times') }}</span></div></div></div>
            </div>
        </div>
    </x-form>
</div>
<div class="w-100 border-top-grey set-btns">
    <x-setting-form-actions>
        <x-forms.button-primary id="save-permission-limits" icon="check">@lang('app.save')</x-forms.button-primary>
    </x-setting-form-actions>
</div>
<script>
    $('#save-permission-limits').on('click', function () {
        $.easyAjax({ url: @json(route('time-permissions.settings.save')), container: '#permission-limits-form', type: 'POST', blockUI: true, disableButton: true, buttonSelector: '#save-permission-limits', data: $('#permission-limits-form').serialize() });
    });
</script>

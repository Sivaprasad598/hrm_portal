{{-- Apply for permission, or HR adding one ($employees) (side panel). --}}
@php use AppModules\TimePermissions\Services\TimePermissions; @endphp
<div class="row">
    <div class="col-sm-12">
        <x-form id="permission-form" method="POST">
            <div class="add-client bg-white rounded rc-form">
                <h4 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">{{ $employees ? __('Add Permission') : __('Apply for permission') }}</h4>
                <div class="p-20">
                    <div class="rc-form-intro">{{ __('Short time off within a working day: :v1 a month in all, in one permission or up to :v2. No salary or leave is deducted.', ['v1' => TimePermissions::length((int) $limits->max_minutes), 'v2' => $limits->max_per_month]) }}</div>
                    <div class="row">
                        @if ($employees)
                            <div class="col-12 form-group"><label data-label for="tp-user">{{ __('Employee') }}<sup>*</sup></label>
                                <select id="tp-user" name="user_id" class="form-control select-picker" data-live-search="true" data-size="8"><option value="">--</option>
                                    @foreach ($employees as $e)<option value="{{ $e->id }}">{{ $e->name }}{{ $e->employeeDetail?->employee_card_id ? ' (' . $e->employeeDetail->employee_card_id . ')' : '' }}</option>@endforeach</select></div>
                        @endif
                        <div class="col-md-4 form-group"><label data-label for="tp-date">{{ __('Date') }}<sup>*</sup></label>
                            <input type="date" id="tp-date" name="date" class="form-control f-14" value="{{ $today }}" @if (!$employees) min="{{ $today }}" @endif></div>
                        <div class="col-md-4 col-6 form-group"><label data-label for="tp-from">{{ __('From time') }}<sup>*</sup></label>
                            <input type="time" id="tp-from" name="from_time" class="form-control f-14"></div>
                        <div class="col-md-4 col-6 form-group"><label data-label for="tp-to">{{ __('To time') }}<sup>*</sup></label>
                            <input type="time" id="tp-to" name="to_time" class="form-control f-14"></div>
                    </div>
                    <div class="tp-live" aria-live="polite"><div id="tp-length"></div><div id="tp-usage"></div><div id="tp-shift"></div></div>
                    <div class="form-group mb-0"><label data-label for="tp-reason">{{ __('Reason') }}<sup>*</sup></label>
                        <textarea class="form-control f-14" id="tp-reason" name="reason" rows="3" maxlength="500"></textarea></div>
                </div>
                <x-form-actions>
                    <x-forms.button-primary id="permission-save" class="mr-3" icon="check">{{ $employees ? __('Save') : __('Send request') }}</x-forms.button-primary>
                    <x-forms.button-cancel id="permission-cancel" class="border-0">@lang('app.cancel')</x-forms.button-cancel>
                </x-form-actions>
            </div>
        </x-form>
    </div>
</div>
<style>
    .tp-live { margin: 0 0 16px; font-size: 13.5px; color: #475467; } .tp-live div:empty { display: none; } .tp-live div + div { margin-top: 3px; }
    .tp-live .tp-bad { color: #b42318; font-weight: 500; }
</style>
@include('recruitment.partials.submit-js')
<script>
    $(function () {
        var form = $('#permission-form'), most = {{ (int) $limits->max_minutes }}, forHr = @json((bool) $employees), asked = 0;
        var text = { time: @json(__('Time off')), over: @json(__('That is more than what is left this month.')) };
        if (forHr) { $('#tp-user').selectpicker(); }

        function length() {
            var a = $('#tp-from').val(), b = $('#tp-to').val(), box = $('#tp-length');
            if (!a || !b) { box.text(''); return; }
            var mins = (b.slice(0, 2) * 60 + +b.slice(3, 5)) - (a.slice(0, 2) * 60 + +a.slice(3, 5));
            if (mins < 0) { mins += 1440; }   // a night shift; the server checks
            var h = Math.floor(mins / 60), m = mins % 60, over = mins > most;
            box.text(text.time + ': ' + ((h ? h + 'h ' : '') + (m || !h ? m + 'm' : '')).trim() + (over ? '. ' + text.over : '')).toggleClass('tp-bad', over);
        }

        function usage() {
            var user = forHr ? $('#tp-user').val() : '', n = ++asked;
            if (forHr && !user) { $('#tp-usage, #tp-shift').text(''); return; }
            $.get(@json(route('my-permissions.usage')), { user_id: user, date: $('#tp-date').val() }, function (r) {
                if (n !== asked) { return; }
                $('#tp-usage').text(r.text).toggleClass('tp-bad', r.left < 1);
                most = r.left; length();
                $('#tp-shift').text(r.shift);
            });
        }

        form.on('change input', '#tp-from, #tp-to', length);
        form.on('change', '#tp-date, #tp-user', usage);
        $('#permission-save').on('click', function () { recruitSubmit('permission-form', @json(route('my-permissions.store')), 'permission-save'); });
        $('#permission-cancel').on('click', function () { recruitClose(@json($employees ? route('time-permissions.index') : route('my-permissions.index'))); });
        usage();
    });
</script>

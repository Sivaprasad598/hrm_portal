{{-- Settings > Branch Attendance > Shifts with their own working days (side panel). --}}
<div class="row">
    <div class="col-sm-12">
        <x-form id="branch-shifts-form" method="POST">
            <div class="add-client bg-white rounded rc-form">
                <h4 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">{{ __('Shifts with their own working days') }}</h4>
                <div class="p-20">
                    <div class="rc-form-intro">{{ __('A ticked shift keeps the working days set on the shift (for example a 7-day or rotational shift), whatever the branch\'s week offs say.') }}</div>
                    @foreach ($shifts as $s)
                        @php $days = array_map('intval', json_decode((string) $s->office_open_days, true) ?: []); @endphp
                        <label class="d-block mb-2 f-14"><input type="checkbox" name="own[]" value="{{ $s->id }}" @checked(!empty($s->own_week_offs))>
                            <span class="f-w-500">{{ $s->shift_name }}</span>
                            <span class="text-lightest f-13">{{ substr((string) $s->office_start_time, 0, 5) }}–{{ substr((string) $s->office_end_time, 0, 5) }} · {{ __(':v1 days a week', ['v1' => count($days)]) }}</span></label>
                    @endforeach
                </div>
                <x-form-actions>
                    <x-forms.button-primary id="branch-shifts-save" class="mr-3" icon="check">@lang('app.save')</x-forms.button-primary>
                    <x-forms.button-cancel id="branch-shifts-cancel" class="border-0">@lang('app.cancel')</x-forms.button-cancel>
                </x-form-actions>
            </div>
        </x-form>
    </div>
</div>
@include('recruitment.partials.submit-js')
<script>
    $(function () {
        $('#branch-shifts-save').on('click', function () { recruitSubmit('branch-shifts-form', @json(route('branch-attendance.shifts.save')), 'branch-shifts-save'); });
        $('#branch-shifts-cancel').on('click', function () { recruitClose(@json(route('branch-attendance.index'))); });
    });
</script>

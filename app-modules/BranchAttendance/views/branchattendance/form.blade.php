{{-- Settings > Branch Attendance > Edit (side panel). --}}
@php
    use App\Services\Attendance\BranchCalendar;
    $rule = $profile?->week_offs ?: [];
    // no week offs of its own yet: show the days the branch's shift is off, so nothing changes on Save
    if (!$rule) {
        $base = $shifts->firstWhere('id', $profile?->default_shift_id) ?: $companyShift;
        $rule = $base ? BranchCalendar::fromShift($base) : [];
    }
@endphp
<div class="row">
    <div class="col-sm-12">
        <x-form id="branch-attendance-form" method="POST">
            <div class="add-client bg-white rounded rc-form">
                <h4 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">{{ $branch->branch_name }}</h4>
                <div class="p-20">
                    <div class="row">
                        <div class="col-md-6 form-group"><label data-label for="ba-from">{{ __('These rules apply from') }}<sup>*</sup></label>
                            <input type="date" id="ba-from" name="effective_from" class="form-control f-14" value="{{ $profile?->effective_from ?: '2026-11-21' }}"></div>
                        <div class="col-md-6 form-group"><label data-label for="ba-shift">{{ __('Default shift') }}</label>
                            <select id="ba-shift" name="default_shift_id" class="form-control f-14">
                                <option value="">{{ __('Company default') }}{{ $companyShift ? ' (' . $companyShift->shift_name . ')' : '' }}</option>
                                @foreach ($shifts as $s)
                                    <option value="{{ $s->id }}" @selected((int) ($profile?->default_shift_id) === (int) $s->id)>{{ $s->shift_name }} ({{ substr((string) $s->office_start_time, 0, 5) }}–{{ substr((string) $s->office_end_time, 0, 5) }})</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="rc-form-intro">{{ __('The default shift is for people in this branch with no shift of their own. To move people to another shift, use Shift Roster > Assign.') }}</div>
                    <label class="d-block f-14 mb-0"><input type="checkbox" name="move_staff" value="1"> {{ __('Also move everyone in this branch to the default shift from today') }}</label>
                    <div class="text-lightest f-13 mb-2">{{ __('Their own shifts end the day before. Days already passed are not changed.') }}</div>

                    <h5 class="f-15 f-w-500 mt-4 mb-2">{{ __('Week offs') }}</h5>
                    <div class="table-responsive"><table class="table table-sm f-14 mb-2">
                        <tbody>
                            @foreach (BranchCalendar::WEEKDAYS as $day => $name)
                                @php
                                    $which = $rule[$day] ?? null;
                                    $mode = $which === 'all' ? 'all' : ($which ? 'some' : 'work');
                                @endphp
                                <tr data-day="{{ $day }}">
                                    <td class="f-w-500 text-nowrap" style="width: 110px">{{ __($name) }}</td>
                                    <td class="text-nowrap">
                                        <label class="mr-3 mb-0"><input type="radio" name="week[{{ $day }}]" value="work" @checked($mode === 'work')> {{ __('Working') }}</label>
                                        <label class="mr-3 mb-0"><input type="radio" name="week[{{ $day }}]" value="all" @checked($mode === 'all')> {{ __('Every week off') }}</label>
                                        <label class="mb-0"><input type="radio" name="week[{{ $day }}]" value="some" @checked($mode === 'some')> {{ __('Some weeks off') }}</label>
                                        <div class="ba-nth mt-1 {{ $mode === 'some' ? '' : 'd-none' }}">
                                            @foreach (BranchCalendar::NTH as $n => $label)
                                                <label class="mr-2 mb-0 f-13"><input type="checkbox" name="nth[{{ $day }}][]" value="{{ $n }}" @checked(is_array($which) && in_array($n, array_map('intval', $which), true))> {{ __($label) }}</label>
                                            @endforeach
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div>
                    <div class="rc-form-intro mb-0">{{ __('Some weeks off: for example the 2nd and 4th Saturday of every month.') }}</div>

                    @php $levels = ['off' => __('Off'), 'optional' => __('Optional'), 'mandatory' => __('Mandatory')]; @endphp
                    <h5 class="f-15 f-w-500 mt-4 mb-2">{{ __('Clock-in rules') }}</h5>
                    <div class="row">
                        <div class="col-md-6 form-group"><label data-label for="ba-photo">{{ __('Photo at clock-in') }}</label>
                            <select id="ba-photo" name="clock_in_photo" class="form-control f-14">
                                <option value="">{{ __('As Attendance Settings') }} ({{ $levels[$settings->clock_in_photo ?? 'off'] ?? '' }})</option>
                                @foreach ($levels as $k => $l)<option value="{{ $k }}" @selected(($profile?->clock_in_photo) === $k)>{{ $l }}</option>@endforeach
                            </select></div>
                        <div class="col-md-6 form-group"><label data-label for="ba-location">{{ __('Location at clock-in') }}</label>
                            <select id="ba-location" name="clock_in_location" class="form-control f-14">
                                <option value="">{{ __('As Attendance Settings') }} ({{ $levels[$settings->clock_in_location ?? 'off'] ?? '' }})</option>
                                @foreach ($levels as $k => $l)<option value="{{ $k }}" @selected(($profile?->clock_in_location) === $k)>{{ $l }}</option>@endforeach
                            </select></div>
                        <div class="col-md-6 form-group"><label data-label for="ba-radius-check">{{ __('Must be near the office') }}</label>
                            <select id="ba-radius-check" name="radius_check" class="form-control f-14">
                                <option value="">{{ __('As Attendance Settings') }} ({{ ($settings->radius_check ?? 'no') === 'yes' ? __('Yes') : __('No') }})</option>
                                <option value="yes" @selected(($profile?->radius_check) === 'yes')>{{ __('Yes') }}</option>
                                <option value="no" @selected(($profile?->radius_check) === 'no')>{{ __('No') }}</option>
                            </select></div>
                        <div class="col-md-6 form-group"><label data-label for="ba-radius">{{ __('Distance allowed (metres)') }}</label>
                            <input type="number" min="10" max="100000" id="ba-radius" name="radius" class="form-control f-14" value="{{ $profile?->radius }}" placeholder="{{ $settings->radius ?? '' }}"></div>
                        <div class="col-md-12 form-group"><label data-label for="ba-office">{{ __('Branch office') }}</label>
                            <select id="ba-office" name="company_address_id" class="form-control f-14">
                                <option value="">{{ __("Each person's own office") }}</option>
                                @foreach ($offices as $o)<option value="{{ $o->id }}" @selected((int) ($profile?->company_address_id) === (int) $o->id)>{{ trim((string) $o->location) !== '' ? $o->location : $o->address }}{{ $o->latitude === null ? ' — ' . __('no map point') : '' }}</option>@endforeach
                            </select></div>
                    </div>
                    <div class="rc-form-intro mb-0">{{ __('Distance is measured from the branch office. Offices and their map points are added in Settings > Business Address.') }}</div>

                    <h5 class="f-15 f-w-500 mt-4 mb-2">{{ __('Leave in probation') }}</h5>
                    <div class="row">
                        <div class="col-md-6 form-group"><label data-label for="ba-probation-sick">{{ __('Sick leave in probation (days a month)') }}</label>
                            <input type="number" min="0" max="31" step="0.5" id="ba-probation-sick" name="probation_sick_days" class="form-control f-14"
                                value="{{ isset($profile->probation_sick_days) && $profile->probation_sick_days !== null ? rtrim(rtrim((string) $profile->probation_sick_days, '0'), '.') ?: '0' : '' }}" placeholder="{{ __('No limit') }}"></div>
                    </div>
                    <div class="rc-form-intro mb-0">{{ __('0.5 = only one half day of Sick leave a month (21st to 20th) while in probation. Empty = no limit.') }}</div>
                </div>
                <x-form-actions>
                    <x-forms.button-primary id="branch-attendance-save" class="mr-3" icon="check">@lang('app.save')</x-forms.button-primary>
                    <x-forms.button-cancel id="branch-attendance-cancel" class="border-0">@lang('app.cancel')</x-forms.button-cancel>
                </x-form-actions>
            </div>
        </x-form>
    </div>
</div>
@include('recruitment.partials.submit-js')
<script>
    $(function () {
        $('#branch-attendance-form').on('change', 'input[type=radio]', function () {
            $(this).closest('tr').find('.ba-nth').toggleClass('d-none', this.value !== 'some');
        });
        $('#branch-attendance-save').on('click', function () { recruitSubmit('branch-attendance-form', @json(route('branch-attendance.update', $branch->id)), 'branch-attendance-save'); });
        $('#branch-attendance-cancel').on('click', function () { recruitClose(@json(route('branch-attendance.index'))); });
    });
</script>

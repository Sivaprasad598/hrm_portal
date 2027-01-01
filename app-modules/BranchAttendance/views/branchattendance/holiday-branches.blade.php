{{-- Holidays > Add / Edit: which branches the holiday is for (none ticked = every branch). Saved by the
     BranchAttendance module (Holiday::saving), $holiday is the holiday being edited, or null when adding. --}}
@php
    $branchList = \Illuminate\Support\Facades\DB::table('branches')->where('company_id', company()->id)->where('status', 1)->orderBy('branch_name')->get(['id', 'branch_name']);
    $picked = isset($holiday) && $holiday ? array_map('strval', json_decode((string) ($holiday->branch_id_json ?? ''), true) ?: []) : [];
@endphp
@if ($branchList->isNotEmpty() && \App\Services\Attendance\BranchCalendar::holidaysHaveBranches())
    <input type="hidden" name="branch_form" value="1">
    <x-forms.label class="my-3" fieldId="holiday_branches" :fieldLabel="__('Branches')"></x-forms.label>
    <x-forms.input-group>
        <select class="form-control select-picker" name="branch_ids[]" id="holiday_branches" data-live-search="true" multiple title="{{ __('Every branch') }}">
            @foreach ($branchList as $b)
                <option value="{{ $b->id }}" @selected(in_array((string) $b->id, $picked, true))>{{ $b->branch_name }}</option>
            @endforeach
        </select>
    </x-forms.input-group>
    <script>
        $(function () { $('#holiday_branches').selectpicker({ actionsBox: true, multipleSeparator: ', ' }); });
    </script>
@endif

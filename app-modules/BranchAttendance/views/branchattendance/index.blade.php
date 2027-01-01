@extends('layouts.app')

{{-- Settings > Branch Attendance (BranchAttendanceController). --}}
@section('content')
@include('crm::partials.styles')
<div class="w-100 d-flex">
    <x-setting-sidebar :activeMenu="$activeSettingMenu" />

    <x-setting-card>
        <x-slot name="header">
            <div class="s-b-n-header" id="tabs">
                <h2 class="mb-0 p-20 f-21 font-weight-normal text-capitalize border-bottom-grey">{{ __('Branch Attendance') }}</h2>
            </div>
        </x-slot>

        <div class="col-lg-12 col-md-12 ntfcn-tab-content-left w-100 p-4" data-swap-links>
            <p class="f-14 text-dark-grey mb-3">
                {{ __('Each branch can have its own default shift and week offs from a date. A person with a shift of their own keeps its timings; the week offs come from their branch.') }}
                {{ __('Holidays for some branches only are set on the holiday itself (Holidays > Add or Edit > Branches).') }}
            </p>

            <div class="mb-3">
                <a href="{{ route('branch-attendance.shifts') }}" class="btn btn-secondary rounded f-14 openRightModal"><i class="fa fa-cog mr-1"></i>{{ __('Shifts with their own working days') }}</a>
                <a href="{{ route('branch-attendance.hr') }}" class="btn btn-secondary rounded f-14 openRightModal"><i class="fa fa-user-shield mr-1"></i>{{ __('HR branch access') }}</a>
                <a href="{{ route('holidays.index') }}" class="btn btn-secondary rounded f-14"><i class="fa fa-calendar mr-1"></i>{{ __('Holidays') }}</a>
            </div>

            @if ($noBranch)
                <div class="alert alert-warning f-13">{{ __(':v1 active employees have no branch: the company rules apply to them. Set their branch on the employee page.', ['v1' => $noBranch]) }}</div>
            @endif

            <div class="crm-card rc-list-card">
                <div class="table-responsive"><table class="crm-table">
                    <thead><tr>
                        <th>{{ __('Branch') }}</th><th>{{ __('Staff') }}</th><th>{{ __('From') }}</th><th>{{ __('Default shift') }}</th>
                        <th>{{ __('Week offs') }}</th><th>{{ __('Clock-in rules') }}</th><th>{{ __('Holidays :v1', ['v1' => $year]) }}</th><th></th>
                    </tr></thead>
                    <tbody>
                        @forelse ($rows as $r)
                            <tr>
                                <td class="f-w-500"><a href="{{ route('branch-attendance.edit', $r->id) }}" class="openRightModal text-dark">{{ $r->name }}</a></td>
                                <td>{{ $r->staff }}</td>
                                <td class="text-nowrap">{{ $r->from ? \Carbon\Carbon::parse($r->from)->translatedFormat(company()->date_format) : '--' }}</td>
                                <td>
                                    @if ($r->shift)
                                        {{ $r->shift->shift_name }}
                                        <div class="crm-muted">{{ substr((string) $r->shift->office_start_time, 0, 5) }}–{{ substr((string) $r->shift->office_end_time, 0, 5) }}@unless ($r->shift_is_own) · {{ __('company default') }}@endunless</div>
                                    @else
                                        --
                                    @endif
                                </td>
                                <td>{{ $r->week }}@unless ($r->week_set)<div class="crm-muted">{{ __('the shift\'s own working days') }}</div>@endunless</td>
                                <td>{{ $r->clock }}</td>
                                <td>{{ $r->holidays }}@if ($r->only_here)<div class="crm-muted">{{ __(':v1 for some branches only', ['v1' => $r->only_here]) }}</div>@endif</td>
                                <td class="text-right"><a href="{{ route('branch-attendance.edit', $r->id) }}" class="btn btn-secondary btn-sm openRightModal" data-no-bar>{{ __('Edit') }}</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="8"><x-cards.no-record icon="building" message="{{ __('No branches yet. Add them under Settings > Business Address or the employee form.') }}" /></td></tr>
                        @endforelse
                    </tbody>
                </table></div>
            </div>

            <p class="f-13 text-lightest mt-3 mb-0">
                {{ __('Shifts with their own working days:') }} {{ $ownWeekShifts ? implode(', ', $ownWeekShifts) : __('none') }}.
                {{ __('A day HR puts on the roster by hand keeps that shift\'s own working days.') }}
            </p>
        </div>
    </x-setting-card>
</div>
@endsection

{{-- The attendance grid for a salary month (AttendanceController::cycleData):
     the pay cycle day by day, each cell what payroll counted the day as. --}}
@php
    $fmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.');
    $time = fn ($v) => $v ? substr($v, 11, 5) : '—';
    // permissions (short time off), approved or pending (app-modules/TimePermissions)
    $permissionDays = \AppModules\TimePermissions\Services\TimePermissions::between(collect($cycleRows)->pluck('employee.id')->all(), $cycleDates->first()->toDateString(), $cycleDates->last()->toDateString());
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-center mb-2">
    <p class="f-13 text-dark-grey mb-1">
        Salary month <strong>{{ \Carbon\Carbon::create($year, $month, 1)->format('F Y') }}</strong>:
        {{ $cycle->start->format('d M Y') }} – {{ $cycle->end->format('d M Y') }} ({{ $cycleDates->count() }} days), counted exactly as payroll counts it.
    </p>
    <div class="f-11 text-dark-grey mb-1">
        {{-- The same coloured dots as the calendar month (theme.css .att-dot / td.att-day). --}}
        @foreach (['present' => 'present', 'half_day' => 'half', 'week_off' => 'dayoff', 'holiday' => 'holiday', 'paid_leave' => 'leave', 'lop_leave' => 'lop', 'absent' => 'absent', 'not_employed' => 'none'] as $key => $dot)
            <span class="mr-3 text-nowrap"><span class="att-dot att-dot--{{ $dot }} mr-1"></span>{{ $statusMeta[$key][0] }}</span>
        @endforeach
        <span class="mr-3 text-nowrap"><span class="mr-1" style="display: inline-block; width: 12px; height: 12px; border-radius: 3px; vertical-align: middle; background: #0f766e"></span>{{ __('Permission') }}</span>
        {{-- where the day's attendance came from (AttendanceSource): the small letter on a day --}}
        <div class="mt-1">
            <span class="mr-2 text-lightest">{{ __('Source:') }}</span>
            @foreach ($sourceMeta ?? [] as $key => [$label, $icon, $colour, $letter])
                <span class="mr-3 text-nowrap"><span class="cycle-src" style="color: {{ $colour }}">{{ $letter }}</span> {{ $label }}</span>
            @endforeach
        </div>
    </div>
</div>

{{-- Its own scroll box, under the page's filter bar: the dates stay on top and the
     names on the left, and neither can paint over the filters. --}}
<div class="cycle-wrap">
    <table class="table table-bordered table-sm mb-0 f-12 cycle-grid" style="overflow: visible !important">
        <thead class="thead-light">
            <tr>
                <th class="cycle-name">@lang('app.employee')</th>
                @foreach ($cycleDates as $date)
                    <th class="text-center px-1 {{ $date->day === 1 ? 'cycle-month-start' : '' }}">
                        {{ $date->day }}<br><span class="f-10 text-lightest">{{ $date->format('D')[0] }}{{ $date->day === 1 ? ' ' . $date->format('M') : '' }}</span>
                    </th>
                @endforeach
                <th class="text-right" title="{{ __('Days paid (Days Present on the payslip)') }}">{{ __('Paid') }}</th>
                <th class="text-right" title="{{ __('Days counted so far (Working Days on the payslip)') }}">{{ __('Days') }}</th>
                <th class="text-right">LOP</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($cycleRows as $row)
                @php
                    $employee = $row['employee'];
                    $count = $row['count'];
                    $lop = max(0, $count['working_days'] - $count['days_present']);
                @endphp
                <tr>
                    <td class="cycle-name text-nowrap">
                        @if ($canOpenPayrollView)
                            <a href="{{ route('payroll.attendance', ['userId' => $employee->id, 'month' => $month, 'year' => $year]) }}"
                               class="openRightModal text-darkest-grey" title="{{ __('Day by day, as payroll counts it') }}">{{ $employee->name }}</a>
                        @else
                            {{ $employee->name }}
                        @endif
                        <div class="f-10 text-lightest">{{ $employee->employee_id }}{{ $employee->designation_name ? ' · ' . $employee->designation_name : '' }}</div>
                    </td>
                    @foreach ($count['days'] as $day)
                        @php
                            [$label, $colour, $icon] = $statusMeta[$day['status']] ?? [$day['status'], 'light', 'fa-circle'];
                            $tip = \Carbon\Carbon::parse($day['date'])->format('D d M') . ': ' . $label
                                . (!empty($day['note']) ? ' — ' . $day['note'] : '')
                                . ($day['first_in'] ? ' · in ' . $time($day['first_in']) . ', out ' . $time($day['last_out']) : '')
                                . ($day['status'] !== 'upcoming' ? ' · paid ' . $fmt($day['paid']) : '');
                        @endphp
                        @php
                            $attendanceId = $attendanceIds[$employee->id][$day['date']] ?? null;
                            $sourceKeys = array_keys($daySources[$employee->id][$day['date']] ?? []);
                            $dayPermissions = $permissionDays[$employee->id][$day['date']] ?? [];
                            foreach ($dayPermissions as $dp) {
                                $tip .= ' · ' . __('Permission') . ' ' . \AppModules\TimePermissions\Services\TimePermissions::hours($dp) . ($dp->status === 'pending' ? ' (' . __('Pending') . ')' : '');
                            }
                            $tip .= $sourceKeys ? ' · ' . implode(' + ', array_map(fn ($k) => $sourceMeta[$k][0] ?? $k, $sourceKeys)) : '';
                        @endphp
                        <td class="text-center px-1 att-day {{ substr($day['date'], 8, 2) === '01' ? 'cycle-month-start' : '' }}" title="{{ $tip }}{{ $day['status'] !== 'upcoming' ? ' · click for details' : '' }}">
                            @if ($dayPermissions)<div class="mb-1"><span class="tp-mark" style="display: inline-block; width: 12px; height: 12px; border-radius: 3px; vertical-align: middle; background: {{ collect($dayPermissions)->contains('status', 'approved') ? '#0f766e' : '#b54708' }}"></span></div>@endif
                            @if ($day['status'] !== 'upcoming')
                                {{-- Details first: the attendance popup (edit / delete inside), or the day as counted. --}}
                                <a href="javascript:;" class="cycle-cell d-block {{ $attendanceId ? 'view-attendance' : 'cycle-day' }}"
                                   @if ($attendanceId) data-attendance-id="{{ $attendanceId }}" @else data-user-id="{{ $employee->id }}" data-date="{{ $day['date'] }}" @endif>
                                    <i class="fa {{ $icon }} text-{{ $colour === 'light' ? 'lightest' : $colour }}"></i>
                                    @foreach ($sourceKeys as $k)
                                        <span class="cycle-src" style="color: {{ $sourceMeta[$k][2] ?? '#667085' }}">{{ $sourceMeta[$k][3] ?? '?' }}</span>
                                    @endforeach
                                </a>
                            @endif
                        </td>
                    @endforeach
                    <td class="text-right font-weight-bold text-success">{{ $fmt($count['days_present']) }}</td>
                    <td class="text-right">{{ $count['working_days'] }}</td>
                    <td class="text-right {{ $lop > 0 ? 'text-red font-weight-bold' : 'text-lightest' }}">{{ $fmt($lop) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="{{ $cycleDates->count() + 4 }}" class="text-center text-lightest py-4">{{ __('No employees for these filters.') }}</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
@include('attendances.ajax.pager')

<style>
    .cycle-wrap { position: relative; z-index: 0; overflow: auto; max-height: calc(100vh - 300px); min-height: 300px; }
    .cycle-grid { border-collapse: separate; border-spacing: 0; }
    .cycle-grid thead th { position: sticky; top: 0; z-index: 2; background: #f1f1f3; }
    .cycle-grid .cycle-name { position: sticky; left: 0; background: #fff; z-index: 1; min-width: 170px; }
    .cycle-grid thead .cycle-name { z-index: 3; background: #f1f1f3; }
    .cycle-grid tbody tr:hover > td { background: #f6f7f9; }
    .cycle-grid .cycle-cell { cursor: pointer; border-radius: 4px; }
    .cycle-grid .cycle-cell:hover { background: #e7ebf0; }
    .cycle-grid .cycle-month-start { border-left: 2px solid #99a5b5 !important; }
    .cycle-grid td, .cycle-grid th { vertical-align: middle; }
    .cycle-src { display: block; font-size: 9px; font-weight: 700; line-height: 1; margin-top: 1px; }
    .f-11 > div > span > .cycle-src { display: inline; font-size: 11px; }
</style>

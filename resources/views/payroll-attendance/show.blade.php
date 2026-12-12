{{-- One employee's attendance for one salary period, as payroll counted it
     (PayrollAttendanceController). Used in the side panel and as a page. --}}
@php
    $b = $count['breakdown'];
    $fmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.');
    $hours = fn ($s) => $s > 0 ? sprintf('%dh %02dm', intdiv($s, 3600), intdiv($s % 3600, 60)) : '—';
    $running = $count['working_days'] < $daysInCycle;
    $tiles = [
        ['Days in period', $daysInCycle, 'text-dark-grey', $cycle->start->format('d M') . ' – ' . $cycle->end->format('d M')],
        ['Counted so far', $count['working_days'], 'text-dark-grey', $running ? 'the period is still running' : 'the whole period'],
        ['Worked', $fmt($b['worked']), 'text-success', 'present days, a half day counts ½'],
        ['Week offs + holidays', $fmt($b['week_off'] + $b['holiday']), 'text-dark-grey', 'paid'],
        ['Paid leave', $fmt($b['paid_leave']), 'text-primary', 'approved, paid'],
        ['Unpaid leave + absent', $fmt($b['lop_leave'] + $b['absent']), 'text-red', 'not paid'],
        ['Days paid', $fmt($count['days_present']), 'text-success', 'Days Present on the payslip'],
        ['LOP days', $fmt($lopDays), $lopDays > 0 ? 'text-red' : 'text-dark-grey', 'counted − paid'],
    ];
    // Working Hours & OT: lates and overtime, when the rules apply.
    $basis = $count['basis'] ?? 'standard';
    $otHours = ($b['ot_weekday_hours'] ?? 0) + ($b['ot_weekend_hours'] ?? 0) + ($b['ot_holiday_hours'] ?? 0);
    if ($basis === 'rules') {
        $tiles[] = ['Lates', ($b['late_marks'] ?? 0) . (($b['late_half_days'] ?? 0) ? ' + ' . $b['late_half_days'] . ' after ½-day mark' : ''),
            ($b['late_marks'] ?? 0) ? 'text-warning' : 'text-dark-grey',
            ($b['late_deduction'] ?? 0) > 0 ? '− ' . $fmt($b['late_deduction']) . ' day deducted' : 'no deduction'];
        $tiles[] = ['Overtime', $fmt($otHours) . 'h', $otHours > 0 ? 'text-primary' : 'text-dark-grey',
            'weekday ' . $fmt($b['ot_weekday_hours'] ?? 0) . ' · week-off ' . $fmt($b['ot_weekend_hours'] ?? 0) . ' · holiday ' . $fmt($b['ot_holiday_hours'] ?? 0)];
    }
    $rules = \App\Services\Attendance\WorkRules::forCompany(company()?->id);
    $periodUrl = fn ($p) => route('payroll.attendance', ['userId' => $employee->id, 'month' => $p->month, 'year' => $p->year]);
    // As a page (payroll-attendance.page): the standard layout - a header card, stat
    // cards and the table in its own card. In the side panel: the compact version.
    $asPage = $asPage ?? false;
    $btn = $asPage ? 'btn-secondary rounded f-14' : 'btn btn-sm btn-outline-secondary';
@endphp

<div class="payroll-attendance {{ $asPage ? 'pa-page' : '' }}">
    <div class="{{ $asPage ? 'card bg-white border-0 b-shadow-4 mb-3' : '' }}">
    <div class="d-flex flex-wrap justify-content-between align-items-start {{ $asPage ? 'card-body p-3' : 'mb-3' }}">
        <div>
            <h4 class="f-18 mb-1">{{ $employee->name }}
                <span class="f-13 text-lightest">{{ $employee->employee_id }}{{ $employee->designation ? ' · ' . $employee->designation : '' }}{{ $employee->department ? ' · ' . $employee->department : '' }}</span>
            </h4>
            <p class="f-13 text-dark-grey mb-0">
                Salary period <strong>{{ $cycle->start->format('d M Y') }} – {{ $cycle->end->format('d M Y') }}</strong>
                ({{ \Carbon\Carbon::create($year, $month, 1)->format('F Y') }} {{ __('payroll') }}, {{ $daysInCycle }} {{ __('days') }})
            </p>
        </div>
        <div class="d-flex flex-wrap align-items-center mt-2 mt-md-0">
            <a href="{{ $periodUrl($previousPeriod) }}" class="{{ $btn }} mr-1 pa-step" title="{{ __('Previous salary period') }}">
                <i class="fa fa-chevron-left"></i> {{ \Carbon\Carbon::create($previousPeriod->year, $previousPeriod->month, 1)->format('M Y') }}
            </a>
            <a href="{{ $periodUrl($nextPeriod) }}" class="{{ $btn }} mr-2 pa-step" title="{{ __('Next salary period') }}">
                {{ \Carbon\Carbon::create($nextPeriod->year, $nextPeriod->month, 1)->format('M Y') }} <i class="fa fa-chevron-right"></i>
            </a>
            <a href="{{ route('attendances.index', ['period' => 'cycle', 'month' => $month, 'year' => $year, 'employee' => $employee->id]) }}"
               class="{{ $asPage ? 'btn-secondary rounded f-14' : 'btn btn-sm btn-outline-primary' }}" target="_blank">
                <i class="fa fa-calendar-alt mr-1"></i> Attendance grid
            </a>
        </div>
    </div>
    </div>

    @if ($basis === 'exempt')
        <div class="alert alert-secondary f-13 py-2"><i class="fa fa-user-tie mr-1"></i>
            <strong>{{ __('Salary not based on attendance:') }}</strong> every working day is paid; only leave applied for changes a day (unpaid leave deducts).</div>
    @elseif ($basis === 'hours_off')
        <div class="alert alert-secondary f-13 py-2"><i class="fa fa-building mr-1"></i>
            <strong>{{ $employee->department }}</strong> does not consider attendance hours: any punch on a working day is a full day; no punch and no leave is absent.</div>
    @elseif ($basis === 'rules' && $rules)
        <div class="{{ $asPage ? 'alert alert-info f-13 d-flex align-items-start' : 'f-12 text-dark-grey mb-2' }}">
            <i class="fa fa-info-circle mr-{{ $asPage ? '2 mt-1' : '1' }}"></i><div>
            Counted {{ $rules->withinShiftOnly() ? 'within the shift timings' : 'from first to last punch' }};
            a full day is the shift's length less its breaks (only the part of a break inside the time in office is taken off),
            grace {{ $rules->s->wh_grace_minutes }} min. After the half-day mark a day is a half day; every
            {{ \Illuminate\Support\Facades\DB::table('attendance_settings')->value('half_day_late_threshold') ?? 3 }} {{ __('lates cost a deduction.') }}
        </div></div>
    @endif

    @if ($running)
        <div class="alert alert-warning f-13 py-2">
            {{ __('The period runs until') }} {{ $cycle->end->format('d M Y') }}: {{ $count['working_days'] }} of {{ $daysInCycle }} {{ __('days are counted so far') }},
            {{ __('and the rest are counted as they happen.') }}
        </div>
    @endif

    @if ($payslip)
        <div class="alert alert-info f-13 py-2">
            Payslip <strong>{{ $payslip->payslip_number }}</strong> ({{ $payslip->approval_status }}) was issued for this period with
            {{ $fmt($payslip->working_days) }} {{ __('working days') }}, {{ $fmt($payslip->days_present) }} {{ __('paid and') }} {{ $fmt($payslip->lop_days) }} {{ __('LOP.') }}
            @if (abs((float) $payslip->days_present - $count['days_present']) >= 0.5 || (int) $payslip->working_days !== $count['working_days'])
                <span class="text-red">{{ __('Attendance now gives :v1 counted and :v2 paid — it has changed since.', ['v1' => $count['working_days'], 'v2' => $fmt($count['days_present'])]) }}</span>
            @endif
        </div>
    @endif

    <div class="row">
        @foreach ($tiles as [$label, $value, $class, $sub])
            <div class="col-lg-3 col-md-4 col-6 mb-{{ $asPage ? '3' : '2' }}">
                @if ($asPage)
                    <div class="card bg-white border-0 b-shadow-4 h-100">
                        <div class="card-body p-3">
                            <p class="mb-1 f-12 text-lightest text-uppercase">{{ $label }}</p>
                            <h4 class="mb-0 f-21 {{ $class }}">{{ $value }}</h4>
                            <p class="mb-0 f-11 text-lightest">{{ $sub }}</p>
                        </div>
                    </div>
                @else
                    <div class="border rounded p-2 h-100 bg-white">
                        <div class="f-11 text-lightest text-uppercase">{{ $label }}</div>
                        <div class="f-18 font-weight-bold {{ $class }}">{{ $value }}</div>
                        <div class="f-11 text-lightest">{{ $sub }}</div>
                    </div>
                @endif
            </div>
        @endforeach
    </div>

    <div class="{{ $asPage ? 'card bg-white border-0 b-shadow-4 mb-3' : '' }}">
    @if ($asPage)
        <div class="card-header bg-white border-bottom p-3">
            <h6 class="mb-0 f-14">{{ __('Day by day') }}</h6>
            <p class="mb-0 f-12 text-lightest">{{ __('How each day of :v1 – :v2 was counted for pay.', ['v1' => $cycle->start->format('d M'), 'v2' => $cycle->end->format('d M Y')]) }}</p>
        </div>
    @endif
    <div class="table-responsive {{ $asPage ? '' : 'mt-2' }}">
        <table class="table {{ $asPage ? '' : 'table-sm' }} table-hover mb-0 f-13">
            <thead class="thead-light">
                <tr>
                    <th>{{ __('Date') }}</th>
                    <th>{{ __('Shift') }}</th>
                    <th>{{ __('First in') }}</th>
                    <th>{{ __('Last out') }}</th>
                    <th>{{ __('Hours') }}</th>
                    <th>{{ __('Counted as') }}</th>
                    <th class="text-right">{{ __('Paid') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($count['days'] as $day)
                    @php
                        [$label, $colour, $icon] = $statusMeta[$day['status']] ?? [$day['status'], 'light', 'fa-circle'];
                        $date = \Carbon\Carbon::parse($day['date']);
                        $timeOf = fn ($v) => $v ? (substr($v, 0, 10) === $day['date'] ? substr($v, 11) : \Carbon\Carbon::parse($v)->format('d M H:i')) : '—';
                    @endphp
                    <tr class="{{ $date->day === 1 ? 'border-top-dark' : '' }} {{ $day['status'] === 'upcoming' ? 'text-lightest' : '' }}">
                        <td class="text-nowrap">{{ $date->format('D, d M') }}</td>
                        <td class="text-nowrap">{{ $day['shift'] ?? '—' }} <span class="text-lightest f-11">{{ $day['shift_hours'] }}</span></td>
                        <td>{{ $timeOf($day['first_in']) }}</td>
                        <td>{{ $timeOf($day['last_out']) }}</td>
                        <td>{{ isset($day['worked_minutes']) ? $hours($day['worked_minutes'] * 60) : $hours($day['seconds']) }}</td>
                        <td>
                            <span class="badge badge-{{ $colour }} f-11"><i class="fa {{ $icon }} mr-1"></i>{{ $label }}</span>
                            @if (!empty($day['note']))<span class="f-11 text-lightest ml-1">{{ $day['note'] }}</span>@endif
                            @if (!empty($day['late']))<span class="badge badge-warning f-10 ml-1">{{ $day['late'] === 'late' ? 'Late' : 'Late: after half-day mark' }}</span>@endif
                            @if (!empty($day['ot_minutes']))<span class="badge badge-primary f-10 ml-1">OT {{ $hours($day['ot_minutes'] * 60) }}</span>@endif
                            @if (($day['leave_paid'] ?? 0) > 0 && $day['status'] !== 'paid_leave')<span class="f-11 text-primary ml-1">{{ __('+ :v1 paid leave', ['v1' => $fmt($day['leave_paid'])]) }}</span>@endif
                            @if (($day['leave_unpaid'] ?? 0) > 0 && $day['status'] !== 'lop_leave')<span class="f-11 text-red ml-1">{{ __('+ :v1 unpaid leave', ['v1' => $fmt($day['leave_unpaid'])]) }}</span>@endif
                        </td>
                        <td class="text-right {{ $day['paid'] < 1 && $day['status'] !== 'upcoming' ? 'text-red font-weight-bold' : '' }}">
                            {{ $day['status'] === 'upcoming' ? '' : $fmt($day['paid']) }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr class="font-weight-bold">
                    <td colspan="6" class="text-right">{{ __('Days paid / counted') }}</td>
                    <td class="text-right">{{ $fmt($count['days_present']) }} / {{ $count['working_days'] }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
    <p class="f-11 text-lightest mb-0 {{ $asPage ? 'px-3 py-2 border-top' : 'mt-2' }}">
        A day is worked in full or as a half day by the time between the first and last punch, against the shift's own thresholds.
        Week offs follow the employee's shift; holidays, approved paid leave and week offs are paid; absence and unpaid leave are LOP.
    </p>
    </div>
</div>

<script>
    // Inside the side panel the period arrows reload the panel rather than leaving the page.
    $(function () {
        if (!$('#right-modal-content .payroll-attendance').length) { return; }

        $('#right-modal-content').off('click', '.pa-step').on('click', '.pa-step', function (e) {
            e.preventDefault();
            $.easyAjax({ url: this.href, type: 'GET', blockUI: true, container: '#right-modal-content',
                success: function (r) { if (r.status === 'success') { $('#right-modal-content').html(r.html); $(RIGHT_MODAL_TITLE).html(r.title); } } });
        });
    });
</script>

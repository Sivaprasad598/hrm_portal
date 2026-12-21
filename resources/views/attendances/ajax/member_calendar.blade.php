{{-- Attendance by Member: the month as a calendar (AttendanceController::employeeData).
     Each day is what payroll counts it as; a day with punches opens its attendance,
     any other past day opens how it was counted (with "Mark attendance"). --}}
@php
    $tone = [
        'present' => 'ok', 'half_day' => 'half', 'half_day_leave' => 'half', 'half_leave' => 'leave',
        'week_off' => 'off', 'holiday' => 'holiday', 'paid_leave' => 'leave', 'lop_leave' => 'lop',
        'absent' => 'lop', 'not_employed' => 'none', 'upcoming' => 'none', 'in_progress' => 'in_progress',
    ];
    $hm = function (int $seconds) {
        return $seconds > 0 ? intdiv($seconds, 3600) . 'h ' . str_pad((string) intdiv($seconds % 3600, 60), 2, '0', STR_PAD_LEFT) . 'm' : null;
    };
    $leading = $start->dayOfWeekIso - 1;   // Monday first
    // The shift of each day, holidays and leave to come (app-modules/Shifts); one's own coming days open a shift request
    $shiftDays = \AppModules\Shifts\Services\ShiftMonth::build((int) $userId, $start->format('Y-m'))['days'];
    $mayAsk = (int) $userId === (int) user()->id && \AppModules\Shifts\Services\ShiftSettings::employeesMayAsk();
    $shiftToday = \App\Services\Attendance\ShiftView::day((int) $userId, $today);
    // Permissions (short time off), pending or approved (app-modules/TimePermissions)
    $permissionDays = \AppModules\TimePermissions\Services\TimePermissions::between([(int) $userId], $start->toDateString(), $start->copy()->endOfMonth()->toDateString())[(int) $userId] ?? [];
    $clock = fn ($t) => \Carbon\Carbon::parse($t)->translatedFormat(company()->time_format);
@endphp

<div class="mc-shiftbar">
    <div><span class="text-lightest">{{ __('Shift today') }}:</span>
        @if (!$shiftToday)<b>{{ __('No shift assigned') }}</b>@elseif ($shiftToday['off'])<b>{{ __('Week off') }}</b>@else<b>{{ $shiftToday['name'] }}</b> · {{ $shiftToday['hours'] }}@endif</div>
    <div class="d-flex flex-wrap" style="gap: 8px">
        @if ((int) $userId === (int) user()->id)<a href="{{ route('my-permissions.create') }}" class="btn btn-secondary rounded f-14 openRightModal"><i class="fa fa-user-clock mr-1"></i>{{ __('Apply for permission') }}</a>@endif
        @if ($mayAsk)<a href="{{ route('my-shifts.create') }}" class="btn btn-primary rounded f-14 openRightModal"><i class="fa fa-exchange-alt mr-1"></i>{{ __('Request shift change') }}</a>@endif
    </div>
</div>

<div class="mc-legend">
    @foreach (['present', 'half_day', 'paid_leave', 'lop_leave', 'absent', 'week_off', 'holiday'] as $key)
        <span><i class="mc-dot mc-{{ $tone[$key] }}"></i>{{ __($statusMeta[$key][0]) }}</span>
    @endforeach
    <span><i class="mc-dot mc-late"></i>{{ __('Late') }}</span>
    <span><i class="fa fa-user-clock" style="color: #0f766e"></i>{{ __('Permission') }}</span>
    @if ($lop > 0)
        <span class="ml-auto text-red f-w-500">{{ __('LOP so far: :v1 day(s)', ['v1' => rtrim(rtrim(number_format($lop, 1), '0'), '.')]) }}</span>
    @endif
</div>

<div class="mc-grid">
    @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday)
        <div class="mc-head">{{ $weekday }}</div>
    @endforeach

    @for ($i = 0; $i < $leading; $i++)
        <div class="mc-blank"></div>
    @endfor

    @foreach ($days as $date => $day)
        @php
            $status = $day['status'];
            [$label] = $statusMeta[$status] ?? [ucfirst(str_replace('_', ' ', $status))];
            $label = __($label);
            $isToday = $date === $today;
            // Today with a punch but not a full day yet: still going while
            // clocked in; once clocked out, say so (it is counted at day end).
            if ($isToday && $day['first_in'] && in_array($status, ['absent', 'half_day'], true)) {
                $status = ($openNow ?? false) ? 'in_progress' : 'clocked_out';
                $label = ($openNow ?? false) ? __('In progress') : __('Clocked out');
            }
            $sd = $shiftDays[$date] ?? ['shift' => null, 'holiday' => null, 'leaves' => [], 'asked' => null];
            $shift = $sd['shift'];
            $onShift = $shift && !$shift['off'];
            $coming = $status === 'upcoming';
            if ($coming) {
                $label = $sd['holiday'] ?: ($shift && $shift['off'] ? __('Week off') : '');
            }
            $ask = $mayAsk && $coming && $onShift && !$sd['holiday'];
            $colour = $coming && ($sd['holiday'] || ($shift && $shift['off'])) ? ($sd['holiday'] ? 'holiday' : 'off') : ($tone[$status] ?? 'ok');
            $attendanceId = $attendanceIds[$date] ?? null;
            $opens = $status !== 'upcoming';
            $dayLeaves = $sd['leaves'];
            $dayPermissions = $permissionDays[$date] ?? [];
            $permissionText = implode(', ', array_map(fn ($p) => __('Permission') . ' ' . \AppModules\TimePermissions\Services\TimePermissions::hours($p) . ($p->status === 'pending' ? ' · ' . __('Pending') : ''), $dayPermissions));
            $worked = $hm((int) ($day['worked_minutes'] ?? 0) * 60 ?: (int) $day['seconds']);
        @endphp
        <a href="{{ $ask ? route('my-shifts.create', ['date' => $date]) : 'javascript:;' }}"
           class="mc-day mc-{{ $colour }} {{ $isToday ? 'mc-today' : '' }} {{ $opens ? ($attendanceId ? 'view-attendance' : 'cycle-day') : ($ask ? 'openRightModal' : 'mc-static') }}"
           @if ($attendanceId) data-attendance-id="{{ $attendanceId }}" @elseif ($opens) data-user-id="{{ $userId }}" data-date="{{ $date }}" @endif
           title="{{ \Carbon\Carbon::parse($date)->format('D d M') }}: {{ $label }}{{ $onShift ? ' (' . $shift['name'] . ', ' . $shift['hours'] . ')' : '' }}{{ !empty($day['note']) ? ' - ' . $day['note'] : '' }}{{ $permissionText ? ' - ' . $permissionText : '' }}">
            <div class="mc-top">
                <span class="mc-num">{{ (int) substr($date, 8, 2) }}@if ($dayPermissions)<i class="fa fa-user-clock mc-short ml-1" style="color: #0f766e; font-size: 10px"></i>@endif</span>
                @if (isset($day['late']))
                    <span class="mc-chip mc-chip-late">{{ $day['late'] === 'late' ? __('Late') : __('Late') . ' ½' }}</span>
                @endif
            </div>

            @if ($onShift)
                <div class="mc-shift"><i class="mc-sdot" style="background: {{ $shift['color'] }}"></i><span class="mc-long">{{ $shift['name'] }} <small>{{ $shift['hours'] }}</small></span><span class="mc-short">{{ $shift['code'] }}</span></div>
            @endif

            <div class="mc-status">{{ $status === 'holiday' && !empty($day['note']) ? $day['note'] : $label }}</div>

            @if ($day['first_in'])
                <div class="mc-time"><span class="mc-long">{{ $clock($day['first_in']) }} – {{ $day['last_out'] ? $clock($day['last_out']) : ($isToday ? '…' : __('no out punch')) }}</span><span class="mc-short">{{ substr($day['first_in'], 11, 5) }}<br>{{ $day['last_out'] ? substr($day['last_out'], 11, 5) : '…' }}</span></div>
                @if ($worked)
                    <div class="mc-sub">{{ $worked }}{{ !empty($day['ot_minutes']) ? ' · OT ' . $hm($day['ot_minutes'] * 60) : '' }}</div>
                @endif
            @endif

            @foreach ($dayLeaves as $leave)
                <div class="mc-leave {{ $leave->status === 'pending' ? 'mc-leave-pending' : '' }}">
                    {{ \AppModules\Shifts\Services\ShiftMonth::leaveText($leave) }}
                </div>
                @if ($leave->reason)<div class="mc-why">{{ __('Reason') }}: {{ $leave->reason }}</div>@endif
            @endforeach
            @foreach ($dayPermissions as $dp)
                <div class="mc-leave {{ $dp->status === 'pending' ? 'mc-leave-pending' : 'mc-permission' }}"><i class="fa fa-user-clock mr-1"></i>{{ \AppModules\TimePermissions\Services\TimePermissions::hours($dp) }}{{ $dp->status === 'pending' ? ' · ' . __('Pending') : '' }}</div>
            @endforeach
            @if ($sd['asked'])<div class="mc-leave mc-leave-pending" title="{{ __('Asked for: :v1', ['v1' => $sd['asked']]) }}">→ {{ $sd['asked'] }}</div>@endif
        </a>
    @endforeach
</div>
@include('shifts::person')

<style>
    .mc-shiftbar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 14px; font-size: 14px; }
    .mc-shift { margin-top: 2px; font-size: 12px; color: #475467; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; } .mc-shift small { display: block; font-size: 11.5px; color: #667085; }
    .mc-sdot { width: 8px; height: 8px; border-radius: 2px; display: inline-block; margin-right: 5px; }
    .mc-short { display: none; } .mc-why { margin-top: 2px; font-size: 11px; color: #667085; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .mc-legend { display: flex; flex-wrap: wrap; gap: 6px 16px; align-items: center; font-size: 12px; color: #475467; margin-bottom: 12px; }
    .mc-legend span { display: inline-flex; align-items: center; gap: 6px; }
    .mc-dot { width: 10px; height: 10px; border-radius: 3px; display: inline-block; }
    .mc-grid { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 6px; }
    .mc-head { font-size: 12px; font-weight: 600; color: #667085; text-transform: uppercase; letter-spacing: .03em; padding: 4px 6px; }
    .mc-blank { min-height: 96px; }
    .mc-day { display: block; min-height: 96px; padding: 6px 8px; border-radius: 8px; border: 1px solid #e4e7ec; background: #fff;
        color: #344054; font-size: 12px; line-height: 1.35; position: relative; transition: box-shadow .15s; overflow: hidden; }
    .mc-day:hover { text-decoration: none; color: #101828; box-shadow: 0 2px 8px rgba(16, 24, 40, .12); }
    .mc-day.mc-static { cursor: default; }
    .mc-top { display: flex; align-items: center; justify-content: space-between; gap: 4px; }
    .mc-num { font-size: 14px; font-weight: 600; }
    .mc-status { font-weight: 500; margin-top: 2px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .mc-time { color: #1d2939; font-weight: 500; margin-top: 2px; }
    .mc-sub { color: #667085; font-size: 11px; }
    .mc-day .mc-leave { margin-top: 3px; font-size: 11px; padding: 1px 6px; border-radius: 10px; background: #eef4ff; color: #3538cd; display: inline-block; }
    .mc-day .mc-leave-pending { background: #fffaeb; color: #b54708; }
    .mc-day .mc-permission { background: #ccfbf1; color: #0f766e; }
    .mc-chip { font-size: 10px; padding: 0 6px; border-radius: 10px; font-weight: 600; }
    .mc-chip-late { background: #fef0c7; color: #b54708; }
    .mc-today { outline: 2px solid #1d82f5; outline-offset: -2px; }

    /* Day colours: a soft fill and a matching left edge */
    .mc-day.mc-ok { background: #ecfdf3; box-shadow: inset 4px 0 0 #12b76a; padding-left: 12px; }
    .mc-day.mc-half { background: #fffaeb; box-shadow: inset 4px 0 0 #f79009; padding-left: 12px; }
    .mc-day.mc-leave { background: #eff8ff; box-shadow: inset 4px 0 0 #2e90fa; padding-left: 12px; }
    .mc-day.mc-lop { background: #fef3f2; box-shadow: inset 4px 0 0 #f04438; padding-left: 12px; }
    .mc-day.mc-off { background: #f2f4f7; box-shadow: inset 4px 0 0 #98a2b3; padding-left: 12px; }
    .mc-day.mc-holiday { background: #f4f3ff; box-shadow: inset 4px 0 0 #7a5af8; padding-left: 12px; }
    .mc-day.mc-none { background: #fff; color: #98a2b3; }
    .mc-day.mc-in_progress { background: #ecfdf3; box-shadow: inset 4px 0 0 #12b76a; padding-left: 12px; }
    .mc-dot.mc-ok { background: #12b76a; } .mc-dot.mc-half { background: #f79009; } .mc-dot.mc-leave { background: #2e90fa; }
    .mc-dot.mc-lop { background: #f04438; } .mc-dot.mc-off { background: #98a2b3; } .mc-dot.mc-holiday { background: #7a5af8; }
    .mc-dot.mc-late { background: #fdb022; }

    @media (max-width: 767.98px) {
        .mc-grid { gap: 3px; }
        .mc-head { font-size: 10px; padding: 2px; }
        .mc-day, .mc-blank { min-height: 64px; padding: 4px 2px 4px 7px !important; }
        .mc-sub, .mc-day .mc-leave, .mc-status, .mc-why, .mc-long, .mc-chip { display: none; }
        .mc-short { display: inline; } .mc-shift, .mc-time { font-size: 10px; line-height: 1.25; } .mc-time { white-space: nowrap; letter-spacing: -.2px; } .mc-sdot { width: 6px; height: 6px; margin-right: 2px; }
        .mc-num { font-size: 12px; }
    }
</style>

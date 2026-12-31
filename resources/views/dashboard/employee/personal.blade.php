{{-- The employee's own dashboard (App\Services\Employee\PersonalDashboard): only
     their figures, each card opening their own page. Shown under the usual
     welcome bar and clock-in button; Super Admin, Admin and HR keep the
     company-wide dashboard. --}}
@php
    $me = user();
    $d = (new \App\Services\Employee\PersonalDashboard())->build($me);
    $fmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.');
    $money = fn ($v) => company()->currency->currency_symbol . number_format((float) $v, 0);
    $statusMeta = \App\Http\Controllers\PayrollAttendanceController::STATUSES;
    $tone = ['present' => 'ok', 'half_day' => 'half', 'half_day_leave' => 'half', 'half_leave' => 'leave', 'week_off' => 'off',
        'holiday' => 'holiday', 'paid_leave' => 'leave', 'lop_leave' => 'lop', 'absent' => 'lop', 'not_employed' => 'none', 'upcoming' => 'none'];
    $attendanceUrl = in_array(user()->permission('view_attendance'), ['all', 'added', 'owned', 'both']) ? route('attendances.by_member') : null;
    $leavesUrl = route('leaves.personal');
    $assetsUrl = route('employees.show', $me->id) . '?tab=assets';
@endphp

@include('dashboard.employee.pd-styles')

{{-- Anyone people report to: their team first --}}
@if (\App\Services\Attendance\CorrectionApprovals::teamUserIds() || \App\Services\Leaves\LeaveApprovals::isApprover())
    @include('dashboard.employee.team')
    <div class="pd-team-title">{{ __('Me') }}</div>
@endif

<div class="row">
    {{-- This salary period, as payroll counts it --}}
    <div class="col-xl-3 col-md-6 mb-3">
        @php $a = $d['attendance']; @endphp
        <a href="{{ $attendanceUrl ?: 'javascript:;' }}" class="pd-card">
            <div class="pd-label">{{ __('This month') }} <i class="bi bi-calendar-check"></i></div>
            @if ($a)
                <div class="pd-big">{{ $fmt($a['paid']) }} <small>{{ __('/ :v1 days paid', ['v1' => $a['counted']]) }}</small></div>
                <div class="pd-sub">
                    <span class="{{ $a['lop'] > 0 ? 'bad' : '' }}">{{ $fmt($a['lop']) }} LOP</span> ·
                    <span class="{{ $a['late'] > 0 ? 'bad' : '' }}">{{ $a['late'] }} {{ __('late') }}</span>
                </div>
                <div class="pd-muted f-11 mt-1">{{ $a['cycle']->start->format('d M') }} – {{ $a['cycle']->end->format('d M') }}</div>
            @else
                <div class="pd-muted">{{ __('Not available') }}</div>
            @endif
        </a>
    </div>

    {{-- Leave balance --}}
    <div class="col-xl-3 col-md-6 mb-3">
        <a href="{{ $leavesUrl }}" class="pd-card">
            <div class="pd-label">{{ __('Leave balance') }} <i class="bi bi-calendar2-heart"></i></div>
            @if ($d['leave'])
                {{-- Each type by name: what is left of what was given, and a bar of it --}}
                <div class="pd-lbal">
                    @foreach ($d['leave'] as $l)
                        @php $leftPct = ($l['given'] ?? 0) > 0 ? max(0, min(100, round($l['remaining'] / $l['given'] * 100))) : 0; @endphp
                        <div class="pd-lbal__row">
                            <span class="pd-lbal__name"><i style="background: {{ $l['color'] ?? '#cb6b4f' }}"></i>{{ $l['name'] }}</span>
                            <span class="pd-lbal__num"><b>{{ $fmt($l['remaining']) }}</b>@if (($l['given'] ?? 0) > 0)<small> / {{ $fmt($l['given']) }}</small>@endif</span>
                            <span class="pd-lbal__bar"><span style="width: {{ $leftPct }}%; background: {{ $l['color'] ?? '#cb6b4f' }}"></span></span>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="pd-muted">{{ __('No leave types assigned') }}</div>
            @endif
            @php $pending = collect($d['requests'] ?? [])->where('status', 'pending')->count(); @endphp
            @if ($pending)
                <div class="pd-sub mt-2">{{ __(':v1 request:v2 pending', ['v1' => $pending, 'v2' => $pending > 1 ? 's' : '']) }}</div>
            @endif
        </a>
    </div>

    {{-- Last payslip --}}
    <div class="col-xl-3 col-md-6 mb-3">
        <a href="{{ $d['payslip'] ? route('my-payslips.show', $d['payslip']['id']) : route('my-payslips.index') }}" class="pd-card">
            <div class="pd-label">{{ __('Last payslip') }} <i class="bi bi-receipt"></i></div>
            @if ($d['payslip'])
                {{-- Hidden until the eye is pressed, so the amount is not on show to people nearby --}}
                <div class="pd-big d-flex align-items-center">
                    <span class="pd-pay-mask">{{ company()->currency->currency_symbol }} ••••••</span>
                    <span class="pd-pay-amount d-none">{{ $money($d['payslip']['net']) }}</span>
                    <button type="button" class="pd-pay-eye btn btn-link p-0 ml-2 text-dark-grey f-16" title="{{ __('Show amount') }}"
                            data-show="{{ __('Show amount') }}" data-hide="{{ __('Hide amount') }}"
                            onclick="event.preventDefault(); event.stopPropagation();
                                var c = this.closest('.pd-card'), shown = c.querySelector('.pd-pay-mask').classList.toggle('d-none');
                                c.querySelector('.pd-pay-amount').classList.toggle('d-none', !shown);
                                this.querySelector('i').className = shown ? 'bi bi-eye-slash' : 'bi bi-eye';
                                this.title = shown ? this.dataset.hide : this.dataset.show;"><i class="bi bi-eye"></i></button>
                </div>
                <div class="pd-sub">{{ __(':v1 · net pay', ['v1' => $d['payslip']['month']]) }}</div>
            @else
                <div class="pd-muted">{{ __('No payslip issued yet') }}</div>
            @endif
        </a>
    </div>

    {{-- My assets --}}
    <div class="col-xl-3 col-md-6 mb-3">
        <a href="{{ $assetsUrl }}" class="pd-card">
            <div class="pd-label">{{ __('My assets') }} <i class="bi bi-laptop"></i></div>
            @if ($d['assets'])
                <div class="pd-big">{{ count($d['assets']) }} <small>{{ __('held') }}</small></div>
                <div class="pd-sub text-truncate" title="{{ implode(', ', $d['assets']) }}">{{ implode(', ', array_slice($d['assets'], 0, 3)) }}</div>
            @else
                <div class="pd-big">0</div>
                <div class="pd-sub">{{ __('No assets assigned to you') }}</div>
            @endif
        </a>
    </div>
</div>

<div class="row">
    {{-- This week --}}
    <div class="col-xl-7 mb-3">
        <div class="pd-card">
            <div class="pd-head">This week
                @if ($attendanceUrl)<a href="{{ $attendanceUrl }}">{{ __('Full calendar') }}</a>@endif
            </div>
            @if ($d['week'])
                <div class="pd-week">
                    @foreach ($d['week'] as $day)
                        @php
                            $date = \Carbon\Carbon::parse($day['date']);
                            $status = $day['status'];
                            $label = $statusMeta[$status][0] ?? ucfirst(str_replace('_', ' ', $status));
                            // Today, clocked in and not yet out: in progress. Clocked out
                            // already (and not counted yet): say so, with the times.
                            if ($day['date'] === $d['today']->toDateString() && $day['first_in'] && in_array($status, ['absent', 'half_day'], true)) {
                                $openNow ??= \App\Models\Attendance::withoutGlobalScopes()->where('user_id', $me->id)->whereNull('clock_out_time')
                                    ->where('clock_in_time', '>=', $d['today']->copy()->startOfDay()->timezone('UTC'))->exists();
                                $status = $openNow ? 'in_progress' : 'clocked_out';
                                $label = $openNow ? 'In progress' : 'Clocked out';
                            }
                            $dayShift = rescue(fn () => \App\Services\Attendance\ShiftView::day((int) $me->id, $day['date']));
                            $coming = $status === 'upcoming' && $dayShift ? ($dayShift['off'] ? __('Week off') : $dayShift['name']) : '';
                            $short = ['Week off (paid)' => 'Week off', 'Holiday (paid)' => 'Holiday', 'Absent (LOP)' => 'Absent', 'Unpaid leave (LOP)' => 'LOP leave'][$label] ?? $label;
                        @endphp
                        <div class="pd-day {{ $tone[$status] ?? ($status === 'in_progress' ? 'ok' : '') }} {{ $day['date'] === $d['today']->toDateString() ? 'today' : '' }}"
                             title="{{ $date->format('D d M') }}: {{ $coming ?: $label }}{{ $dayShift && !$dayShift['off'] ? ' (' . $dayShift['name'] . ', ' . $dayShift['hours'] . ')' : '' }}{{ !empty($day['note']) ? ' - ' . $day['note'] : '' }}">
                            {{ $date->format('D') }}<b>{{ $date->format('d') }}</b>
                            <span>{{ $status === 'upcoming' ? $coming : $short }}{{ $day['first_in'] ? ' ' . substr($day['first_in'], 11, 5) : '' }}</span>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="pd-muted">{{ __('Not available') }}</div>
            @endif
        </div>
    </div>

    {{-- My leave requests --}}
    <div class="col-xl-5 mb-3">
        <div class="pd-card">
            <div class="pd-head">{{ __('My leave requests') }} <a href="{{ $leavesUrl }}">{{ __('All') }}</a></div>
            @if ($d['requests'])
                <ul class="pd-list">
                    @foreach ($d['requests'] as $r)
                        <li>
                            <span>{{ $r['type'] ?: 'Leave' }}{{ $r['half'] ? ' (½)' : '' }} · {{ $r['date']->format('d M Y') }}</span>
                            <span class="pd-pill {{ $r['status'] }}">{{ ucfirst($r['status']) }}{{ $r['waiting_on'] ? ' · with ' . strtolower($r['waiting_on']) : '' }}</span>
                        </li>
                    @endforeach
                </ul>
            @else
                <div class="pd-muted">{{ __('No leave requests yet.') }} <a href="{{ $leavesUrl }}">{{ __('Apply for leave') }}</a></div>
            @endif
        </div>
    </div>
</div>

<div class="row">
    {{-- Upcoming holidays --}}
    <div class="col-xl-4 col-md-6 mb-3">
        <div class="pd-card">
            <div class="pd-head">{{ __('Upcoming holidays') }}</div>
            @if ($d['holidays'])
                <ul class="pd-list">
                    @foreach ($d['holidays'] as $h)
                        <li><span>{{ $h['name'] }}</span><span class="pd-muted">{{ $h['date']->format('D, d M') }}</span></li>
                    @endforeach
                </ul>
            @else
                <div class="pd-muted">{{ __('No holidays coming up') }}</div>
            @endif
        </div>
    </div>

    {{-- Colleagues this week: names only --}}
    <div class="col-xl-{{ $d['otBank'] !== null ? '5' : '8' }} col-md-6 mb-3">
        <div class="pd-card">
            <div class="pd-head">{{ __('Celebrations this week') }}</div>
            @if ($d['celebrations'])
                <ul class="pd-list">
                    @foreach ($d['celebrations'] as $c)
                        <li>
                            <span>{{ $c['icon'] }} {{ $c['me'] ? 'You' : $c['name'] }} · {{ $c['what'] }}</span>
                            <span class="pd-muted">{{ $c['in'] === 0 ? 'Today' : ($c['in'] === 1 ? 'Tomorrow' : $d['today']->copy()->addDays($c['in'])->format('D, d M')) }}</span>
                        </li>
                    @endforeach
                </ul>
            @else
                <div class="pd-muted">{{ __('No birthdays or work anniversaries this week') }}</div>
            @endif
        </div>
    </div>

    {{-- OT bank, where it is in use --}}
    @if ($d['otBank'] !== null)
        <div class="col-xl-3 col-md-6 mb-3">
            <a href="{{ route('employees.show', $me->id) }}?tab=ot-bank" class="pd-card">
                <div class="pd-label">{{ __('Overtime balance') }} <i class="bi bi-hourglass-split"></i></div>
                <div class="pd-big">{{ $fmt($d['otBank']) }} <small>{{ __('hours') }}</small></div>
                <div class="pd-sub">{{ __('available to use') }}</div>
            </a>
        </div>
    @endif
</div>

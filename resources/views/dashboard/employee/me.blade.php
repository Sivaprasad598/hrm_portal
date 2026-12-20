{{-- HR and Admin, above the company dashboard: what waits for their decision,
     and their own figures (App\Services\Employee\PersonalDashboard) - they are
     employees too. Anyone who also has people reporting to them gets My Team. --}}
@php
    $me = user();
    $d = (new \App\Services\Employee\PersonalDashboard())->build($me);
    $fmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.');

    $leavesWaiting = \App\Services\Leaves\LeaveApprovals::waitingFor()->unique(fn ($l) => $l->unique_id ?: 'id' . $l->id)->values();
    $correctionsWaiting = \App\Services\Attendance\CorrectionApprovals::waitingFor();
    $hasTeam = (bool) \App\Services\Attendance\CorrectionApprovals::teamUserIds();
@endphp

@include('dashboard.employee.pd-styles')

@if ($hasTeam)
    @include('dashboard.employee.team')
@else
    @include('shifts::waiting')
@endif

<div class="row">
    {{-- Waiting for their decision (the HR step) --}}
    @unless ($hasTeam)
        <div class="col-xl-{{ $hasTeam ? '5' : '4' }} mb-3">
            <div class="pd-card">
                <div class="pd-head">{{ __('Waiting for you') }}
                    @if ($leavesWaiting->count() + $correctionsWaiting->count())
                        <span class="pd-pill pending">{{ __(':v1 to decide', ['v1' => $leavesWaiting->count() + $correctionsWaiting->count()]) }}</span>
                    @endif
                </div>
                @if ($leavesWaiting->isEmpty() && $correctionsWaiting->isEmpty())
                    <div class="pd-muted">{{ __('No leave or attendance corrections are waiting for HR.') }}</div>
                @else
                    <ul class="pd-list">
                        @foreach ($leavesWaiting->take(4) as $l)
                            @php $days = $l->unique_id ? \App\Models\Leave::where('unique_id', $l->unique_id)->count() : 1; @endphp
                            <li>
                                <span><strong>{{ $l->user?->name }}</strong> · {{ $l->type?->type_name ?: 'Leave' }} ·
                                    {{ $l->leave_date->translatedFormat('d M') }}{{ $days > 1 ? ' (+' . ($days - 1) . ')' : '' }}</span>
                                <a href="{{ route('leaves.show', $l->unique_id ?: $l->id) }}" class="pd-act">{{ __('Review') }}</a>
                            </li>
                        @endforeach
                        @foreach ($correctionsWaiting->take(3) as $c)
                            <li>
                                <span><strong>{{ $c->user?->name }}</strong> {{ __('· attendance correction · :v1', ['v1' => \Carbon\Carbon::parse($c->date)->translatedFormat('d M')]) }}</span>
                                <a href="{{ route('attendances.by_request') }}?waiting=me" class="pd-act">{{ __('Review') }}</a>
                            </li>
                        @endforeach
                    </ul>
                    <div class="pd-links">
                        @if ($leavesWaiting->isNotEmpty())<a href="{{ route('leaves.index') }}?waiting=me">{{ __('All leave requests (:v1)', ['v1' => $leavesWaiting->count()]) }}</a>@endif
                        @if ($correctionsWaiting->isNotEmpty())<a href="{{ route('attendances.by_request') }}?waiting=me">{{ __('All corrections (:v1)', ['v1' => $correctionsWaiting->count()]) }}</a>@endif
                    </div>
                @endif
            </div>
        </div>
    @endunless

    {{-- Their own salary period --}}
    <div class="col-xl-{{ $hasTeam ? '4' : '3' }} col-md-6 mb-3">
        @php $a = $d['attendance']; @endphp
        <a href="{{ route('attendances.by_member') }}?user_id={{ $me->id }}" class="pd-card">
            <div class="pd-label">{{ __('My attendance') }} <i class="bi bi-calendar-check"></i></div>
            @if ($a)
                <div class="pd-big">{{ $fmt($a['paid']) }} <small>{{ __('/ :v1 days paid', ['v1' => $a['counted']]) }}</small></div>
                <div class="pd-sub">
                    <span class="{{ $a['lop'] > 0 ? 'bad' : '' }}">{{ $fmt($a['lop']) }} LOP</span> ·
                    <span class="{{ $a['late'] > 0 ? 'bad' : '' }}">{{ $a['late'] }} {{ __('late') }}</span>
                </div>
                <div class="pd-muted f-11 mt-1">{{ $a['cycle']->start->translatedFormat('d M') }} – {{ $a['cycle']->end->translatedFormat('d M') }}</div>
            @else
                <div class="pd-muted">{{ __('Not available') }}</div>
            @endif
        </a>
    </div>

    {{-- Their own leave --}}
    <div class="col-xl-{{ $hasTeam ? '4' : '3' }} col-md-6 mb-3">
        <div class="pd-card">
            <div class="pd-label">{{ __('My leave') }} <a href="{{ route('leaves.personal') }}"><i class="bi bi-calendar2-heart"></i></a></div>
            @if ($d['leave'])
                {{-- Each type by name: left of given, with a bar (as on the employee dashboard) --}}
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
                <div class="pd-sub mt-1">{{ __(':v1 request:v2 pending', ['v1' => $pending, 'v2' => $pending > 1 ? 's' : '']) }}</div>
            @endif
            <a href="{{ route('leaves.personal') }}" class="pd-apply">{{ __('My leaves & apply') }} &rarr;</a>
        </div>
    </div>

    {{-- Their OT bank, where it is in use; else their payslip --}}
    <div class="col-xl-{{ $hasTeam ? '4' : '2' }} col-md-6 mb-3">
        @if ($d['otBank'] !== null)
            <a href="{{ route('employees.show', $me->id) }}?tab=ot-bank" class="pd-card">
                <div class="pd-label">{{ __('My overtime balance') }} <i class="bi bi-hourglass-split"></i></div>
                <div class="pd-big">{{ $fmt($d['otBank']) }} <small>{{ __('hours') }}</small></div>
                <div class="pd-sub">{{ __('available to use') }}</div>
            </a>
        @else
            <a href="{{ route('my-payslips.index') }}" class="pd-card">
                <div class="pd-label">{{ __('My payslips') }} <i class="bi bi-receipt"></i></div>
                <div class="pd-sub">{{ $d['payslip'] ? $d['payslip']['month'] : 'No payslip issued yet' }}</div>
            </a>
        @endif
    </div>
</div>

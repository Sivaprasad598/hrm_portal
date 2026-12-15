{{-- Schedule -> Overview: the forecast in words and bars, progress over time, blockers, what moved since the baseline. --}}
@php
    $u = $f['unit'];
    $d = fn ($c) => $c ? $c->translatedFormat($fmt) : '—';
    $paceMax = max($f['pace'], (float) $f['needed'], 0.0001);
@endphp
<div class="row">
    <div class="col-xl-7 mb-3">
        <div class="pd-card mb-3">
            <div class="pd-head"><h5><i class="fa fa-flag-checkered mr-1"></i>{{ __('When it finishes') }}</h5>
                <span class="ws-pill ws-pill--{{ $f['tone'] }}">{{ $f['label'] }}</span></div>
            <div class="ws-say">
                @switch($f['state'])
                    @case('done')
                        {{ __('All') }} {{ $num($f['total']) }} {{ $u }} {{ __('are done.') }}
                        @break
                    @case('not_started')
                        {{ __('No progress recorded yet') }}{{ $f['total'] <= 0 ? __(', and no work planned') : '' }}{{ __('. The forecast starts once work moves on the board or') }} {{ $u }} {{ __('are logged') }}
                        (Tracker tab, or the team's My Work).
                        @break
                    @case('stalled')
                        Nothing was finished in the last {{ $f['days'] }} days, with <b>{{ $num($f['left']) }} {{ $u }}</b> left. At this rate it does not finish:
                        look at the blockers, or re-plan.
                        @break
                    @default
                        In the last {{ $f['days'] }} days the team finished <b>{{ $num($f['recent']) }} {{ $u }}</b> — {{ $num($f['pace']) }} a day.
                        @if ($f['finish'])
                            The <b>{{ $num($f['left']) }} {{ $u }}</b> left take about {{ (int) now()->startOfDay()->diffInDays($f['finish']) }} days at that pace,
                            so it finishes on <b>{{ $d($f['finish']) }}</b>
                            @if ($f['state'] === 'on_track')
                                — {{ abs($f['slip']) }} {{ abs($f['slip']) === 1 ? 'day' : 'days' }} {{ __('before the deadline.') }}
                            @elseif ($f['state'] === 'tight')
                                — {{ __('after the deadline') }} ({{ $d($f['deadline']) }}) {{ __('but within the') }} {{ $f['grace'] }} {{ __('grace days (last day') }} {{ $d($f['final']) }}).
                            @elseif ($f['state'] === 'late')
                                — {{ (int) $f['final']->diffInDays($f['finish']) }} {{ __('days after the') }} {{ $f['grace'] ? __('last grace day (') . $d($f['final']) . ')' : 'deadline' }}.
                            @elseif ($f['state'] === 'overdue')
                                {{ __('. The') }} {{ $f['grace'] ? __('last grace day') : 'deadline' }} ({{ $d($f['final']) }}) {{ __('has already passed.') }}
                            @else
                                {{ __('. The project has no deadline to measure it against.') }}
                            @endif
                        @elseif ($f['state'] === 'overdue')
                            {{ __('The') }} {{ $f['grace'] ? __('last grace day') : 'deadline' }} ({{ $d($f['final']) }}) {{ __('has passed with') }} {{ $num($f['left']) }} {{ $u }} {{ __('left.') }}
                        @endif
                @endswitch
                @if ($f['needed'] !== null && $f['state'] !== 'done')
                    <br>{{ __('To finish by the :v1 it needs', ['v1' => now()->startOfDay()->gt($f['deadline']) ? __('last grace day') : 'deadline']) }} <b>{{ __(':v1 :v2 a day', ['v1' => $num($f['needed']), 'v2' => $u]) }}</b>@if ($f['pace'] > 0) ({{ $f['needed'] > $f['pace'] ? $num($f['needed'] / $f['pace']) . '× today\'s pace' : __('today\'s pace is enough') }})@endif.
                @endif
                @if ($f['hoursLeft'] > 0)
                    <br>{{ __('Estimated hours left:') }} <b>{{ $num($f['hoursLeft']) }} h</b>{{ $f['hoursFinish'] ? __('; at the') . ' ' . $num($f['hoursPerDay']) . ' h a day logged lately that is ' . $d($f['hoursFinish']) . '.' : __('; no hours logged on it lately.') }}
                @endif
            </div>
            @if ($f['state'] !== 'done' && ($f['pace'] > 0 || $f['needed']))
                <div class="ws-pace">
                    <div class="ws-pace-row"><span>{{ __('Pace now') }}</span><span class="ws-pace-bar"><i style="width: {{ min(100, $f['pace'] / $paceMax * 100) }}%; background: {{ $tc }}"></i></span>
                        <b>{{ $num($f['pace']) }} / {{ __('day') }}</b></div>
                    @if ($f['needed'] !== null)
                        <div class="ws-pace-row"><span>{{ __('Pace needed') }}</span><span class="ws-pace-bar"><i style="width: {{ min(100, $f['needed'] / $paceMax * 100) }}%; background: {{ $f['needed'] > $f['pace'] ? '#f04438' : '#12b76a' }}"></i></span>
                            <b>{{ $num($f['needed']) }} / {{ __('day') }}</b></div>
                    @endif
                </div>
            @endif
        </div>

        @if ($burnUp)
            <div class="pd-card">
                <div class="pd-head"><h5><i class="fa fa-chart-area mr-1"></i>{{ __('Progress over time') }}</h5>
                    <span class="text-dark-grey f-12">{{ __(':v1 :v2 in all:v3', ['v1' => $num($burnUp['target']), 'v2' => $burnUp['unit'], 'v3' => $burnUp['plan'] ? ' · ' . __('the plan line reaches it on the deadline') : '']) }}</span></div>
                @include('project-tracker.partials.chart', ['id' => 'ws-burn-' . $project->id, 'type' => 'line', 'labels' => $burnUp['labels'],
                    'datasets' => array_values(array_filter([['Done', $burnUp['done']], $burnUp['plan'] ? ['Plan', $burnUp['plan']] : null])),
                    'colors' => [$tc, '#98a2b3'], 'height' => 230, 'fill' => false])
            </div>
        @endif
    </div>

    <div class="col-xl-5 mb-3">
        <div class="pd-card mb-3">
            <div class="pd-head"><h5><i class="fa fa-ban mr-1"></i>{{ __('Holding it up') }}</h5><span class="pd-count">{{ $blockers->count() }}</span></div>
            @forelse ($blockers->take(12) as $b)
                @php $age = (int) \Carbon\Carbon::parse($b->created_at)->startOfDay()->diffInDays(now()->startOfDay()); @endphp
                <div class="ws-block">
                    <a href="{{ route('tasks.show', $b->task_id) }}" class="openRightModal text-dark">{{ \Illuminate\Support\Str::limit($b->heading, 70) }}</a>
                    <small>{{ \Illuminate\Support\Str::limit($b->need, 110) }}{{ $b->waiting_on ? ' · ' . __('waiting on') . ' ' . $b->waiting_on : '' }}{{ $b->raised_name ? ' · ' . __('raised by') . ' ' . $b->raised_name : '' }}</small>
                    <em class="{{ $age >= 3 ? 'ws-later' : 'text-dark-grey' }}">{{ $age ? $age . ' ' . ($age === 1 ? 'day' : 'days') : 'today' }}</em>
                </div>
            @empty
                <div class="pd-clear"><i class="fa fa-check-circle mr-1"></i>{{ __('Nothing blocked.') }}</div>
            @endforelse
            @if ($blockers->count() > 12)<div class="f-12 text-dark-grey mt-2">{{ __('and :v1 more', ['v1' => $blockers->count() - 12]) }}</div>@endif
        </div>

        <div class="pd-card">
            <div class="pd-head"><h5><i class="fa fa-flag mr-1"></i>{{ __('Since the baseline') }}</h5>
                @if ($baseline)<a href="{{ $tabUrl('baselines') }}" class="f-13">{{ __('Details') }}</a>@endif</div>
            @if ($compare)
                @include('work-schedule.compare-summary')
            @else
                <p class="f-13 text-dark-grey mb-2">{{ __('No baseline yet. Save one when the plan is agreed: later changes to dates and quantities are measured against it, and the Gantt shows it under each bar.') }}</p>
                @if ($canManage)
                    <a href="{{ route('work-schedule.baselines.create', $project->id) }}" class="btn btn-secondary btn-sm openRightModal"><i class="fa fa-flag mr-1"></i>{{ __('Save baseline') }}</a>
                @endif
            @endif
        </div>
    </div>
</div>

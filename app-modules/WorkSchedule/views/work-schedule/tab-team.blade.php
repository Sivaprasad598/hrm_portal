{{-- Schedule -> Team: leave in the next 30 days and the work it puts at risk, the team's load over the next two weeks, and
     work with no one on it - each with suggested people (TeamPlan). --}}
@include('work-schedule.team-styles')
@php
    use AppModules\WorkSchedule\Services\TeamPlan;
    $initials = fn ($name) => mb_strtoupper(collect(preg_split('/\s+/', trim((string) $name)))->filter()->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->implode(''));
    $loadTone = fn ($l) => $l > 110 ? 'is-bad' : ($l > 90 ? 'is-warn' : 'is-good');
    $suggestUrl = fn ($task) => route('work-schedule.suggest', [$project->id, $task->id]);
@endphp
<div class="row">
    <div class="col-xl-7 mb-3">
        <div class="pd-card mb-3">
            <div class="pd-head"><h5><i class="fa fa-umbrella-beach mr-1"></i>{{ __('Leave in the next :days days', ['days' => TeamPlan::LEAVE_DAYS]) }}</h5>
                @if ($impact['atRisk'])
                    <span class="ws-pill ws-pill--red">{{ __(':count at risk', ['count' => $impact['atRisk']]) }}</span>
                @elseif ($impact['people']->isNotEmpty())
                    <span class="ws-pill ws-pill--green">{{ __('Work still fits') }}</span>
                @endif
            </div>
            @if ($impact['people']->isNotEmpty())
                <p class="f-12 text-dark-grey mb-2">{{ __('Approved and pending leave of the people on open work, and the work it falls inside. At risk: once the leave is taken, they have fewer free hours than booked work before its due date.') }}</p>
            @endif
            @forelse ($impact['people'] as $row)
                <div class="wt-leave">
                    <div class="wt-leave-head">
                        <a href="{{ route('project-tracker.person', $row->user->id) }}" class="wt-person openRightModal text-dark">
                            <img src="{{ $row->user->image_url }}" class="wt-av" alt="">
                            <span><b>{{ $row->user->name }}</b>
                                <small>{{ __(':days days off · about :hours h', ['days' => $num($row->approved + $row->pending), 'hours' => $num($row->hours)]) }}@if ($row->pending) · {{ __(':count pending approval', ['count' => $num($row->pending)]) }}@endif</small></span>
                        </a>
                        @if ($row->risk)<span class="ws-pill ws-pill--red">{{ __('At risk') }}</span>@endif
                    </div>
                    <div class="wt-chips">
                        @foreach ($row->days->take(12) as $d)
                            <span class="wt-chip {{ $d->status === 'pending' ? 'is-pending' : '' }}" title="{{ $d->type }}{{ $d->status === 'pending' ? ' · ' . __('pending') : '' }}">
                                {{ $d->date->translatedFormat('d M') }}{{ $d->half ? ' ½' : '' }}</span>
                        @endforeach
                        @if ($row->days->count() > 12)<span class="wt-chip">+{{ $row->days->count() - 12 }}</span>@endif
                    </div>
                    @if ($row->items->isNotEmpty())
                        <div class="wt-items">
                            @foreach ($row->items->take(6) as $i)
                                <div class="wt-item">
                                    <a href="{{ route('tasks.show', $i->task->id) }}" class="openRightModal text-dark">{{ $i->task->heading }}</a>
                                    <small>
                                        {{ $i->due ? __('due :date', ['date' => $i->due->translatedFormat($fmt)]) : __('no due date') }}
                                        · {{ __(':days leave days inside', ['days' => $num($i->leaveDays)]) }}
                                        @if ($i->free !== null) · <span class="{{ $i->risk ? 'ws-later' : '' }}">{{ $i->risk ? __(':hours h short', ['hours' => $num(abs($i->free))]) : __(':hours h to spare', ['hours' => $num($i->free)]) }}</span>@endif
                                    </small>
                                    <span class="wt-act">
                                        @if ($i->risk)<span class="ws-pill ws-pill--red">{{ __('At risk') }}</span>@endif
                                        <a href="{{ $suggestUrl($i->task) }}" class="btn btn-secondary btn-sm openRightModal" title="{{ __('Suggest people') }}"><i class="fa fa-user-plus"></i></a>
                                    </span>
                                </div>
                            @endforeach
                            @if ($row->items->count() > 6)<div class="f-12 text-dark-grey mt-1">{{ __('and :v1 more', ['v1' => $row->items->count() - 6]) }}</div>@endif
                        </div>
                    @endif
                </div>
            @empty
                <div class="pd-clear"><i class="fa fa-check-circle mr-1"></i>{{ __('No leave in the next :days days for the people on this project.', ['days' => TeamPlan::LEAVE_DAYS]) }}</div>
            @endforelse
        </div>

        <div class="pd-card">
            <div class="pd-head"><h5><i class="fa fa-user-slash mr-1"></i>{{ __('No one on it') }}</h5><span class="pd-count">{{ $unassigned->count() }}</span></div>
            @forelse ($unassigned->take(15) as $x)
                <div class="wt-item">
                    <a href="{{ route('tasks.show', $x->id) }}" class="openRightModal text-dark">{{ $x->heading }}</a>
                    <small>{{ $x->due_date ? __('due :date', ['date' => $x->due_date->translatedFormat($fmt)]) : __('no due date') }}
                        @if (TeamPlan::hoursLeft($x) > 0) · {{ __(':hours h left', ['hours' => $num(TeamPlan::hoursLeft($x))]) }}@endif</small>
                    <span class="wt-act"><a href="{{ $suggestUrl($x) }}" class="btn btn-secondary btn-sm openRightModal"><i class="fa fa-user-plus mr-1"></i>{{ __('Suggest people') }}</a></span>
                </div>
            @empty
                <div class="pd-clear"><i class="fa fa-check-circle mr-1"></i>{{ __('All open work has someone on it.') }}</div>
            @endforelse
            @if ($unassigned->count() > 15)<div class="f-12 text-dark-grey mt-2">{{ __('and :v1 more', ['v1' => $unassigned->count() - 15]) }}</div>@endif
        </div>
    </div>

    <div class="col-xl-5 mb-3">
        <div class="pd-card">
            <div class="pd-head"><h5><i class="fa fa-users mr-1"></i>{{ __('The team, next :days days', ['days' => TeamPlan::LOAD_DAYS]) }}</h5><span class="pd-count">{{ $team->count() }}</span></div>
            @if ($team->isNotEmpty())
                <p class="f-12 text-dark-grey mb-2">{{ __('Booked = hours left on all their open work (this project and others), spread up to each due date. Shift roster, holidays and approved leave are taken out of their hours.') }}</p>
            @endif
            @forelse ($team as $m)
                @php $w = $m->capacity > 0 ? min(100, $m->booked / $m->capacity * 100) : ($m->booked > 0 ? 100 : 0); @endphp
                <div class="wt-row">
                    <a href="{{ route('project-tracker.person', $m->user->id) }}" class="wt-person openRightModal text-dark">
                        <img src="{{ $m->user->image_url }}" class="wt-av" alt="">
                        <span><b>{{ $m->user->name }}</b>
                            <small>{{ __(':count open · :hours h left here', ['count' => $m->items, 'hours' => $num($m->hoursHere)]) }}@if ($m->leave) · {{ __(':days days leave', ['days' => $num($m->leave)]) }}@endif</small></span>
                    </a>
                    <div class="wt-row-bar">
                        <div class="wt-bar"><i class="{{ $loadTone($m->load) === 'is-good' ? '' : $loadTone($m->load) }}" style="width: {{ $w }}%"></i></div>
                        <div class="wt-bar-k"><span>{{ __(':booked of :capacity h', ['booked' => $num($m->booked), 'capacity' => $num($m->capacity)]) }}</span>
                            <span>{{ $m->free >= 0 ? __(':hours h free', ['hours' => $num($m->free)]) : __(':hours h over', ['hours' => $num(abs($m->free))]) }}</span></div>
                    </div>
                    <span class="wt-load {{ $loadTone($m->load) }}">{{ $m->load >= 999 ? '—' : $m->load . '%' }}</span>
                </div>
            @empty
                <div class="pd-clear">{{ __('No one is on the open work yet.') }}</div>
            @endforelse
        </div>
    </div>
</div>

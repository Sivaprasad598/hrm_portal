@extends('layouts.app')

{{-- Work -> Schedule & Map (ScheduleController::index): every tracked project with its forecast finish against the deadline
     and grace days, its pace, blockers and how far it moved from its baseline. The worst first. --}}
@section('content')
@include('recruitment.partials.styles')
@include('work-schedule.styles')
@php
    use AppModules\WorkSchedule\Services\Schedule;
    $fmt = company()->date_format;
    $num = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.');
    $filtering = request()->filled('search') || $show !== 'active' || $health !== '';
    $c = fn (...$s) => collect($s)->sum(fn ($k) => $counts[$k] ?? 0);
    $tile = fn ($h) => route('work-schedule.index', array_filter(['show' => $show !== 'active' ? $show : null, 'search' => request('search'), 'health' => $health === $h ? null : $h]));
@endphp
<div class="content-wrapper ws-page" data-swap-links>

    <form method="GET" action="{{ route('work-schedule.index') }}" id="rc-filter-form" class="bg-white rounded b-shadow-4 p-3 mb-3">
        <div class="row align-items-end">
            <div class="col-md-3 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Projects') }}</label>
                <select name="show" class="form-control select-picker">
                    @foreach (['active' => 'Running', 'finished' => 'Finished', 'all' => 'All'] as $k => $l)<option value="{{ $k }}" @selected($show === $k)>{{ __t($l) }}</option>@endforeach
                </select></div>
            <div class="col-md-3 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Health') }}</label>
                <select name="health" class="form-control select-picker">
                    <option value="">{{ __('Any') }}</option>
                    @foreach (Schedule::HEALTH as $k => [$l])<option value="{{ $k }}" @selected($health === $k)>{{ __t($l) }}</option>@endforeach
                </select></div>
            <div class="col-md-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Search') }}</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control f-14" placeholder="{{ __('Project name') }}"></div>
        </div>
    </form>

    <div class="d-inline-flex" data-rc-bar data-no-bar>
        <a href="{{ route('project-tracker.dashboard') }}" class="btn btn-secondary"><i class="fa fa-tachometer-alt mr-1"></i>{{ __('Project Dashboard') }}</a>
        @if (Route::has('work-schedule.alerts'))
            <a href="{{ route('work-schedule.alerts') }}" class="btn btn-secondary ml-2"><i class="fa fa-bell mr-1"></i>{{ __('Alerts') }}</a>
        @endif
    </div>

    <div class="ws-tiles">
        <a href="{{ $tile('on_track') }}" class="ws-tile {{ $health === 'on_track' ? 'is-on' : '' }}" style="--c: #175cd3"><span>{{ __('On track') }}</span><b>{{ $c('on_track') }}</b>
            <small>{{ __('finish by the deadline at today\'s pace') }}</small></a>
        <a href="{{ $tile('tight') }}" class="ws-tile {{ $health === 'tight' ? 'is-on' : '' }}" style="--c: #b54708"><span>{{ __('Need the grace days') }}</span><b>{{ $c('tight') }}</b>
            <small>{{ __('finish after the deadline, within grace') }}</small></a>
        <a href="{{ $tile('late') }}" class="ws-tile {{ in_array($health, ['late', 'overdue']) ? 'is-on' : '' }}" style="--c: #b42318"><span>{{ __('Late') }}</span><b>{{ $c('late', 'overdue') }}</b>
            <small>{{ __(':v1 past the last grace day · :v2 will be', ['v1' => $c('overdue'), 'v2' => $c('late')]) }}</small></a>
        <a href="{{ $tile('stalled') }}" class="ws-tile {{ $health === 'stalled' ? 'is-on' : '' }}" style="--c: #7a5af8"><span>{{ __('Stalled') }}</span><b>{{ $c('stalled') }}</b>
            <small>{{ __('no progress in :v1 days', ['v1' => Schedule::WINDOW]) }}</small></a>
    </div>

    <div class="ws-list">
        @forelse ($rows as $r)
            @php
                $p = $r->project; $f = $r->f; $type = $p->projectType;
                $finishTone = !$f['finish'] ? '' : ($f['state'] === 'on_track' ? 'is-good' : ($f['state'] === 'tight' ? 'is-warn' : 'is-bad'));
            @endphp
            <a href="{{ route('work-schedule.show', $p->id) }}" class="ws-row" style="--tc: {{ $type?->color ?: '#cb6b4f' }}">
                <span class="pd-ring" style="--p: {{ $f['pct'] }}; --tc: {{ $type?->color ?: '#cb6b4f' }}"><b>{{ $f['pct'] }}%</b></span>
                <span class="d-flex flex-column" style="min-width: 0">
                    <span class="ws-name">{{ $p->project_name }}</span>
                    <span class="ws-sub">{{ $type?->name }} · {{ $num($f['done']) }} / {{ $num($f['total']) }} {{ $f['unit'] }}
                        @if ($f['pace'] > 0) · {{ $num($f['pace']) }} a day @endif</span>
                    <span class="ws-icons">
                        @if ($r->blocked)<span class="is-bad"><i class="fa fa-ban mr-1"></i>{{ $r->blocked }} {{ __('blocked') }}</span>@endif
                        @if ($r->overdueWork)<span class="is-bad"><i class="fa fa-clock mr-1"></i>{{ $r->overdueWork }} {{ __('overdue') }}</span>@endif
                        @if ($r->baselineSlip !== null)<span class="{{ $r->baselineSlip > 0 ? 'is-bad' : '' }}"><i class="fa fa-flag mr-1"></i>{{ $r->baselineSlip > 0 ? $r->baselineSlip . ' days later than the baseline' : ($r->baselineSlip < 0 ? abs($r->baselineSlip) . ' days ahead of the baseline' : __('on the baseline')) }}</span>@endif
                        @if ($r->layers)<span><i class="fa fa-map-marked-alt mr-1"></i>{{ __('map') }}</span>@endif
                    </span>
                </span>
                <span class="ws-col-date"><span class="ws-k">{{ __('Deadline') }}</span>
                    <span class="ws-v">{{ $f['deadline'] ? $f['deadline']->translatedFormat($fmt) : '—' }}</span>
                    @if ($f['grace'] && $f['final'])<span class="ws-sub d-block">+{{ $f['grace'] }} {{ __('grace') }} · {{ $f['final']->translatedFormat($fmt) }}</span>@endif</span>
                <span class="ws-col-date"><span class="ws-k">{{ __('Forecast finish') }}</span>
                    <span class="ws-v {{ $finishTone }}">{{ $f['finish'] ? $f['finish']->translatedFormat($fmt) : ($f['state'] === 'done' ? __('Done') : '—') }}</span>
                    @if ($f['slip'] !== null && $f['slip'] !== 0)<span class="ws-sub d-block">{{ $f['slip'] > 0 ? abs($f['slip']) . ' days after the deadline' : abs($f['slip']) . ' days to spare' }}</span>@endif</span>
                <span class="ws-col-state text-right"><span class="ws-pill ws-pill--{{ $f['tone'] }}">{{ $f['label'] }}</span>
                    @if ($f['daysLeft'] !== null && $f['state'] !== 'done')<span class="ws-sub d-block mt-1">{{ $f['daysLeft'] >= 0 ? $f['daysLeft'] . ' days to the deadline' : abs($f['daysLeft']) . ' days past it' }}</span>@endif</span>
            </a>
        @empty
            <div class="p-4"><x-cards.no-record icon="project-diagram" message="{{ $filtering ? __('No projects match.') : __('No project is set up in the tracker yet. Open a project, choose its Tracker tab and set it up.') }}" /></div>
        @endforelse
    </div>
</div>
@include('recruitment.partials.standard-bar', ['form' => '#rc-filter-form', 'searchLabel' => 'Search projects', 'active' => $filtering])
@endsection

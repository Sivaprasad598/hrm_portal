@extends('layouts.app')

{{-- One project's schedule (ScheduleController::show): the forecast against the deadline and grace days, then the tabs
     Overview (why, blockers, progress), Gantt (with a baseline), Map (progress on the ground), Baselines (what moved). --}}
@section('content')
@include('work-schedule.styles')
@php
    $fmt = company()->date_format;
    $num = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.');
    $type = $t['type'];
    $tc = $type?->color ?: '#cb6b4f';
    $tabUrl = fn ($tab, $extra = []) => route('work-schedule.show', array_merge([$project->id, 'tab' => $tab], $extra));
    $slipBase = $compare['end']['days'] ?? null;
@endphp
<div class="content-wrapper ws-page" data-swap-links>

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3" style="gap: 8px">
        <a href="{{ route('work-schedule.index') }}" class="f-14 text-dark-grey"><i class="fa fa-arrow-left mr-1"></i>{{ __('All projects') }}</a>
        <div class="d-flex flex-wrap" style="gap: 8px">
            <a href="{{ route('projects.show', $project->id) }}?tab=tracker" class="btn btn-secondary"><i class="fa fa-project-diagram mr-1"></i>{{ __('Tracker') }}</a>
            @if ($canManage)
                <a href="{{ route('work-schedule.baselines.create', $project->id) }}" class="btn btn-secondary openRightModal"><i class="fa fa-flag mr-1"></i>{{ __('Save baseline') }}</a>
                <a href="{{ route('work-schedule.layers.create', $project->id) }}" class="btn btn-primary openRightModal"><i class="fa fa-map-marked-alt mr-1"></i>{{ __('Add map layer') }}</a>
            @endif
        </div>
    </div>

    <div class="ws-head" style="--tc: {{ $tc }}">
        <span class="pd-ring" style="--p: {{ $f['pct'] }}; --tc: {{ $tc }}"><b>{{ $f['pct'] }}%</b></span>
        <div class="ws-head-main">
            <div class="d-flex flex-wrap align-items-center" style="gap: 10px">
                <h3>{{ $project->project_name }}</h3>
                <span class="ws-pill ws-pill--{{ $f['tone'] }}">{{ $f['label'] }}</span>
            </div>
            <div class="ws-sub">{{ __(':v1 · :v2 of :v3 :v4 done', ['v1' => $type?->name, 'v2' => $num($f['done']), 'v3' => $num($f['total']), 'v4' => $f['unit']]) }}</div>
            <div class="ws-facts">
                <div class="{{ $f['finish'] ? ($f['state'] === 'on_track' ? 'is-good' : ($f['state'] === 'tight' ? 'is-warn' : 'is-bad')) : '' }}">
                    <b>{{ $f['finish'] ? $f['finish']->translatedFormat($fmt) : ($f['state'] === 'done' ? __('Done') : '—') }}</b><span>{{ __('forecast finish') }}</span></div>
                <div class="{{ $f['state'] === 'overdue' ? 'is-bad' : '' }}"><b>{{ $f['deadline'] ? $f['deadline']->translatedFormat($fmt) : '—' }}</b>
                    <span>{{ __('deadline') }}{{ $f['grace'] && $f['final'] ? ' · ' . __('last grace day') . ' ' . $f['final']->translatedFormat($fmt) : '' }}</span></div>
                <div class="{{ $f['needed'] !== null && $f['pace'] < $f['needed'] ? 'is-warn' : '' }}"><b>{{ __(':v1 a day', ['v1' => $num($f['pace'])]) }}</b>
                    <span>{{ $f['needed'] !== null ? __('needed') . ' ' . $num($f['needed']) . ' a day' : __('last') . ' ' . $f['days'] . ' days' }}</span></div>
                <div><b>{{ __(':v1 h left', ['v1' => $num($f['hoursLeft'])]) }}</b><span>{{ $f['hoursPerDay'] > 0 ? 'at ' . $num($f['hoursPerDay']) . ' h a day logged' : __('no hours logged lately') }}</span></div>
                <div class="{{ $t['totals']['blocked'] ? 'is-bad' : '' }}"><b>{{ $t['totals']['blocked'] }} {{ __('blocked') }}</b><span>{{ $t['totals']['overdue'] }} {{ __('overdue') }}</span></div>
                <div class="{{ $slipBase > 0 ? 'is-bad' : ($slipBase < 0 ? 'is-good' : '') }}">
                    <b>{{ $baseline ? ($slipBase === null ? '—' : ($slipBase > 0 ? '+' . $slipBase . ' days' : ($slipBase < 0 ? $slipBase . ' days' : __('On plan')))) : __('None') }}</b>
                    <span>{{ $baseline ? __('since baseline "') . \Illuminate\Support\Str::limit($baseline->name, 22) . '"' : 'baseline' }}</span></div>
            </div>
        </div>
    </div>

    <nav class="ws-tabs">
        <a href="{{ $tabUrl('overview') }}" class="{{ $tab === 'overview' ? 'active' : '' }}"><i class="fa fa-stream mr-1"></i>{{ __('Overview') }}</a>
        <a href="{{ $tabUrl('team') }}" class="{{ $tab === 'team' ? 'active' : '' }}"><i class="fa fa-users mr-1"></i>{{ __('Team') }}</a>
        <a href="{{ $tabUrl('gantt') }}" class="{{ $tab === 'gantt' ? 'active' : '' }}"><i class="fa fa-bars mr-1"></i>{{ __('Gantt') }}</a>
        <a href="{{ $tabUrl('map') }}" class="{{ $tab === 'map' ? 'active' : '' }}"><i class="fa fa-map-marked-alt mr-1"></i>{{ __('Map') }}<small>{{ $layerCount }}</small></a>
        <a href="{{ $tabUrl('baselines') }}" class="{{ $tab === 'baselines' ? 'active' : '' }}"><i class="fa fa-flag mr-1"></i>{{ __('Baselines') }}<small>{{ $baselines->count() }}</small></a>
    </nav>

    @include('work-schedule.tab-' . $tab)
</div>
@include('recruitment.partials.submit-js')
@endsection

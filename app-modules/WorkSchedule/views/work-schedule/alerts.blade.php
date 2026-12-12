@extends('layouts.app')

{{-- Schedule & Map -> Alerts (TeamController::alerts): late forecasts, overdue work, leave clashes, overbooked people and
     long blockers on the running projects the user can see. Mark as seen (back when it changes); send to the bell. --}}
@section('content')
@include('recruitment.partials.styles')
@include('work-schedule.styles')
@include('work-schedule.team-styles')
@php
    use AppModules\WorkSchedule\Services\WorkAlerts;
    $fmt = company()->date_format;
    $tile = fn ($k) => route('work-schedule.alerts', array_filter(['type' => $type === $k ? null : $k, 'project' => $projectId ?: null, 'show' => $show !== 'new' ? $show : null]));
    $tr = fn ($text, $params) => __($text, array_map(fn ($v) => (string) $v, $params));
    $newKeys = $alerts->where('seen', false)->pluck('key')->values();
@endphp
<div class="content-wrapper ws-page" data-swap-links>

    <form method="GET" action="{{ route('work-schedule.alerts') }}" id="rc-filter-form" class="bg-white rounded b-shadow-4 p-3 mb-3">
        <div class="row align-items-end">
            <div class="col-md-3 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Alert') }}</label>
                <select name="type" class="form-control select-picker">
                    <option value="">{{ __('Any') }}</option>
                    @foreach (WorkAlerts::TYPES as $k => [$l])<option value="{{ $k }}" @selected($type === $k)>{{ __($l) }}</option>@endforeach
                </select></div>
            <div class="col-md-5 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Project') }}</label>
                <select name="project" class="form-control select-picker" data-live-search="true">
                    <option value="">{{ __('All running projects') }}</option>
                    @foreach ($projectList as $p)<option value="{{ $p->id }}" @selected($projectId === $p->id)>{{ $p->project_name }}</option>@endforeach
                </select></div>
            <div class="col-md-4 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Show') }}</label>
                <select name="show" class="form-control select-picker">
                    @foreach (['new' => 'New', 'seen' => 'Seen', 'all' => 'All'] as $k => $l)<option value="{{ $k }}" @selected($show === $k)>{{ __($l) }}</option>@endforeach
                </select></div>
        </div>
    </form>

    <div class="d-inline-flex" data-rc-bar data-no-bar style="gap: 8px">
        <a href="{{ route('work-schedule.index') }}" class="btn btn-secondary"><i class="fa fa-calendar-alt mr-1"></i>{{ __('Schedule & Map') }}</a>
        @if ($newKeys->isNotEmpty())
            <a href="javascript:;" class="btn btn-secondary" id="wt-all-seen"><i class="fa fa-check-double mr-1"></i>{{ __('Mark all as seen') }}</a>
        @endif
        @if ($canSend)
            <a href="javascript:;" class="btn btn-primary" id="wt-send"><i class="fa fa-bell mr-1"></i>{{ __('Send to the bell') }}</a>
        @endif
    </div>

    <div class="wt-tiles">
        @foreach (WorkAlerts::TYPES as $k => [$l, $icon, $tone])
            <a href="{{ $tile($k) }}" class="ws-tile {{ $type === $k ? 'is-on' : '' }}" style="--c: {{ $tone === 'red' ? '#b42318' : '#b54708' }}">
                <span><i class="fa {{ $icon }} mr-1"></i>{{ __($l) }}</span><b>{{ $counts[$k] ?? 0 }}</b></a>
        @endforeach
    </div>

    <div class="wt-alerts">
        @forelse ($alerts->take(300) as $a)
            <div class="wt-alert {{ $a->seen ? 'is-seen' : '' }}">
                <span class="wt-ic is-{{ $a->tone }}"><i class="fa {{ WorkAlerts::TYPES[$a->type][1] }}"></i></span>
                <span style="min-width: 0">
                    <b>{{ $tr($a->title, $a->params) }}</b>
                    <small>{{ $tr($a->text, $a->params) }}</small>
                </span>
                <span class="wt-act">
                    <a href="{{ $a->url }}" class="btn btn-secondary btn-sm {{ in_array($a->type, ['overdue', 'blocked', 'overload'], true) ? 'openRightModal' : '' }}">{{ __('Open') }}</a>
                    <a href="javascript:;" class="btn btn-sm {{ $a->seen ? 'btn-secondary' : 'btn-outline-secondary' }} wt-seen" data-key="{{ $a->key }}" data-undo="{{ $a->seen ? 1 : 0 }}"
                       title="{{ $a->seen ? __('Back to new') : __('Mark as seen') }}"><i class="fa {{ $a->seen ? 'fa-undo' : 'fa-check' }}"></i></a>
                </span>
            </div>
        @empty
            <div class="ws-empty"><i class="fa fa-check-circle d-block"></i>
                {{ $show === 'seen' ? __('Nothing marked as seen.') : __('No alerts. Every running project is on track, with its work on time and its people free enough.') }}
                @if ($show === 'new' && $seenCount)<div class="f-12 mt-2"><a href="{{ route('work-schedule.alerts', ['show' => 'seen']) }}">{{ __(':count seen', ['count' => $seenCount]) }}</a></div>@endif
            </div>
        @endforelse
        @if ($alerts->count() > 300)<div class="f-12 text-dark-grey py-2">{{ __('and :v1 more', ['v1' => $alerts->count() - 300]) }}</div>@endif
    </div>
    <p class="f-12 text-dark-grey mt-2">{{ __('Each morning the alerts also go to the bell of the project admin and the people concerned, once each. A seen alert comes back when it changes.') }}</p>
</div>
@include('recruitment.partials.submit-js')
<script>
    $(function () {
        var seenUrl = @json(route('work-schedule.alerts.seen'));
        $('.wt-seen').on('click', function () { wsPost(seenUrl, { keys: [$(this).data('key')], undo: $(this).data('undo') }); });
        $('#wt-all-seen').on('click', function () { wsPost(seenUrl, { keys: @json($newKeys) }); });
        $('#wt-send').on('click', function () { wsPost(@json(route('work-schedule.alerts.send')), {}, function () {}); });
    });
</script>
@endsection

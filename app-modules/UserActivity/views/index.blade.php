@extends('layouts.app')

{{-- HR -> User Activity: who was on and what they did, day by day; pick a person for every action from sign-in to sign-out. --}}
@section('content')
@include('crm::partials.styles')
@php
    use AppModules\UserActivity\Services\ActivityLog;
    use AppModules\UserActivity\Http\Controllers\UserActivityController as UA;
    use Carbon\Carbon;
    $tz = company()->timezone ?: 'Asia/Kolkata';
    $fmt = company()->date_format;
    $keep = array_filter(request()->only(['person', 'from', 'to', 'module', 'device', 'search']) + ['from' => $from, 'to' => $to]);
    $to_ = fn (array $q) => route('user-activity.index', array_filter($q + $keep));
    $filtering = request()->anyFilled(['person', 'module', 'device', 'search']) || $from !== Carbon::now($tz)->toDateString() || $to !== $from;
    $groupColours = ['sign' => '#039855', 'pages' => '#175cd3', 'clicks' => '#475467', 'changes' => '#dc6803', 'downloads' => '#155eef'];
    $hm = fn ($m) => $m >= 60 ? intdiv($m, 60) . ' ' . __('h') . ' ' . str_pad($m % 60, 2, '0', STR_PAD_LEFT) . ' ' . __('m') : $m . ' ' . __('m');
@endphp
<style>
    .ua-tag { display: inline-flex; align-items: center; gap: 6px; font-size: 12.5px; font-weight: 600; color: var(--c); white-space: nowrap; }
    .ua-tag::before { content: ''; width: 8px; height: 8px; border-radius: 50%; background: var(--c); }
    .ua-dot { width: 8px; height: 8px; border-radius: 50%; background: var(--c); display: inline-block; }
    .ua-day-head td { background: #f4f5f7; font-weight: 600; font-size: 13px; color: #344054; }
    .ua-days { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 12px; margin-bottom: 14px; }
    .ua-day { background: #fff; border: 1px solid #e4e7ec; border-radius: 12px; padding: 12px 14px; }
    .ua-day h6 { font-size: 13.5px; font-weight: 700; margin: 0 0 8px; color: #101828; }
    .ua-day dl { display: grid; grid-template-columns: auto 1fr; gap: 3px 10px; margin: 0; font-size: 12.5px; }
    .ua-day dt { color: #667085; font-weight: 500; }
    .ua-day dd { margin: 0; color: #101828; }
    .ua-num { font-variant-numeric: tabular-nums; }
    .ua-detail { max-width: 420px; word-break: break-word; }
    .ua-metrics { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; margin: 14px 0; }
    .ua-metric { background: #fff; border: 1px solid #e4e7ec; border-radius: 12px; padding: 12px 16px; display: flex; flex-direction: column; gap: 2px; min-width: 0; }
    .ua-metric span { font-size: 12.5px; color: #667085; font-weight: 500; }
    .ua-metric b { font-size: 22px; font-weight: 700; color: #101828; line-height: 1.3; }
    .ua-metric small { font-size: 12px; color: #667085; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
</style>
<div class="content-wrapper" data-swap-links>
    <form method="GET" action="{{ route('user-activity.index') }}" id="user-activity-filter" class="bg-white rounded b-shadow-4 p-3 mb-3">
        @if ($show)<input type="hidden" name="show" value="{{ $show }}">@endif
        <div class="row align-items-end">
            <div class="col-md-3 col-12 mb-2 rc-col-wide"><label class="f-13 text-dark-grey mb-1">{{ __('Employee') }}</label>
                <select name="person" class="form-control select-picker" data-live-search="true" data-size="8" onchange="PageSwap.submit(this.form)"><option value="">{{ __('Everyone') }}</option>
                    @foreach ($people as $p)<option value="{{ $p->id }}" data-subtext="{{ $p->code }}" @selected((string) $person === (string) $p->id)>{{ $p->name }}{{ $p->status !== 'active' ? ' (' . __('inactive') . ')' : '' }}</option>@endforeach</select></div>
            <div class="col-md-2 col-6 mb-2 rc-col-wide"><label class="f-13 text-dark-grey mb-1">{{ __('From') }}</label><input type="date" name="from" value="{{ $from }}" class="form-control f-14" onchange="PageSwap.submit(this.form)"></div>
            <div class="col-md-2 col-6 mb-2 rc-col-wide"><label class="f-13 text-dark-grey mb-1">{{ __('To') }}</label><input type="date" name="to" value="{{ $to }}" class="form-control f-14" onchange="PageSwap.submit(this.form)"></div>
            <div class="col-md-2 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Module') }}</label>
                <select name="module" class="form-control select-picker" data-live-search="true" data-size="10" onchange="PageSwap.submit(this.form)"><option value="">{{ __('All') }}</option>
                    @foreach ($modules as $mo)<option value="{{ $mo }}" @selected($module === $mo)>{{ __t($mo) }}</option>@endforeach</select></div>
            <div class="col-md-2 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Device') }}</label>
                <select name="device" class="form-control select-picker" onchange="PageSwap.submit(this.form)"><option value="">{{ __('All') }}</option>
                    @foreach ($devices as $d)<option value="{{ $d }}" @selected(request('device') === $d)>{{ __t($d) }}</option>@endforeach</select></div>
            <div class="col-md-3 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Search') }}</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control f-14" placeholder="{{ __('Page, button, file') }}"></div>
        </div>
    </form>

    <a href="{{ route('user-activity.settings') }}" class="btn btn-secondary rounded f-14 openRightModal"><i class="fa fa-cog mr-1"></i>{{ __('Settings') }}</a>

    {{-- simple metrics: time in the portal today and this month (everyone, or the person picked) --}}
    <div class="ua-metrics">
        <div class="ua-metric"><span>{{ __('Time today') }}</span><b class="ua-num">{{ $hm($metrics['today']) }}</b>
            <small>{{ $person ? __('In the portal today') : __('People on today: :v1', ['v1' => $metrics['people_today']]) }}</small></div>
        <div class="ua-metric"><span>{{ __('Time this month') }}</span><b class="ua-num">{{ $hm($metrics['month']) }}</b>
            <small>{{ $metrics['month_label'] }}</small></div>
        @if ($person)
            <div class="ua-metric"><span>{{ __('Days active this month') }}</span><b class="ua-num">{{ $metrics['days_month'] }}</b>
                <small>{{ __('Days with any activity') }}</small></div>
        @else
            <div class="ua-metric"><span>{{ __('People on this month') }}</span><b class="ua-num">{{ $metrics['people_month'] }}</b>
                <small>{{ __('Signed in at least once') }}</small></div>
        @endif
        <div class="ua-metric"><span>{{ __('Average a day') }}</span><b class="ua-num">{{ $hm($metrics['average']) }}</b>
            <small>{{ $person ? __('On days active this month') : ($metrics['top'] ? __('Most today: :v1 (:v2)', ['v1' => $metrics['top']['name'], 'v2' => $hm($metrics['top']['minutes'])]) : __('Per person, on days active')) }}</small></div>
    </div>

    <div class="crm-chips">
        <a href="{{ $to_([]) }}" class="crm-chip {{ $show ? '' : 'is-active' }}">{{ __('All') }} <b>{{ number_format($total) }}</b></a>
        @foreach (ActivityLog::GROUPS as $key => [$label])
            <a href="{{ $to_(['show' => $key]) }}" class="crm-chip {{ $show === $key ? 'is-active' : '' }}"><span class="ua-dot" style="--c: {{ $groupColours[$key] }}"></span>{{ __t($label) }} <b>{{ number_format($counts[$key]) }}</b></a>
        @endforeach
        <a href="{{ $to_(['show' => $show, 'format' => 'xlsx', 'export' => 1]) }}" class="crm-chip no-swap ml-auto" download><i class="fa fa-file-excel"></i>{{ __('Excel') }}</a>
        <a href="{{ $to_(['show' => $show, 'format' => 'csv', 'export' => 1]) }}" class="crm-chip no-swap" download>CSV</a>
    </div>

    @if ($person)
        {{-- one person: the day cards, then every action in order --}}
        <div class="d-flex align-items-center mb-2">
            <h5 class="mb-0 f-16 f-w-600">{{ $who->name ?? ('#' . $person) }} @if ($who?->code)<span class="crm-muted f-13">· {{ $who->code }}</span>@endif</h5>
            <a href="{{ route('user-activity.index', array_filter(['from' => $from, 'to' => $to, 'module' => $module, 'device' => request('device')])) }}" class="ml-3 f-13">{{ __('Back to everyone') }}</a>
        </div>
        @if ($days->isNotEmpty())
            <div class="ua-days">
                @foreach ($days as $d)
                    <div class="ua-day">
                        <h6>{{ Carbon::parse($d->day)->translatedFormat($fmt . ' (D)') }}</h6>
                        <dl>
                            <dt>{{ __('First action') }}</dt><dd class="ua-num">{{ $d->first->format('h:i A') }}</dd>
                            <dt>{{ __('Last action') }}</dt><dd class="ua-num">{{ $d->last->format('h:i A') }}</dd>
                            <dt>{{ __('Active time') }}</dt><dd class="ua-num">{{ $hm($d->active_minutes) }}</dd>
                            <dt>{{ __('Logins') }}</dt><dd class="ua-num">{{ (int) $d->logins }}@if ($d->failed) · <span class="text-danger">{{ __(':v1 failed', ['v1' => (int) $d->failed]) }}</span>@endif</dd>
                            <dt>{{ __('Pages') }}</dt><dd class="ua-num">{{ (int) $d->pages }}</dd>
                            <dt>{{ __('Clicks') }}</dt><dd class="ua-num">{{ (int) $d->clicks }}</dd>
                            <dt>{{ __('Saves') }} / {{ __('Deletes') }}</dt><dd class="ua-num">{{ (int) $d->saves }} / {{ (int) $d->deletes }}</dd>
                            <dt>{{ __('Downloads') }}</dt><dd class="ua-num">{{ (int) $d->downloads }}</dd>
                            <dt>{{ __('Devices') }}</dt><dd>@foreach ($d->devices as $c)<div>{{ UA::deviceLabel($c) }} @if ($c->ip)<span class="crm-muted">{{ $c->ip }}</span>@endif</div>@endforeach</dd>
                        </dl>
                    </div>
                @endforeach
            </div>
        @endif

        <div class="crm-card rc-list-card">
            <div class="table-responsive"><table class="crm-table">
                <thead><tr><th>{{ __('Time') }}</th><th>{{ __('Action') }}</th><th>{{ __('Module') }}</th><th>{{ __('Page') }}</th><th>{{ __('Details') }}</th><th>{{ __('Device') }}</th><th>{{ __('IP') }}</th></tr></thead>
                <tbody>
                    @php $list = $rows->getCollection()->values(); $lastDay = null; @endphp
                    @forelse ($list as $i => $r)
                        @php
                            $at = Carbon::parse($r->at, 'UTC')->timezone($tz);
                            // "left the page" just before the next page opened is a normal page change, not leaving
                            $next = $list[$i + 1] ?? null;
                            if ($r->kind == ActivityLog::LEAVE && $next && strtotime($next->at) - strtotime($r->at) <= 15) { continue; }
                            [, $label, $colour] = ActivityLog::KINDS[$r->kind] ?? ['', $r->kind, '#667085'];
                        @endphp
                        @if ($lastDay !== $at->toDateString())
                            @php $lastDay = $at->toDateString(); @endphp
                            <tr class="ua-day-head"><td colspan="7">{{ $at->translatedFormat($fmt . ' (l)') }}</td></tr>
                        @endif
                        <tr>
                            <td class="text-nowrap ua-num">{{ $at->format('h:i:s A') }}</td>
                            <td><span class="ua-tag" style="--c: {{ $colour }}">{{ __t($label) }}</span>@if ($r->status && $r->status >= 400)<div class="text-danger f-12">{{ __('Refused') }} ({{ $r->status }})</div>@endif</td>
                            <td class="f-13 text-nowrap">{{ __t(UA::moduleOf($r->page, $moduleMap)) }}</td>
                            <td class="f-13">{{ UA::pageLabel($r->page, $pageNames) }}</td>
                            <td class="f-13 ua-detail">{{ $r->detail ?: '--' }}</td>
                            <td class="f-13 text-nowrap">{{ UA::deviceLabel($r) }}</td>
                            <td class="f-13 crm-muted text-nowrap">{{ $r->ip ?: '--' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><x-cards.no-record icon="history" message="{{ __('No activity for this person in these dates.') }}" /></td></tr>
                    @endforelse
                </tbody>
            </table></div>
            @include('recruitment.partials.list-footer', ['paginator' => $rows])
        </div>
    @else
        {{-- everyone: one line per person and day --}}
        <div class="crm-card rc-list-card">
            <div class="table-responsive"><table class="crm-table">
                <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Employee') }}</th><th>{{ __('First action') }}</th><th>{{ __('Last action') }}</th><th>{{ __('Active time') }}</th>
                    <th class="text-right">{{ __('Pages') }}</th><th class="text-right">{{ __('Clicks') }}</th><th class="text-right">{{ __('Saves') }}</th><th class="text-right">{{ __('Deletes') }}</th>
                    <th class="text-right">{{ __('Downloads') }}</th><th>{{ __('Devices') }}</th></tr></thead>
                <tbody>
                    @forelse ($rows as $d)
                        <tr>
                            <td class="text-nowrap">{{ Carbon::parse($d->day)->translatedFormat($fmt) }}</td>
                            <td><a href="{{ route('user-activity.index', array_filter(['person' => $d->user_id, 'from' => $d->day, 'to' => $d->day, 'module' => $module, 'device' => request('device')])) }}" class="text-dark f-w-500">{{ $d->name }}</a>
                                @if ($d->code)<div class="crm-muted">{{ $d->code }}</div>@endif</td>
                            <td class="text-nowrap ua-num">{{ $d->first->format('h:i A') }}@if ($d->logins)<div class="crm-muted f-12">{{ __('Logins') }}: {{ (int) $d->logins }}</div>@endif</td>
                            <td class="text-nowrap ua-num">{{ $d->last->format('h:i A') }}@if ($d->logouts)<div class="crm-muted f-12">{{ __('Logged out') }}</div>@endif</td>
                            <td class="text-nowrap ua-num">{{ $hm($d->active_minutes) }}</td>
                            <td class="text-right ua-num">{{ (int) $d->pages }}</td>
                            <td class="text-right ua-num">{{ (int) $d->clicks }}</td>
                            <td class="text-right ua-num">{{ (int) $d->saves }}</td>
                            <td class="text-right ua-num {{ $d->deletes ? 'text-danger f-w-600' : '' }}">{{ (int) $d->deletes }}</td>
                            <td class="text-right ua-num">{{ (int) $d->downloads }}</td>
                            <td class="f-13">@foreach ($d->devices->take(3) as $c)<div class="text-nowrap">{{ UA::deviceLabel($c) }} @if ($c->ip)<span class="crm-muted">{{ $c->ip }}</span>@endif</div>@endforeach
                                @if ($d->failed)<div class="text-danger f-12">{{ __(':v1 failed', ['v1' => (int) $d->failed]) }}</div>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="11"><x-cards.no-record icon="history" message="{{ $filtering || $show ? __('Nothing matches these filters.') : __('No activity yet today. Every sign-in, page, click, save, delete and download shows here.') }}" /></td></tr>
                    @endforelse
                </tbody>
            </table></div>
            @include('recruitment.partials.list-footer', ['paginator' => $rows])
        </div>
    @endif
    <div class="crm-muted f-12 mt-2">{{ __('Kept for :v1 days. Active time counts the gaps between actions, a gap over 10 minutes not counted.', ['v1' => $settings->keep_days]) }}</div>
</div>
@include('recruitment.partials.standard-bar', ['form' => '#user-activity-filter', 'active' => $filtering, 'searchLabel' => __('Search activity')])
@endsection

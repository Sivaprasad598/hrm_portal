@extends('layouts.app')

{{-- Recruitment -> Recruitment Reports (ReportController): the applications of a period and how far they got --}}
@section('content')
@include('recruitment.partials.styles')
@php
    $r = $report;
    $fmt = company()->date_format;
    $pct = fn ($n, $of) => $of ? round($n * 100 / $of) : 0;
    $q = array_filter(['period' => $period, 'department_id' => $departmentId, 'position_id' => $positionId]);
@endphp
<style>
    .rp-card { background: #fff; border-radius: 10px; box-shadow: 0 1px 2px rgba(16, 24, 40, .08); padding: 18px 20px; height: 100%; }
    .rp-card h5 { font-size: 15px; font-weight: 600; margin: 0 0 4px; }
    .rp-sub { font-size: 12.5px; color: #667085; margin: 0 0 14px; }
    .rp-tiles { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 12px; margin-bottom: 16px; }
    .rp-tile { background: #fff; border-radius: 10px; box-shadow: 0 1px 2px rgba(16, 24, 40, .08); padding: 14px 16px; }
    .rp-tile span { display: block; font-size: 12.5px; color: #667085; }
    .rp-tile b { display: block; font-size: 24px; font-weight: 600; line-height: 1.3; }
    .rp-bar-row { display: grid; grid-template-columns: minmax(110px, 34%) 1fr 84px; align-items: center; gap: 10px; padding: 5px 0; font-size: 13px; }
    .rp-bar-row:hover { background: rgba(102, 112, 133, .06); }
    .rp-track i { display: block; height: 14px; min-width: 2px; border-radius: 0 4px 4px 0; background: var(--epic-blue, #cb6b4f); }
    .rp-num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .rp-num small { color: #667085; margin-left: 4px; }
    .rp-months { display: flex; align-items: flex-end; gap: 8px; height: 170px; border-bottom: 1px solid #e4e7ec; }
    .rp-months > div { flex: 1 1 0; min-width: 0; height: 100%; display: flex; flex-direction: column; justify-content: flex-end; align-items: center; font-size: 12px; }
    .rp-months i { display: block; width: 100%; max-width: 34px; border-radius: 4px 4px 0 0; background: var(--epic-blue, #cb6b4f); }
    .rp-month-names { display: flex; gap: 8px; font-size: 11.5px; color: #667085; padding-top: 6px; }
    .rp-month-names span { flex: 1 1 0; min-width: 0; text-align: center; overflow: hidden; white-space: nowrap; }
    .rp-card table td, .rp-card table th { font-size: 13px; padding: 8px 10px; }
    .rp-card table .n { text-align: right; font-variant-numeric: tabular-nums; }
    body.dark-theme .rp-card, body.dark-theme .rp-tile { background: #111827; }
    body.dark-theme .rp-months { border-color: #374151; }
</style>
<div class="content-wrapper" data-swap-links>
    <form method="GET" action="{{ route('recruitment.reports') }}" id="rc-filter-form" class="bg-white rounded b-shadow-4 p-3 mb-3">
        <div class="row align-items-end">
            <div class="col-md-4 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Period') }}</label>
                <select name="period" class="form-control select-picker">
                    @foreach (\AppModules\RecruitPlus\Http\Controllers\ReportController::PERIODS as $key => $label)
                        <option value="{{ $key }}" @selected($period === $key)>{{ __t($label) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Division') }}</label>
                <select name="department_id" class="form-control select-picker" data-live-search="true" data-size="8">
                    <option value="">{{ __('All') }}</option>
                    @include('departments.partials.tree-options', ['departments' => $departments, 'selected' => $departmentId])
                </select>
            </div>
            <div class="col-md-4 col-12 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Position') }}</label>
                <select name="position_id" class="form-control select-picker" data-live-search="true" data-size="8">
                    <option value="">{{ __('All') }}</option>
                    @foreach ($positions as $position)
                        <option value="{{ $position->id }}" @selected($positionId === $position->id)>{{ $position->title }} ({{ $position->code }})</option>
                    @endforeach
                </select>
            </div>
        </div>
    </form>
    <a href="{{ route('recruitment.reports.excel', $q) }}" class="btn btn-secondary rounded f-14" data-rc-bar><i class="fa fa-file-excel mr-1"></i>{{ __('Excel') }}</a>

    <p class="f-13 text-dark-grey">{{ __('Applications received from :v1 to :v2, and how far they have got up to today.', ['v1' => $from->format($fmt), 'v2' => $to->format($fmt)]) }}</p>

    <div class="rp-tiles">
        @foreach ([
            [__('Applications'), $r['total'], __(':v1 still active', ['v1' => $r['active']])],
            [__('Joined'), $r['joined'], __(':v1% of applications', ['v1' => $pct($r['joined'], $r['total'])])],
            [__('Offers sent'), $r['offers'], __(':v1 accepted', ['v1' => $r['accepted']])],
            [__('Offer acceptance'), $r['acceptance'] === null ? '--' : $r['acceptance'] . '%', __('of :v1 answered or expired', ['v1' => $r['answered']])],
            [__('Average time to join'), $r['days'] === null ? '--' : __(':v1 days', ['v1' => $r['days']]), __('from application to joining')],
            [__('Open positions now'), $r['open'], __('whatever the period')],
        ] as [$label, $value, $sub])
            <div class="rp-tile"><span>{{ $label }}</span><b>{{ $value }}</b><span>{{ $sub }}</span></div>
        @endforeach
    </div>

    <div class="row">
        <div class="col-lg-6 mb-3">
            <div class="rp-card">
                <h5>{{ __('How far applications get') }}</h5>
                <p class="rp-sub">{{ __('Everyone who reached the stage, also those rejected later') }}</p>
                @foreach ($r['funnel'] as $stage => $n)
                    <div class="rp-bar-row">
                        <span>{{ __t($stage === 'new' ? 'Applied' : \App\Models\JobApplication::STAGES[$stage][0]) }}</span>
                        <span class="rp-track"><i style="width: {{ $pct($n, $r['total']) }}%"></i></span>
                        <span class="rp-num">{{ $n }} <small>{{ $pct($n, $r['total']) }}%</small></span>
                    </div>
                @endforeach
            </div>
        </div>
        <div class="col-lg-6 mb-3">
            <div class="rp-card">
                <h5>{{ __('Applications by month') }}</h5>
                <p class="rp-sub">{{ __('By the month they were received') }}</p>
                @php $top = max(1, $r['months']->max('total')); @endphp
                <div class="rp-months">
                    @foreach ($r['months'] as $m => $x)
                        @php $name = \Carbon\Carbon::createFromFormat('!Y-m', $m)->translatedFormat('M Y'); @endphp
                        <div title="{{ __(':v1: :v2 applications, :v3 of them joined', ['v1' => $name, 'v2' => $x['total'], 'v3' => $x['joined']]) }}">
                            <span>{{ $x['total'] }}</span><i style="height: {{ round($x['total'] * 130 / $top) }}px"></i>
                        </div>
                    @endforeach
                </div>
                <div class="rp-month-names">
                    @foreach ($r['months'] as $m => $x)<span>{{ \Carbon\Carbon::createFromFormat('!Y-m', $m)->translatedFormat('M') }}</span>@endforeach
                </div>
            </div>
        </div>

        @foreach ([[__('By position'), $r['positions'], true], [__('By source'), $r['sources'], false]] as [$title, $rows, $byPosition])
            <div class="col-12 mb-3">
                <div class="rp-card">
                    <h5 class="mb-3">{{ $title }}</h5>
                    <div class="table-responsive">
                        <table class="table mb-0">
                            <thead><tr>
                                <th>{{ $byPosition ? __('Position') : __('Source') }}</th>
                                @foreach ([__('Applications'), __('Reached interview'), __('Offered'), __('Joined'), __('Rejected'), __('Still active')] as $h)<th class="n">{{ $h }}</th>@endforeach
                            </tr></thead>
                            <tbody>
                                @forelse ($rows as $x)
                                    <tr>
                                        <td>
                                            @if ($byPosition && $x['id'])
                                                <a href="{{ route('job-positions.show', $x['id']) }}" class="text-darkest-grey">{{ $x['label'] ?? '#' . $x['id'] }}</a> <span class="text-dark-grey f-12">{{ $x['code'] }}</span>
                                            @else
                                                {{ $byPosition ? __('Unassigned') : __t($x['label']) }}
                                            @endif
                                        </td>
                                        <td class="n">{{ $x['total'] }}</td><td class="n">{{ $x['interview'] }}</td><td class="n">{{ $x['offered'] }}</td>
                                        <td class="n">{{ $x['joined'] }}</td><td class="n">{{ $x['rejected'] }}</td><td class="n">{{ $x['active'] }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="text-dark-grey">{{ __('No applications in this period.') }}</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endforeach

        <div class="col-lg-5 mb-3">
            <div class="rp-card">
                <h5 class="mb-3">{{ __('Why candidates were rejected') }}</h5>
                @php $most = max(1, $r['reasons']->max() ?? 1); @endphp
                @forelse ($r['reasons'] as $reason => $n)
                    <div class="rp-bar-row">
                        <span class="text-break">{{ __m(__t((string) $reason)) }}</span>
                        <span class="rp-track"><i style="width: {{ $pct($n, $most) }}%"></i></span>
                        <span class="rp-num">{{ $n }}</span>
                    </div>
                @empty
                    <p class="f-13 text-dark-grey mb-0">{{ __('No one was rejected in this period.') }}</p>
                @endforelse
            </div>
        </div>
        <div class="col-lg-7 mb-3">
            <div class="rp-card">
                <h5>{{ __('Interviewers') }}</h5>
                <p class="rp-sub">{{ __('Interviews in the period, and the ones still waiting for a scorecard or marks') }}</p>
                <div class="table-responsive">
                    <table class="table mb-0">
                        <thead><tr><th>{{ __('Name') }}</th><th class="n">{{ __('Interviews') }}</th><th class="n">{{ __('Scorecards given') }}</th><th class="n">{{ __('Waiting') }}</th><th class="n">{{ __('Average rating') }}</th></tr></thead>
                        <tbody>
                            @forelse ($r['interviewers'] as $x)
                                <tr>
                                    <td>{{ $x['name'] }}</td><td class="n">{{ $x['interviews'] }}</td><td class="n">{{ $x['given'] }}</td>
                                    <td class="n">@if ($x['pending'])<b><i class="fa fa-clock mr-1"></i>{{ $x['pending'] }}</b>@else 0 @endif</td>
                                    <td class="n">{{ $x['rating'] ? $x['rating'] . ' / 5' : '--' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-dark-grey">{{ __('No interviews in this period.') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@include('recruitment.partials.standard-bar', ['form' => '#rc-filter-form', 'active' => request()->filled('period') || $departmentId || $positionId])
@endsection

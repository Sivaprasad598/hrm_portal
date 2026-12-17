@extends('layouts.app')

@section('content')
@include('crm::partials.styles')
@include('crmengage::styles')
@php
    use AppModules\CrmEngage\Services\Dashboards;
    $money = fn ($v) => Dashboards::money((float) $v);
    $h = $headline;
    $url = fn ($extra) => route('crm.dashboard', array_filter(array_merge(request()->except(['page']), $extra), fn ($v) => $v !== null && $v !== ''));
    $periods = ['this_month' => 'This month', 'last_month' => 'Last month', 'this_quarter' => 'This quarter', 'last_quarter' => 'Last quarter', 'fy' => 'This financial year', 'custom' => 'Custom'];
@endphp
<div class="content-wrapper" data-swap-links>
    <div class="d-flex flex-wrap align-items-center mb-2" style="gap: 10px">
        <div class="crm-tabs mb-0 mr-auto" style="border-bottom: 0">
            <a href="{{ $url(['tab' => 'overview']) }}" class="{{ $tab === 'overview' ? 'is-active' : '' }}">{{ __('Overview') }}</a>
            <a href="{{ $url(['tab' => 'sources']) }}" class="{{ $tab === 'sources' ? 'is-active' : '' }}">{{ __('Lead source quality') }}</a>
            @foreach (['pipeline' => 'Pipeline', 'accounts' => 'Account growth', 'delivery' => 'Delivery', 'finance' => 'Finance', 'vendors' => 'Vendor registrations'] as $k => $v)
                @if ($more[$k])<a href="{{ $url(['tab' => $k]) }}" class="{{ $tab === $k ? 'is-active' : '' }}">{{ __t($v) }}</a>@endif
            @endforeach
            @if ($scope === 'all')<a href="{{ $url(['tab' => 'team']) }}" class="{{ $tab === 'team' ? 'is-active' : '' }}">{{ __('Team') }}</a>@endif
            @if ($hasTenders)<a href="{{ $url(['tab' => 'tenders']) }}" class="{{ $tab === 'tenders' ? 'is-active' : '' }}">{{ __('Tenders') }}</a>@endif
        </div>
        <a href="{{ route('crm.targets') }}" class="btn btn-secondary rounded f-14"><i class="fa fa-bullseye mr-1"></i>{{ __('Targets') }}</a>
    </div>

    <form method="GET" action="{{ route('crm.dashboard') }}" id="eg-dash-filter" class="bg-white rounded b-shadow-4 p-3 mb-3 d-flex flex-wrap align-items-end" style="gap: 12px">
        <input type="hidden" name="tab" value="{{ $tab }}">
        @if ($tab === 'sources')<input type="hidden" name="by" value="{{ $by }}">@endif
        <div>
            <label class="f-13 text-dark-grey mb-1 d-block">{{ __('Period') }}</label>
            <select name="period" class="form-control" style="min-width: 180px" onchange="this.value === 'custom' ? $('#eg-custom').css('display', 'flex') : PageSwap.submit(this.form)">
                @foreach ($periods as $k => $v)<option value="{{ $k }}" @selected($period === $k)>{{ __t($v) }}</option>@endforeach
            </select>
        </div>
        <div id="eg-custom" class="align-items-end" style="gap: 8px; display: {{ $period === 'custom' ? 'flex' : 'none' }}">
            <div><label class="f-13 text-dark-grey mb-1 d-block">{{ __('From') }}</label><input type="date" name="from" class="form-control" value="{{ $from->toDateString() }}"></div>
            <div><label class="f-13 text-dark-grey mb-1 d-block">{{ __('To') }}</label><input type="date" name="to" class="form-control" value="{{ $to->toDateString() }}"></div>
            <button class="btn btn-primary" style="height: 38px">{{ __('Show') }}</button>
        </div>
        @if ($scope === 'all' && !in_array($tab, ['team', 'delivery', 'finance'], true))
            <div>
                <label class="f-13 text-dark-grey mb-1 d-block">{{ __('Sales person') }}</label>
                <select name="person" class="form-control" style="min-width: 200px" onchange="PageSwap.submit(this.form)">
                    <option value="">{{ __('Whole team') }}</option>
                    @foreach ($people as $p)<option value="{{ $p->id }}" @selected((string) request('person') === (string) $p->id)>{{ $p->name }}</option>@endforeach
                </select>
            </div>
        @endif
        <div class="crm-muted ml-auto pb-2">{{ $from->translatedFormat('d M Y') }} - {{ $to->translatedFormat('d M Y') }}{{ $scope === 'owned' ? ' · ' . __('your own figures') : '' }}</div>
    </form>

    @if ($tab === 'tenders')
        @include('crmengage::dashboard.tenders')
    @elseif ($fg)
        @include('crmengage::dashboard.' . $tab)
    @else
    <div class="eg-kpi">
        <div class="eg-stat"><b>{{ $h['leads'] }}</b><span>{{ __('Leads added') }}</span></div>
        <div class="eg-stat is-green"><b>{{ $h['rate'] }}%</b><span>{{ __('Qualified (:v1)', ['v1' => $h['qualified']]) }}</span></div>
        <div class="eg-stat"><b>{{ $h['converted'] }}</b><span>{{ __('Converted · :v1', ['v1' => $money($h['converted_value'])]) }}</span></div>
        <div class="eg-stat"><b>{{ $h['open'] }}</b><span>{{ __('Open now · :v1', ['v1' => $money($h['open_value'])]) }}</span></div>
        <div class="eg-stat {{ $h['overdue'] ? 'is-red' : '' }}"><b>{{ $h['overdue'] }}</b><span>{{ __('Follow-ups overdue · :v1 stale', ['v1' => $h['stale']]) }}</span></div>
    </div>
    @endif

    @if ($tab === 'overview')
        <div class="eg-grid2">
            <div class="crm-card"><div class="crm-card-head"><h5>{{ __('Open leads by stage') }}</h5><p>{{ __('The funnel as it stands now.') }}</p></div>
                <div class="crm-card-body eg-bars">
                    @php $max = max(1, collect($funnel)->max('n')); @endphp
                    @foreach ($funnel as $f)
                        <a class="eg-bar text-dark" href="{{ route('crm.leads.index', ['status' => $f['status']] + ($only ? ['owner' => $only] : [])) }}">
                            <span>{{ __t($f['label']) }}</span><span class="t"><span style="width: {{ round($f['n'] / $max * 100) }}%; --c: {{ $f['colour'] }}"></span></span><b>{{ $f['n'] }}</b></a>
                    @endforeach
                </div>
            </div>
            <div class="crm-card"><div class="crm-card-head"><h5>{{ __('Leads per month') }}</h5><p>{{ __('Added (grey) and how many of them qualified (colour), last 6 months.') }}</p></div>
                <div class="crm-card-body">
                    @php $tmax = max(1, collect($trend)->max('leads')); @endphp
                    <div class="eg-cols">
                        @foreach ($trend as $t)
                            <div title="{{ __(':v1 added, :v2 qualified', ['v1' => $t['leads'], 'v2' => $t['qualified']]) }}">
                                <b class="text-dark">{{ $t['leads'] }}</b>
                                <div class="c"><i style="height: {{ round(($t['leads'] - $t['qualified']) / $tmax * 100) }}%"></i><i class="q" style="height: {{ round($t['qualified'] / $tmax * 100) }}%"></i></div>
                                <span>{{ __t($t['label']) }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
            <div class="crm-card"><div class="crm-card-head"><h5>{{ __('Best sources') }}</h5><p>{{ __('Leads in the period and the share that qualified.') }} <a href="{{ $url(['tab' => 'sources']) }}">{{ __('All sources') }}</a></p></div>
                <div class="crm-card-body eg-bars">
                    @php $smax = max(1, collect($bySource)->max('leads')); @endphp
                    @forelse ($bySource as $s)
                        <div class="eg-bar"><span>{{ __t($s['label']) }}</span><span class="t"><span style="width: {{ round($s['leads'] / $smax * 100) }}%"></span></span><b>{{ $s['leads'] }} · {{ $s['rate'] }}%</b></div>
                    @empty
                        <p class="crm-muted mb-0">{{ __('No leads in this period.') }}</p>
                    @endforelse
                </div>
            </div>
            <div class="crm-card"><div class="crm-card-head"><h5>{{ $only && $only !== (int) user()->id ? ($teamRow['name'] ?? '') : __('Your') }} {{ __('quarter') }}</h5><p>{{ __(':v1 · target vs value of the POs', ['v1' => $quarterLabel]) }}</p></div>
                <div class="crm-card-body">
                    @if ($teamRow)
                        @if ($teamRow['target'])
                            <div class="eg-bar mb-2"><span>{{ __('Achieved') }}</span><span class="t"><span style="width: {{ min(100, $teamRow['pct']) }}%; --c: {{ $teamRow['pct'] >= 100 ? '#12b76a' : '#f79009' }}"></span></span><b>{{ $teamRow['pct'] }}%</b></div>
                            <div class="crm-muted">{{ __(':v1 of :v2 · balance :v3', ['v1' => $money($teamRow['achieved']), 'v2' => $money($teamRow['target']), 'v3' => $money(max(0, $teamRow['target'] - $teamRow['achieved']))]) }}</div>
                        @else
                            <p class="crm-muted">{{ __('No target set for this quarter. :v1', ['v1' => $canTargets ? __('Set it under Targets.') : '']) }}</p>
                            <div class="crm-muted">{{ __('POs this quarter: :v1', ['v1' => $money($teamRow['achieved'])]) }}</div>
                        @endif
                        <div class="d-flex flex-wrap mt-3" style="gap: 18px">
                            <div><b>{{ $teamRow['open'] }}</b> <span class="crm-muted">{{ __('open leads') }}</span></div>
                            <div><b>{{ $mine['opps'] }}</b> <span class="crm-muted">{{ __('open opportunities') }} · {{ $money($mine['opps_value']) }}</span></div>
                            <div><b>{{ $mine['tenders'] }}</b> <span class="crm-muted">{{ __('open tenders') }}</span></div>
                            <div><b class="{{ $mine['due'] ? 'text-danger' : '' }}">{{ $mine['due'] }}</b> <span class="crm-muted">{{ __('follow-ups due') }}</span></div>
                            <div><b class="{{ $teamRow['overdue'] ? 'text-danger' : '' }}">{{ $teamRow['overdue'] }}</b> <span class="crm-muted">{{ __('overdue') }}</span></div>
                            <div><b>{{ $teamRow['activities'] }}</b> <span class="crm-muted">{{ __('activities (30 days)') }}</span></div>
                            <div><b>{{ $teamRow['meetings'] }}</b> <span class="crm-muted">{{ __('meetings held (30 days)') }}</span></div>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @endif

    @if ($tab === 'sources')
        <div class="crm-chips">
            @foreach (['source' => 'Source', 'procurement_type' => 'Procurement type', 'service_line' => 'Service line', 'campaign' => 'Campaign', 'utm_source' => 'Website ad source'] as $k => $v)
                <a href="{{ $url(['by' => $k]) }}" class="crm-chip {{ $by === $k ? 'is-active' : '' }}">{{ __t($v) }}</a>
            @endforeach
        </div>
        <div class="crm-card rc-list-card">
            <div class="table-responsive">
                <table class="crm-table">
                    <thead><tr><th>{{ __t(['source' => 'Source', 'procurement_type' => 'Procurement type', 'service_line' => 'Service line', 'campaign' => 'Campaign', 'utm_source' => 'Ad source'][$by]) }}</th>
                        <th class="text-right">{{ __('Leads') }}</th><th class="text-right">{{ __('Qualified') }}</th><th>{{ __('Qualified rate') }}</th><th class="text-right">{{ __('Converted') }}</th><th class="text-right">{{ __('Converted value') }}</th>
                        <th class="text-right">{{ __('Opportunities') }}</th><th class="text-right">{{ __('Won value') }}</th>
                        <th class="text-right">{{ __('Disqualified') }}</th><th class="text-right">{{ __('Avg fit') }}</th></tr></thead>
                    <tbody>
                        @forelse ($rows as $r)
                            <tr><td class="f-w-500">{{ __t($r['label']) }}</td><td class="text-right">{{ $r['leads'] }}</td><td class="text-right">{{ $r['qualified'] }}</td>
                                <td style="min-width: 160px"><div class="eg-bar" style="grid-template-columns: 1fr auto"><span class="t"><span style="width: {{ $r['rate'] }}%; --c: #12b76a"></span></span><b>{{ $r['rate'] }}%</b></div></td>
                                <td class="text-right">{{ $r['converted'] }}</td><td class="text-right">{{ $money($r['value']) }}</td><td class="text-right">{{ $fromLeads[$r['key']]['opps'] ?? 0 }}</td><td class="text-right">{{ ($fromLeads[$r['key']]['won'] ?? 0) ? $fromLeads[$r['key']]['won'] . ' · ' . $money($fromLeads[$r['key']]['won_value']) : '--' }}</td><td class="text-right">{{ $r['disqualified'] }}</td><td class="text-right">{{ $r['fit'] }}</td></tr>
                        @empty
                            <tr><td colspan="10" class="text-center crm-muted py-4">{{ __('No leads in this period.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if ($tab === 'team')
        <div class="crm-card rc-list-card">
            <div class="crm-card-head"><h5>{{ __('The team') }}</h5><p>{{ __('Open work now, activity in the last 30 days, and :v1 against target.', ['v1' => $quarterLabel]) }}</p></div>
            <div class="table-responsive">
                <table class="crm-table">
                    <thead><tr><th>{{ __('Sales person') }}</th><th class="text-right">{{ __('Open leads') }}</th><th class="text-right">{{ __('Overdue') }}</th><th class="text-right">{{ __('Activities (30d)') }}</th>
                        <th class="text-right">{{ __('Meetings (30d)') }}</th><th class="text-right">{{ __('POs (qtr)') }}</th><th>{{ __('Target') }}</th></tr></thead>
                    <tbody>
                        @forelse ($team as $p)
                            <tr>
                                <td class="f-w-500"><a href="{{ route('crm.dashboard', ['person' => $p['id'], 'period' => $period]) }}" class="text-dark">{{ $p['name'] }}</a></td>
                                <td class="text-right"><a href="{{ route('crm.leads.index', ['owner' => $p['id']]) }}">{{ $p['open'] }}</a></td>
                                <td class="text-right {{ $p['overdue'] ? 'text-danger f-w-500' : '' }}">{{ $p['overdue'] }}</td>
                                <td class="text-right">{{ $p['activities'] }}</td><td class="text-right">{{ $p['meetings'] }}</td>
                                <td class="text-right">{{ $p['converted'] }} · {{ $money($p['achieved']) }}</td>
                                <td style="min-width: 200px">
                                    @if ($p['target'])
                                        <div class="eg-bar" style="grid-template-columns: 1fr auto"><span class="t"><span style="width: {{ min(100, $p['pct']) }}%; --c: {{ $p['pct'] >= 100 ? '#12b76a' : '#f79009' }}"></span></span><b>{{ $p['pct'] }}% of {{ $money($p['target']) }}</b></div>
                                    @else<span class="crm-muted">{{ __('No target') }}</span>@endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center crm-muted py-4">{{ __('No sales people yet (Sales Person / Sales Manager roles).') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
@endsection

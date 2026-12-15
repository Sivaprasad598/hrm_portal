@extends('layouts.app')

@section('content')
@include('crm::partials.styles')
@include('crmopportunities::opportunities.styles')
@php
    use AppModules\CrmOpportunities\Services\Opportunities;
    use AppModules\Crm\Support\Options;
    $fmt = company()->date_format;
    $today = now(company()->timezone)->toDateString();
    $q = fn (array $extra) => route('crm.opportunities.index', array_filter(array_merge(request()->except(['page', 'stage', 'due']), $extra), fn ($v) => $v !== null && $v !== ''));
    $stage = request('stage', 'open');
    $filtering = request()->anyFilled(['owner', 'line', 'month', 'type', 'search']);
    $s = $summary;
    $money = fn ($v) => class_exists(\AppModules\CrmEngage\Services\Dashboards::class) ? \AppModules\CrmEngage\Services\Dashboards::money((float) $v) : '₹' . number_format((float) $v);
@endphp
<div class="content-wrapper" data-swap-links>
    <form method="GET" action="{{ route('crm.opportunities.index') }}" id="op-filter" class="bg-white rounded b-shadow-4 p-3 mb-3">
        @foreach (['stage', 'due'] as $keep)
            @if (request($keep))<input type="hidden" name="{{ $keep }}" value="{{ request($keep) }}">@endif
        @endforeach
        <div class="row align-items-end">
            <div class="col-md-2 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Owner') }}</label>
                <select name="owner" class="form-control select-picker" data-live-search="true" data-size="8"><option value="">{{ __('All') }}</option>
                    @foreach ($owners as $o)<option value="{{ $o->id }}" @selected((string) request('owner') === (string) $o->id)>{{ $o->name }}</option>@endforeach</select></div>
            <div class="col-md-2 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Service line') }}</label>
                <select name="line" class="form-control select-picker"><option value="">{{ __('All') }}</option>
                    @foreach (Options::choices('service_line') + ['multiple' => __('Multiple')] as $k => $v)<option value="{{ $k }}" @selected(request('line') === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="col-md-2 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Type') }}</label>
                <select name="type" class="form-control select-picker"><option value="">{{ __('All') }}</option>
                    @foreach (Options::choices('opportunity_type') as $k => $v)<option value="{{ $k }}" @selected(request('type') === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="col-md-2 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Expected close') }}</label>
                <select name="month" class="form-control select-picker"><option value="">{{ __('Any month') }}</option>
                    @foreach ($months as $m)<option value="{{ $m }}" @selected(request('month') === $m)>{{ \Carbon\Carbon::createFromFormat('Y-m-d', $m . '-01')->translatedFormat('M Y') }}</option>@endforeach</select></div>
            <div class="col-md-4 col-12 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Search') }}</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control f-14" placeholder="{{ __('Name, OPP-, account') }}"></div>
        </div>
    </form>

    @if ($canAdd)<a href="{{ route('crm.opportunities.create') }}" class="btn btn-primary rounded f-14 openRightModal mb-3"><i class="fa fa-plus mr-1"></i>{{ __('New opportunity') }}</a>@endif
    @include('crmopportunities::opportunities.pending')

    <div class="op-kpis">
        <div class="op-kpi"><b>{{ $s['open'] }}</b><span>{{ __('Open opportunities') }}</span></div>
        <div class="op-kpi"><b>{{ $money($s['value']) }}</b><span>{{ __('Pipeline value (INR)') }}</span></div>
        <div class="op-kpi"><b>{{ $money($s['weighted']) }}</b><span>{{ __('Weighted (value × probability)') }}</span></div>
        <a href="{{ $q(['due' => 'overdue']) }}" class="op-kpi text-reset"><b class="{{ $s['overdue'] ? 'text-danger' : '' }}">{{ $s['overdue'] }}</b><span>{{ __('Next step overdue') }}</span></a>
        <div class="op-kpi"><b class="text-success">{{ $money($s['won']) }}</b><span>{{ __('Won this year (:v1)', ['v1' => $s['won_count']]) }}</span></div>
        <div class="op-kpi"><b>{{ $s['win_rate'] !== null ? $s['win_rate'] . '%' : '--' }}</b><span>{{ __('Win rate (last 12 months)') }}</span></div>
    </div>

    <div class="crm-chips">
        <a href="{{ $q(['stage' => 'open']) }}" class="crm-chip {{ $stage === 'open' && !request('due') ? 'is-active' : '' }}">{{ __('app.open') }} <b>{{ collect($counts)->only(Opportunities::OPEN)->sum() }}</b></a>
        @foreach (Opportunities::STAGES as $key => [$label, $colour])
            <a href="{{ $q(['stage' => $key]) }}" class="crm-chip {{ $stage === $key ? 'is-active' : '' }}"><span style="display:inline-block;width:8px;height:8px;border-radius:50%;background: {{ $colour }}"></span>{{ __t($label) }} <b>{{ $counts[$key] ?? 0 }}</b></a>
        @endforeach
        <a href="{{ $q(['stage' => 'all']) }}" class="crm-chip {{ $stage === 'all' ? 'is-active' : '' }}">{{ __('All') }} <b>{{ array_sum($counts) }}</b></a>
        <a href="{{ route('crm.opportunities.board', request()->only(['owner', 'line', 'month', 'search'])) }}" class="crm-chip ml-auto"><i class="fa fa-columns"></i>{{ __('Board') }}</a>
        <a href="{{ route('crm.quotes.index') }}" class="crm-chip"><i class="fa fa-file-invoice"></i>{{ __('Quotes') }}</a>
        <a href="{{ route('crm.opportunities.export', request()->only(['owner', 'line', 'month', 'type', 'search'])) }}" class="crm-chip" download><i class="fa fa-file-excel"></i>{{ __('Export') }}</a>
    </div>

    <div class="crm-card rc-list-card">
        <div class="table-responsive">
            <table class="crm-table">
                <thead><tr><th>{{ __('Opportunity') }}</th><th>{{ __('Account') }}</th><th>{{ __('Stage') }}</th><th class="text-right">{{ __('Value · expected') }}</th><th>{{ __('Expected close') }}</th><th>{{ __('Owner') }}</th><th>{{ __('Next step') }}</th></tr></thead>
                <tbody>
                    @forelse ($opportunities as $o)
                        @php $late = in_array($o->stage, Opportunities::OPEN, true) && $o->next_step_date && $o->next_step_date < $today; @endphp
                        <tr>
                            <td><a href="{{ route('crm.opportunities.show', $o->id) }}" class="openRightModal text-dark f-w-500">{{ $o->name }}</a>
                                <div class="crm-muted">{{ $o->number }} · {{ Options::show('opportunity_type', $o->opp_type) }}{{ $o->service_line ? ' · ' . Opportunities::lineLabel($o->service_line) : '' }}</div></td>
                            <td>{{ $o->client_name ?: '--' }}@if ($o->client_code)<div class="crm-muted">{{ $o->client_code }}</div>@endif</td>
                            <td><span class="op-stage" style="--c: {{ Opportunities::STAGES[$o->stage][1] ?? '#667085' }}">{{ __t(Opportunities::label($o->stage)) }}</span>
                                <div class="crm-muted">{{ $o->probability }}%</div></td>
                            <td class="text-right text-nowrap">{{ $o->currency }} {{ number_format((float) $o->estimated_value) }}
                                <div class="crm-muted">{{ number_format(Opportunities::expected($o)) }}</div></td>
                            <td class="text-nowrap">{{ $o->expected_close_date ? \Carbon\Carbon::parse($o->expected_close_date)->translatedFormat($fmt) : '--' }}</td>
                            <td>{{ $o->owner_name ?: '--' }}</td>
                            <td>{{ $o->next_step ?: '--' }}<div class="{{ $late ? 'text-danger f-w-500 f-12' : 'crm-muted' }}">{{ $o->next_step_date ? \Carbon\Carbon::parse($o->next_step_date)->translatedFormat($fmt) . ($late ? ' · ' . __('overdue') : '') : '' }}</div></td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><x-cards.no-record icon="handshake" message="{{ $filtering || request('due') ? __('No opportunity matches these filters.') : __('No opportunities yet. Converting a lead or winning a tender makes one; or add it here.') }}" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('recruitment.partials.list-footer', ['paginator' => $opportunities])
    </div>
</div>
@include('recruitment.partials.standard-bar', ['form' => '#op-filter', 'active' => $filtering, 'searchLabel' => 'Search opportunities'])
@endsection

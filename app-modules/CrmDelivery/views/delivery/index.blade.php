@extends('layouts.app')

@section('content')
@include('crm::partials.styles')
@include('crmopportunities::opportunities.styles')
@include('crmdelivery::delivery.styles')
@php
    use AppModules\CrmDelivery\Services\Delivery;
    use AppModules\Crm\Support\Options;
    $fmt = company()->date_format;
    $d = fn ($v) => $v ? \Carbon\Carbon::parse($v)->translatedFormat($fmt) : null;
    $q = fn (array $extra) => route('crm.delivery.index', array_filter(array_merge(request()->except(['page', 'show']), $extra), fn ($v) => $v !== null && $v !== ''));
    $show = request('show', 'running');
    $fields = ['line', 'client', 'pe', 'office', 'priority', 'from', 'to', 'search'];
    $filtering = request()->anyFilled($fields);
    $file = fn ($format) => route('crm.delivery.export', array_filter(request()->only(array_merge($fields, ['show'])) + ['show' => $show, 'format' => $format]));
@endphp
<div class="content-wrapper" data-swap-links>
    <form method="GET" action="{{ route('crm.delivery.index') }}" id="dl-filter" class="bg-white rounded b-shadow-4 p-3 mb-3">
        <input type="hidden" name="show" value="{{ $show }}">
        <div class="row align-items-end dl-filters">
            <div class="col-md-3 col-12 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Service line') }}</label>
                <select name="line" class="form-control select-picker"><option value="">{{ __('All') }}</option>
                    @foreach (Options::choices('service_line') as $k => $v)<option value="{{ $k }}" @selected(request('line') === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="col-md-3 col-12 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Client') }}</label>
                <select name="client" class="form-control select-picker" data-live-search="true" data-size="8"><option value="">{{ __('All') }}</option>
                    @foreach ($clients as $c)<option value="{{ $c->id }}" @selected((string) request('client') === (string) $c->id)>{{ $c->name }}</option>@endforeach</select></div>
            <div class="col-md-3 col-12 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Project engineer') }}</label>
                <select name="pe" class="form-control select-picker" data-live-search="true" data-size="8"><option value="">{{ __('All') }}</option>
                    @foreach ($engineers as $u)<option value="{{ $u->id }}" @selected((string) request('pe') === (string) $u->id)>{{ $u->name }}</option>@endforeach</select></div>
            <div class="col-md-3 col-12 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Office') }}</label>
                <select name="office" class="form-control select-picker"><option value="">{{ __('All') }}</option>
                    @foreach (Options::choices('office_location') as $k => $v)<option value="{{ $k }}" @selected(request('office') === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="col-md-3 col-12 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Priority') }}</label>
                <select name="priority" class="form-control select-picker"><option value="">{{ __('All') }}</option>
                    @foreach (Options::choices('project_priority') as $k => $v)<option value="{{ $k }}" @selected(request('priority') === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="col-md-3 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Started from') }}</label><input type="date" name="from" class="form-control f-14" value="{{ request('from') }}"></div>
            <div class="col-md-3 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Started to') }}</label><input type="date" name="to" class="form-control f-14" value="{{ request('to') }}"></div>
            <div class="col-md-3 col-12 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Search') }}</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control f-14" placeholder="{{ __('Project, number, client, PO no.') }}"></div>
        </div>
    </form>

    <div class="crm-chips">
        <a href="{{ $q(['show' => 'running']) }}" class="crm-chip {{ $show === 'running' ? 'is-active' : '' }}">{{ __('Running') }} <b>{{ $counts['running'] }}</b></a>
        <a href="{{ $q(['show' => 'delayed']) }}" class="crm-chip {{ $show === 'delayed' ? 'is-active' : '' }}"><i class="fa fa-clock text-danger"></i>{{ __('Delayed') }} <b>{{ $counts['delayed'] }}</b></a>
        @foreach (Delivery::STATUSES as $key => [$label, $colour])
            @if ($counts[$key] || $show === $key)<a href="{{ $q(['show' => $key]) }}" class="crm-chip {{ $show === $key ? 'is-active' : '' }}"><span class="dl-dot" style="background: {{ $colour }}"></span>{{ __t($label) }} <b>{{ $counts[$key] }}</b></a>@endif
        @endforeach
        <a href="{{ $q(['show' => 'all']) }}" class="crm-chip {{ $show === 'all' ? 'is-active' : '' }}">{{ __('All') }} <b>{{ $counts['all'] }}</b></a>
        <span class="ml-auto"></span>
        @if ($canImport)<a href="{{ route('crm.delivery.import') }}" class="crm-chip"><i class="fa fa-file-import"></i>{{ __('Import register') }}</a>@endif
        <a href="{{ $file('xlsx') }}" class="crm-chip no-swap" download><i class="fa fa-file-excel"></i>{{ __('Excel') }}</a>
        <a href="{{ $file('csv') }}" class="crm-chip no-swap" download>CSV</a>
    </div>

    <div class="crm-card rc-list-card">
        <div class="table-responsive">
            <table class="crm-table">
                <thead><tr><th>{{ __('Project') }}</th><th>{{ __('Client') }}</th><th>{{ __('Status') }}</th><th>{{ __('Progress') }}</th><th>{{ __('Scheduled') }}</th><th>{{ __('Engineer') }}</th><th class="text-right">{{ __('Contract value') }}</th></tr></thead>
                <tbody>
                    @forelse ($rows as $r)
                        @php $s = Delivery::status($r); $late = Delivery::delayed($r); $cor = $cors[$r->id] ?? 0; @endphp
                        <tr>
                            <td><a href="{{ route('crm.delivery.show', $r->id) }}" class="openRightModal text-dark f-w-500">{{ $r->project_short_code ?: '#' . $r->id }}</a>
                                <div class="crm-muted">{{ \Illuminate\Support\Str::limit($r->project_name, 55) }}</div></td>
                            <td>{{ $r->client_name ?: '--' }}<div class="crm-muted">{{ $r->client_code }}{{ $r->client_po_number || $r->po_ref ? ' · PO ' . ($r->client_po_number ?: $r->po_ref) : '' }}</div></td>
                            <td><span class="op-stage" style="--c: {{ Delivery::STATUSES[$s][1] }}">{{ __t(Delivery::STATUSES[$s][0]) }}</span>
                                @if ($r->sub_status && $s === 'in_progress')<div class="crm-muted">{{ __t(Delivery::SUB[$r->sub_status] ?? $r->sub_status) }}</div>@endif</td>
                            <td style="min-width: 110px"><div class="dl-bar"><span style="width: {{ (int) $r->completion_percent }}%"></span></div><div class="crm-muted">{{ (int) $r->completion_percent }}%</div></td>
                            <td class="text-nowrap">{{ $r->per_client ? __('Per client') : ($d($r->deadline) ?: '--') }}
                                @if ($late)<div><span class="op-flag" data-f="overdue">{{ __('Delayed') }}</span>@if (!$r->delay_reason)<span class="crm-muted">{{ __('no reason yet') }}</span>@endif</div>@endif</td>
                            <td>{{ $r->pe_name ?: '--' }}<div class="crm-muted">{{ Options::show('project_priority', $r->priority) }}{{ $r->office ? ' · ' . Options::show('office_location', $r->office) : '' }}</div></td>
                            <td class="text-right text-nowrap">{{ $r->awarded_amount !== null ? Delivery::code($r) . ' ' . \AppModules\Crm\Support\Money::num((float) $r->awarded_amount + $cor, 2, Delivery::code($r)) : '--' }}
                                @if ($cor)<div class="crm-muted">{{ __('with change orders :v1', ['v1' => ($cor > 0 ? '+' : '') . \AppModules\Crm\Support\Money::num($cor, 0, Delivery::code($r))]) }}</div>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><x-cards.no-record icon="layer-group" message="{{ $filtering ? __('No project matches these filters.') : __('No projects here yet. A project is made when a PO is recorded.') }}" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('recruitment.partials.list-footer', ['paginator' => $rows])
    </div>
</div>
@include('recruitment.partials.standard-bar', ['form' => '#dl-filter', 'active' => $filtering, 'searchLabel' => 'Search projects'])
@endsection

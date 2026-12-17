@extends('layouts.app')

@section('content')
@include('crm::partials.styles')
@include('crmopportunities::opportunities.styles')
@php
    use AppModules\CrmOpportunities\Services\Opportunities;
    use AppModules\Crm\Support\Options;
    $fmt = company()->date_format;
    $money = fn ($v) => class_exists(\AppModules\CrmEngage\Services\Dashboards::class) ? \AppModules\CrmEngage\Services\Dashboards::money((float) $v) : '₹' . \AppModules\Crm\Support\Money::num((float) $v);
@endphp
<div class="content-wrapper" data-swap-links>
    <form method="GET" action="{{ route('crm.opportunities.board') }}" id="op-board-filter" class="bg-white rounded b-shadow-4 p-3 mb-3">
        <div class="row align-items-end">
            <div class="col-md-3 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Owner') }}</label>
                <select name="owner" class="form-control select-picker" data-live-search="true" data-size="8"><option value="">{{ __('All') }}</option>
                    @foreach ($owners as $o)<option value="{{ $o->id }}" @selected((string) request('owner') === (string) $o->id)>{{ $o->name }}</option>@endforeach</select></div>
            <div class="col-md-3 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Service line') }}</label>
                <select name="line" class="form-control select-picker"><option value="">{{ __('All') }}</option>
                    @foreach (Options::choices('service_line') + ['multiple' => __('Multiple')] as $k => $v)<option value="{{ $k }}" @selected(request('line') === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="col-md-3 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Expected close') }}</label>
                <select name="month" class="form-control select-picker"><option value="">{{ __('Any month') }}</option>
                    @foreach ($months as $m)<option value="{{ $m }}" @selected(request('month') === $m)>{{ \Carbon\Carbon::createFromFormat('Y-m-d', $m . '-01')->translatedFormat('M Y') }}</option>@endforeach</select></div>
            <div class="col-md-3 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Search') }}</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control f-14" placeholder="{{ __('Name, OPP-, account') }}"></div>
        </div>
    </form>

    <div class="d-flex flex-wrap align-items-center mb-3" style="gap: 8px">
        @if ($canAdd)<a href="{{ route('crm.opportunities.create') }}" class="btn btn-primary rounded f-14 openRightModal"><i class="fa fa-plus mr-1"></i>{{ __('New opportunity') }}</a>@endif
        <a href="{{ route('crm.opportunities.index', request()->only(['owner', 'line', 'month', 'search'])) }}" class="btn btn-secondary rounded f-14"><i class="fa fa-list mr-1"></i>{{ __('List') }}</a>
        <a href="{{ route('crm.quotes.index') }}" class="btn btn-secondary rounded f-14"><i class="fa fa-file-invoice mr-1"></i>{{ __('Quotes') }}</a>
        <span class="crm-muted">{{ __('Drag a card to move it; each move opens its stage-gate form. Closed columns show the last 90 days. Values in INR.') }}</span>
    </div>
    @include('crmopportunities::opportunities.pending')
    <a href="#" id="op-panel-link" class="openRightModal d-none">{{ __('open') }}</a>
    <div class="rc-board op-board">
        @foreach ($columns as $stage => $col)
            <div class="rc-col {{ $col['count'] ? '' : 'rc-col--empty' }}" data-status="{{ $stage }}" style="--lane: {{ $col['colour'] }}">
                <div class="rc-col-head d-block">
                    <div class="d-flex align-items-center"><b class="f-13">{{ __t($col['label']) }}</b><span class="crm-count ml-auto">{{ $col['count'] }}</span></div>
                    <div class="op-col-sum">{{ $money($col['value']) }}@if (in_array($stage, Opportunities::OPEN, true)) · {{ __('weighted') }} {{ $money($col['weighted']) }}@endif</div>
                </div>
                <div class="rc-col-body">
                    @forelse ($col['cards'] as $o)
                        <div class="rc-card" draggable="{{ isset($allowed[$o->stage]) ? 'true' : 'false' }}" data-id="{{ $o->id }}" data-status="{{ $o->stage }}" data-url="{{ route('crm.opportunities.show', $o->id) }}">
                            <div class="f-13 f-w-500">{{ $o->name }}</div>
                            <div class="crm-muted">{{ $o->number }} · {{ $o->client_name ?: '--' }}</div>
                            <div class="crm-muted">{{ $o->currency }} {{ \AppModules\Crm\Support\Money::num((float) $o->estimated_value, 0, $o->currency) }} · {{ $o->probability }}%{{ $o->service_line ? ' · ' . Opportunities::lineLabel($o->service_line) : '' }}</div>
                            <div class="crm-muted">{{ $o->owner_name }}{{ $o->expected_close_date ? ' · ' . __('close') . ' ' . \Carbon\Carbon::parse($o->expected_close_date)->translatedFormat('d M') : '' }}</div>
                            @foreach ($flags[$o->id] ?? [] as $f)<span class="op-flag" data-f="{{ $f }}">{{ $f === 'overdue' ? __('Next step overdue') : __('No activity') }}</span>@endforeach
                        </div>
                    @empty
                        <div class="rc-empty">{{ __('No opportunities') }}</div>
                    @endforelse
                </div>
            </div>
        @endforeach
    </div>
</div>
@include('recruitment.partials.standard-bar', ['form' => '#op-board-filter', 'active' => request()->anyFilled(['owner', 'line', 'month', 'search']), 'searchLabel' => 'Search opportunities'])
<script>
    $(function () {
        var allowed = @json($allowed), dragged = null;
        var openPanel = function (url) { var a = $('#op-panel-link'); a.attr('href', url); a[0].click(); };
        $('.op-board').on('click', '.rc-card', function (e) { e.preventDefault(); openPanel($(this).data('url')); });
        $('.op-board').on('dragstart', '.rc-card[draggable=true]', function (e) { dragged = $(this); e.originalEvent.dataTransfer.setData('text/plain', dragged.data('id')); })
            .on('dragend', '.rc-card', function () { $('.rc-col').removeClass('rc-drop'); });
        $('.op-board .rc-col').on('dragover', function (e) {
            if (!dragged) { return; }
            var to = $(this).data('status'), from = dragged.data('status');
            if (to !== from && (allowed[from] || []).indexOf(to) !== -1) { e.preventDefault(); $(this).addClass('rc-drop'); }
        }).on('dragleave', function () { $(this).removeClass('rc-drop'); }).on('drop', function (e) {
            e.preventDefault(); $(this).removeClass('rc-drop');
            if (!dragged) { return; }
            var id = dragged.data('id'), to = $(this).data('status'); dragged = null;
            openPanel('{{ url('account/crm/opportunities') }}/' + id + '/move/' + to);
        });
    });
</script>
@endsection

@extends('layouts.app')

@section('content')
@include('crm::partials.styles')
@include('crmleads::leads.styles')
@include('recruitment.partials.styles')
@php
    use AppModules\CrmLeads\Services\Leads;
    use AppModules\Crm\Support\Options;
    $fmt = company()->date_format;
    $today = now(company()->timezone)->toDateString();
    $threshold = \AppModules\Crm\Support\CrmSettings::int('fit_threshold', 60);
    $filtering = request()->anyFilled(['owner', 'line', 'search']);
    // moves that need their own small form (reason, date, sales owner): opened as a panel when dropped there
    $withForm = ['qualified', 'nurture', 'disqualified', 'returned'];
@endphp
<style>
    .ld-board .rc-col { --lane: var(--c); }
    .ld-board .rc-card { cursor: grab; }
    .ld-board .rc-card.is-dragging { opacity: .5; }
    .ld-board .rc-col.rc-drop { background: color-mix(in srgb, var(--c) 10%, #fff); border-color: var(--c); }
    .ld-card-top { display: flex; justify-content: space-between; gap: 8px; }
    .ld-card-name { font-weight: 600; font-size: 13.5px; color: var(--epic-text, #1d2939); }
    .ld-card-meta { font-size: 12px; color: #667085; margin-top: 2px; }
    .ld-card-next { font-size: 12px; margin-top: 6px; }
    .ld-card-next.is-late { color: #d92d20; }
</style>
<div class="content-wrapper" data-swap-links>
    <form method="GET" action="{{ route('crm.leads.board') }}" id="ld-board-filter" class="bg-white rounded b-shadow-4 p-3 mb-3">
        <div class="row align-items-end">
            <div class="col-md-3 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Owner') }}</label>
                <select name="owner" class="form-control select-picker" data-live-search="true" data-size="8">
                    <option value="">{{ __('All') }}</option>
                    @foreach ($owners as $o)<option value="{{ $o->id }}" @selected((string) request('owner') === (string) $o->id)>{{ $o->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-3 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Service line') }}</label>
                <select name="line" class="form-control select-picker">
                    <option value="">{{ __('All') }}</option>
                    @foreach (Options::choices('service_line') as $k => $v)<option value="{{ $k }}" @selected(request('line') === $k)>{{ $v }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-6 col-12 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Search') }}</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control f-14" placeholder="{{ __('Company, person, LD-') }}">
            </div>
        </div>
    </form>

    @if ($canAdd)
        <a href="{{ route('crm.leads.create') }}" class="btn btn-primary rounded f-14 openRightModal"><i class="fa fa-plus mr-1"></i>{{ __('Add Lead') }}</a>
    @endif
    <a href="{{ route('crm.leads.index') }}" class="openRightModal d-none" id="ld-panel-link" aria-hidden="true"></a>

    <div class="crm-chips">
        <a href="{{ route('crm.leads.index', request()->only(['owner', 'line', 'search'])) }}" class="crm-chip"><i class="fa fa-list"></i>{{ __('List') }}</a>
        <span class="crm-chip is-active"><i class="fa fa-columns"></i>{{ __('Board') }}</span>
        <span class="crm-muted ml-2 align-self-center">{{ __('Drag a card to move it. Closed columns show the last 90 days.') }}</span>
    </div>

    @php
        // CRM engage: how fresh each open card is (green / amber / red edge)
        $engage = class_exists(\AppModules\CrmEngage\Services\Engage::class);
        $touch = $engage ? \AppModules\CrmEngage\Services\Engage::lastTouch(collect($columns)->pluck('cards')->flatten(1)->pluck('id')->all()) : [];
    @endphp
    @if ($engage)
        @include('crmengage::styles')
        <style>.ld-board .rc-card.eg-ageing { border-left: 3px solid #f79009; } .ld-board .rc-card.eg-cold { border-left: 3px solid #f04438; }</style>
    @endif
    <div class="rc-board ld-board">
        @foreach ($columns as $status => $col)
            <div class="rc-col {{ $col['count'] ? '' : 'rc-col--empty' }}" data-status="{{ $status }}" style="--c: {{ $col['colour'] }}">
                <div class="rc-col-head">
                    <b class="f-13">{{ __t($col['label']) }}</b>
                    <span class="crm-count">{{ $col['count'] }}</span>
                </div>
                <div class="rc-col-body">
                    @forelse ($col['cards'] as $l)
                        @php
                            $late = $l->next_action_date && $l->next_action_date < $today && in_array($l->status, Leads::OPEN, true);
                            [$band, $days] = $engage && in_array($l->status, Leads::OPEN, true) ? \AppModules\CrmEngage\Services\Engage::band($touch[$l->id] ?? null, $l->created_at) : [null, 0];
                        @endphp
                        <div class="rc-card {{ $band && $band !== 'fresh' ? 'eg-' . $band : '' }}" title="{{ $band ? \AppModules\CrmEngage\Services\Engage::bandLabel($band, $days) : '' }}" draggable="{{ in_array($l->status, Leads::OPEN, true) ? 'true' : 'false' }}" data-id="{{ $l->id }}" data-status="{{ $l->status }}"
                             data-url="{{ route('crm.leads.show', $l->id) }}">
                            <div class="ld-card-top">
                                <span class="ld-card-name">{{ $l->company_name }}</span>
                                <span class="ld-score {{ $l->fit_score >= $threshold ? 'is-ok' : '' }}">{{ $l->fit_score }}</span>
                            </div>
                            <div class="ld-card-meta">{{ $l->number }} · {{ Leads::name($l) }} · {{ Leads::lines()[$l->service_line] ?? $l->service_line }}</div>
                            <div class="ld-card-meta">{{ $l->owner_name ?: '--' }}{{ $l->estimated_value !== null ? ' · ' . $l->currency . ' ' . \AppModules\Crm\Support\Money::num((float) $l->estimated_value, 0, $l->currency) : '' }}
                                @if ($l->handoff_status === 'pending') · <span class="text-warning">{{ __('waiting acceptance') }}</span>@endif</div>
                            @if (in_array($l->status, Leads::OPEN, true) && $l->next_action)
                                <div class="ld-card-next {{ $late ? 'is-late' : '' }}"><i class="fa fa-flag mr-1"></i>{{ $l->next_action }} · {{ \Carbon\Carbon::parse($l->next_action_date)->translatedFormat($fmt) }}</div>
                            @endif
                        </div>
                    @empty
                        <div class="rc-empty">{{ __('No leads') }}</div>
                    @endforelse
                    @if ($col['count'] > $per)
                        <a href="{{ route('crm.leads.index', ['status' => $status] + request()->only(['owner', 'line', 'search'])) }}" class="d-block text-center f-13 py-2">{{ __('+:v1 more in the list', ['v1' => $col['count'] - $per]) }}</a>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
</div>
@include('recruitment.partials.standard-bar', ['form' => '#ld-board-filter', 'active' => $filtering, 'searchLabel' => 'Search the board'])
<script>
    $(function () {
        var withForm = @json($withForm), allowed = @json(collect(Leads::STATUSES)->map(fn ($s) => $s[2])), dragged = null;
        var openPanel = function (url) { var a = $('#ld-panel-link'); a.attr('href', url); a[0].click(); };

        $('.ld-board').on('click', '.rc-card', function (e) { e.preventDefault(); openPanel($(this).data('url')); });
        $('.ld-board').on('dragstart', '.rc-card[draggable=true]', function (e) {
            dragged = $(this); dragged.addClass('is-dragging');
            e.originalEvent.dataTransfer.setData('text/plain', dragged.data('id'));
        }).on('dragend', '.rc-card', function () { $(this).removeClass('is-dragging'); $('.rc-col').removeClass('rc-drop'); });
        $('.ld-board .rc-col').on('dragover', function (e) {
            if (!dragged) { return; }
            var to = $(this).data('status'), from = dragged.data('status');
            if (to !== from && ((allowed[from] || []).indexOf(to) !== -1)) { e.preventDefault(); $(this).addClass('rc-drop'); }
        }).on('dragleave', function () { $(this).removeClass('rc-drop'); })
          .on('drop', function (e) {
            e.preventDefault();
            $(this).removeClass('rc-drop');
            if (!dragged) { return; }
            var id = dragged.data('id'), to = $(this).data('status');
            dragged = null;
            if (to === 'converted') { openPanel('{{ url('account/crm/leads') }}/' + id + '/convert'); return; }
            if (withForm.indexOf(to) !== -1) { openPanel('{{ url('account/crm/leads') }}/' + id + '/move/' + to); return; }
            $.easyAjax({ url: '{{ url('account/crm/leads') }}/' + id + '/move', type: 'POST', blockUI: true,
                data: { _token: '{{ csrf_token() }}', to: to },
                success: function (r) { PageSwap.reload(); },
                error: function () { PageSwap.reload(); } });
        });
    });
</script>
@endsection

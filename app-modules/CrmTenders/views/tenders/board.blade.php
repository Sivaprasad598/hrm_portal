@extends('layouts.app')

@section('content')
@include('crm::partials.styles')
@include('crmtenders::tenders.styles')
@php use AppModules\CrmTenders\Services\Tenders; $tz = company()->timezone; @endphp
<div class="content-wrapper" data-swap-links>
    <div class="d-flex flex-wrap align-items-center mb-3" style="gap: 10px">
        <a href="{{ route('crm.tenders.index') }}" class="btn btn-secondary rounded f-14"><i class="fa fa-list mr-1"></i>{{ __('Register') }}</a>
        <form method="GET" action="{{ route('crm.tenders.board') }}" id="tn-board-filter" class="bg-white rounded b-shadow-4 p-3 d-flex" style="gap: 8px">
            <select name="owner" class="form-control" onchange="PageSwap.submit(this.form)"><option value="">{{ __('All bid owners') }}</option>
                @foreach ($owners as $o)<option value="{{ $o->id }}" @selected((string) request('owner') === (string) $o->id)>{{ $o->name }}</option>@endforeach</select>
            <select name="type" class="form-control" onchange="PageSwap.submit(this.form)"><option value="">{{ __('All types') }}</option>
                @foreach (Tenders::TYPES as $k => $v)<option value="{{ $k }}" @selected(request('type') === $k)>{{ __t($v) }}</option>@endforeach</select>
        </form>
        <span class="crm-muted">{{ __('Drag a card to move it; a move that needs details opens its form. Closed columns show the last 90 days.') }}</span>
    </div>
    <a href="#" id="tn-panel-link" class="openRightModal d-none">{{ __('open') }}</a>
    <div class="rc-board tn-board">
        @foreach ($columns as $status => $col)
            <div class="rc-col {{ $col['count'] ? '' : 'rc-col--empty' }}" data-status="{{ $status }}" style="--lane: {{ $col['colour'] }}">
                <div class="rc-col-head"><b class="f-13">{{ __t($col['label']) }}</b><span class="crm-count">{{ $col['count'] }}</span></div>
                <div class="rc-col-body">
                    @forelse ($col['cards'] as $t)
                        @php [$band, $days] = Tenders::band($t); @endphp
                        <div class="rc-card" draggable="{{ in_array($t->status, Tenders::OPEN, true) ? 'true' : 'false' }}" data-id="{{ $t->id }}" data-status="{{ $t->status }}" data-url="{{ route('crm.tenders.show', $t->id) }}"
                             style="{{ in_array($band, ['overdue', 'le3'], true) ? 'border-left: 3px solid ' . Tenders::BANDS[$band][1] : '' }}">
                            <div class="f-13 f-w-500">{{ $t->title }}</div>
                            <div class="crm-muted">{{ $t->number }} · {{ $t->client_name ?: $t->authority }}</div>
                            <div class="crm-muted">{{ \Carbon\Carbon::parse($t->deadline_at)->timezone($tz)->translatedFormat('d M, H:i') }}
                                @if ($band !== 'done') · <span class="tn-band" style="--c: {{ Tenders::BANDS[$band][1] }}">{{ $band === 'overdue' ? 'overdue' : $days . 'd' }}</span>@endif</div>
                            <div class="crm-muted">{{ $t->owner_name }}{{ $t->scorecard_score !== null ? ' · ' . __('score') . ' ' . $t->scorecard_score : '' }}</div>
                        </div>
                    @empty
                        <div class="rc-empty">{{ __('No tenders') }}</div>
                    @endforelse
                </div>
            </div>
        @endforeach
    </div>
</div>
@include('recruitment.partials.standard-bar', ['form' => '#tn-board-filter', 'active' => request()->anyFilled(['owner', 'type'])])
<script>
    $(function () {
        var allowed = @json($allowed), dragged = null;
        var openPanel = function (url) { var a = $('#tn-panel-link'); a.attr('href', url); a[0].click(); };
        var simple = ['under_evaluation', 'clarification', 'qualified', 'financial_bid', 'documents'];
        $('.tn-board').on('click', '.rc-card', function (e) { e.preventDefault(); openPanel($(this).data('url')); });
        $('.tn-board').on('dragstart', '.rc-card[draggable=true]', function (e) { dragged = $(this); e.originalEvent.dataTransfer.setData('text/plain', dragged.data('id')); })
            .on('dragend', '.rc-card', function () { $('.rc-col').removeClass('rc-drop'); });
        $('.tn-board .rc-col').on('dragover', function (e) {
            if (!dragged) { return; }
            var to = $(this).data('status'), from = dragged.data('status');
            if (to !== from && (allowed[from] || []).indexOf(to) !== -1) { e.preventDefault(); $(this).addClass('rc-drop'); }
        }).on('dragleave', function () { $(this).removeClass('rc-drop'); }).on('drop', function (e) {
            e.preventDefault(); $(this).removeClass('rc-drop');
            if (!dragged) { return; }
            var id = dragged.data('id'), to = $(this).data('status'); dragged = null;
            if (simple.indexOf(to) === -1) { openPanel('{{ url('account/crm/tenders') }}/' + id + '/move/' + to); return; }
            $.easyAjax({ url: '{{ url('account/crm/tenders') }}/' + id + '/move', type: 'POST', blockUI: true, data: { _token: '{{ csrf_token() }}', to: to },
                success: function () { PageSwap.reload(); }, error: function () { PageSwap.reload(); } });
        });
    });
</script>
@endsection

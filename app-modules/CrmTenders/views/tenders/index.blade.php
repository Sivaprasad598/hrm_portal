@extends('layouts.app')

@section('content')
@include('crm::partials.styles')
@include('crmtenders::tenders.styles')
@php
    use AppModules\CrmTenders\Services\Tenders;
    use AppModules\Crm\Support\Options;
    $tz = company()->timezone;
    $q = fn (array $extra) => route('crm.tenders.index', array_filter(array_merge(request()->except(['page', 'status', 'band', 'approval']), $extra), fn ($v) => $v !== null && $v !== ''));
    $status = request('status', 'open');
    $filtering = request()->anyFilled(['type', 'owner', 'line', 'month', 'search']);
    $s = $summary;
    $money = fn ($v) => class_exists(\AppModules\CrmEngage\Services\Dashboards::class) ? \AppModules\CrmEngage\Services\Dashboards::money((float) $v) : number_format((float) $v);
@endphp
<div class="content-wrapper" data-swap-links>
    <form method="GET" action="{{ route('crm.tenders.index') }}" id="tn-filter" class="bg-white rounded b-shadow-4 p-3 mb-3">
        @foreach (['status', 'band', 'approval'] as $keep)
            @if (request($keep))<input type="hidden" name="{{ $keep }}" value="{{ request($keep) }}">@endif
        @endforeach
        <div class="row align-items-end">
            <div class="col-md-2 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">Type</label>
                <select name="type" class="form-control select-picker"><option value="">All</option>
                    @foreach (Tenders::TYPES as $k => $v)<option value="{{ $k }}" @selected(request('type') === $k)>{{ $v }}</option>@endforeach</select>
            </div>
            <div class="col-md-2 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">Deadline month</label>
                <select name="month" class="form-control select-picker"><option value="">Any</option>
                    @foreach ($months as $m)<option value="{{ $m }}" @selected(request('month') === $m)>{{ \Carbon\Carbon::createFromFormat('Y-m', $m)->format('M Y') }}</option>@endforeach</select>
            </div>
            <div class="col-md-2 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">Bid owner</label>
                <select name="owner" class="form-control select-picker" data-live-search="true" data-size="8"><option value="">All</option>
                    @foreach ($owners as $o)<option value="{{ $o->id }}" @selected((string) request('owner') === (string) $o->id)>{{ $o->name }}</option>@endforeach</select>
            </div>
            <div class="col-md-2 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">Service line</label>
                <select name="line" class="form-control select-picker"><option value="">All</option>
                    @foreach (Options::pairs('service_line') as $k => $v)<option value="{{ $k }}" @selected(request('line') === $k)>{{ $v }}</option>@endforeach</select>
            </div>
            <div class="col-md-4 col-12 mb-2">
                <label class="f-13 text-dark-grey mb-1">Search</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control f-14" placeholder="Title, TN-, reference no., authority, account">
            </div>
        </div>
    </form>

    @if ($canAdd)
        <a href="{{ route('crm.tenders.create') }}" class="btn btn-primary rounded f-14 openRightModal"><i class="fa fa-plus mr-1"></i>Register tender</a>
        <a href="{{ route('crm.tenders.import') }}" class="btn btn-secondary rounded f-14 openRightModal"><i class="fa fa-file-import mr-1"></i>Import</a>
    @endif

    {{-- SRS 6.3 Tenders: totals, deadline bands, government vs private, award rate --}}
    <div class="tn-kpis">
        <div class="tn-kpi"><b>{{ $s['active'] }}</b><span>Active · {{ $s['total'] }} in all</span></div>
        <div class="tn-kpi"><b>{{ $s['submitted'] }}</b><span>Submitted, awaiting result</span></div>
        <a href="{{ $q(['status' => 'all', 'approval' => 'pending']) }}" class="tn-kpi text-reset"><b class="{{ $s['awaiting'] ? 'text-warning' : '' }}">{{ $s['awaiting'] }}</b><span>Awaiting Go/No-Go</span></a>
        <div class="tn-kpi"><b>{{ $s['government'] }} / {{ $s['private'] }}</b><span>Government / private</span></div>
        <div class="tn-kpi"><b class="text-success">{{ $s['award_rate'] !== null ? $s['award_rate'] . '%' : '--' }}</b><span>Award rate ({{ $s['awarded'] }} won)</span></div>
    </div>

    <div class="crm-chips">
        <span class="crm-muted align-self-center">Deadline:</span>
        @foreach (['overdue', 'le3', 'd4_5', 'gt5'] as $b)
            <a href="{{ $q(['status' => 'open', 'band' => $b]) }}" class="crm-chip {{ request('band') === $b ? 'is-active' : '' }}">
                <span class="tn-band" style="--c: {{ Tenders::BANDS[$b][1] }}">{{ Tenders::BANDS[$b][0] }}</span> <b>{{ $s['bands'][$b] }}</b></a>
        @endforeach
        <a href="{{ route('crm.tenders.board') }}" class="crm-chip ml-auto"><i class="fa fa-columns"></i>Board</a>
        <a href="{{ route('crm.tenders.calendar') }}" class="crm-chip"><i class="fa fa-calendar-alt"></i>Calendar</a>
        <a href="{{ route('crm.tenders.securities') }}" class="crm-chip"><i class="fa fa-rupee-sign"></i>EMD &amp; guarantees</a>
        <a href="{{ route('crm.tenders.library') }}" class="crm-chip"><i class="fa fa-folder-open"></i>Document library</a>
        <a href="{{ route('crm.tenders.portals') }}" class="crm-chip"><i class="fa fa-globe"></i>Portals</a>
        <a href="{{ route('crm.tenders.export') }}" class="crm-chip" download><i class="fa fa-file-excel"></i>Export</a>
    </div>
    <div class="crm-chips">
        <a href="{{ $q(['status' => 'open']) }}" class="crm-chip {{ $status === 'open' && !request('band') && !request('approval') ? 'is-active' : '' }}">Open <b>{{ collect($counts)->only(Tenders::OPEN)->sum() }}</b></a>
        @foreach (Tenders::STATUSES as $key => [$label, $colour])
            @if (($counts[$key] ?? 0) || in_array($key, ['identified', 'go_no_go', 'documents', 'submitted', 'awarded'], true))
                <a href="{{ $q(['status' => $key]) }}" class="crm-chip {{ $status === $key ? 'is-active' : '' }}"><span class="ld-dot" style="display:inline-block;width:8px;height:8px;border-radius:50%;background: {{ $colour }}"></span>{{ $label }} <b>{{ $counts[$key] ?? 0 }}</b></a>
            @endif
        @endforeach
        <a href="{{ $q(['status' => 'all']) }}" class="crm-chip {{ $status === 'all' ? 'is-active' : '' }}">All <b>{{ array_sum($counts) }}</b></a>
    </div>

    <div class="crm-card rc-list-card">
        <div class="table-responsive">
            <table class="crm-table">
                <thead><tr><th>Tender</th><th>Department / client</th><th>Status</th><th>Deadline</th><th class="text-right">Value · EMD</th><th>Bid owner</th><th>Next action</th></tr></thead>
                <tbody>
                    @forelse ($tenders as $t)
                        @php [$band, $days] = Tenders::band($t); $appr = $approvals[$t->id] ?? null; $deadline = \Carbon\Carbon::parse($t->deadline_at)->timezone($tz); @endphp
                        <tr class="tn-{{ $band }}">
                            <td><a href="{{ route('crm.tenders.show', $t->id) }}" class="openRightModal text-dark f-w-500">{{ $t->title }}</a>
                                <div class="crm-muted">{{ $t->number }} · {{ Tenders::TYPES[$t->type] ?? $t->type }}{{ $t->reference_no ? ' · ' . $t->reference_no : '' }}{{ $t->service_line ? ' · ' . Options::label('service_line', $t->service_line) : '' }}</div></td>
                            <td>{{ $t->client_name ?: $t->authority ?: '--' }}@if ($t->client_code)<div class="crm-muted">{{ $t->client_code }}</div>@endif</td>
                            <td><span class="tn-status" style="--c: {{ Tenders::STATUSES[$t->status][1] }}">{{ Tenders::STATUSES[$t->status][0] }}</span>
                                @if ($appr && $appr !== 'none')<div class="mt-1"><span class="tn-approval" data-v="{{ $appr }}">Go/No-Go {{ $appr }}</span></div>@endif</td>
                            <td class="text-nowrap">{{ $deadline->format('d M Y, H:i') }}
                                @if ($band !== 'done')<div><span class="tn-band" style="--c: {{ Tenders::BANDS[$band][1] }}">{{ $band === 'overdue' ? 'Overdue' : ($days === 0 ? 'Today' : $days . ' day' . ($days === 1 ? '' : 's')) }}</span></div>
                                @elseif ($t->submitted_at)<div class="crm-muted">Submitted {{ \Carbon\Carbon::parse($t->submitted_at)->timezone($tz)->format('d M') }}</div>@endif</td>
                            <td class="text-right text-nowrap">{{ $t->estimated_value !== null ? $t->currency . ' ' . number_format((float) $t->estimated_value) : '--' }}
                                <div class="crm-muted">{{ $t->emd_exempt ? 'EMD exempt' : ($t->emd_amount !== null ? 'EMD ' . number_format((float) $t->emd_amount) : '') }}</div></td>
                            <td>{{ $t->owner_name ?: '--' }}</td>
                            <td>{{ $t->next_action ?: '--' }}<div class="crm-muted">{{ $t->next_action_date ? \Carbon\Carbon::parse($t->next_action_date)->format(company()->date_format) : '' }}</div></td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><x-cards.no-record icon="file-contract" message="{{ $filtering || request()->anyFilled(['band', 'approval']) ? 'No tender matches these filters.' : 'No tenders yet. Register one, or import a sheet.' }}" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('recruitment.partials.list-footer', ['paginator' => $tenders])
    </div>
</div>
@include('recruitment.partials.standard-bar', ['form' => '#tn-filter', 'active' => $filtering, 'searchLabel' => 'Search tenders'])
@endsection

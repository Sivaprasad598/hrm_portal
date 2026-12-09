@extends('layouts.app')

@section('content')
@include('crm::partials.styles')
@include('crmleads::leads.styles')
@php
    use AppModules\CrmLeads\Services\Leads;
    use AppModules\Crm\Support\Options;
    $fmt = company()->date_format;
    $today = now(company()->timezone)->toDateString();
    $q = fn (array $extra) => route('crm.leads.index', array_filter(array_merge(request()->except(['page', 'status', 'queue', 'due']), $extra), fn ($v) => $v !== null && $v !== ''));
    $status = request('status', 'open');
    $filtering = request()->anyFilled(['owner', 'line', 'source', 'rating', 'budget', 'search']);
@endphp
<div class="content-wrapper" data-swap-links>

    <form method="GET" action="{{ route('crm.leads.index') }}" id="crm-leads-filter" class="bg-white rounded b-shadow-4 p-3 mb-3">
        @foreach (['status', 'queue', 'due'] as $keep)
            @if (request($keep))<input type="hidden" name="{{ $keep }}" value="{{ request($keep) }}">@endif
        @endforeach
        <div class="row align-items-end">
            <div class="col-md-2 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">Owner</label>
                <select name="owner" class="form-control select-picker" data-live-search="true" data-size="8">
                    <option value="">All</option>
                    @foreach ($owners as $o)<option value="{{ $o->id }}" @selected((string) request('owner') === (string) $o->id)>{{ $o->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">Service line</label>
                <select name="line" class="form-control select-picker">
                    <option value="">All</option>
                    @foreach (Options::pairs('service_line') as $k => $v)<option value="{{ $k }}" @selected(request('line') === $k)>{{ $v }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">Source</label>
                <select name="source" class="form-control select-picker" data-size="8">
                    <option value="">All</option>
                    @foreach (Options::pairs('lead_source') as $k => $v)<option value="{{ $k }}" @selected(request('source') === $k)>{{ $v }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">Rating</label>
                <select name="rating" class="form-control select-picker">
                    <option value="">All</option>
                    @foreach (Options::pairs('lead_rating') as $k => $v)<option value="{{ $k }}" @selected(request('rating') === $k)>{{ $v }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">Budget</label>
                <select name="budget" class="form-control select-picker">
                    <option value="">All</option>
                    @foreach (Options::pairs('budget_status') as $k => $v)<option value="{{ $k }}" @selected(request('budget') === $k)>{{ $v }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2 col-12 mb-2">
                <label class="f-13 text-dark-grey mb-1">Search</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control f-14" placeholder="Company, person, email, LD-">
            </div>
        </div>
    </form>

    @if ($canAdd)
        <a href="{{ route('crm.leads.create') }}" class="btn btn-primary rounded f-14 openRightModal"><i class="fa fa-plus mr-1"></i>Add Lead</a>
        <a href="{{ route('crm.leads.import') }}" class="btn btn-secondary rounded f-14 openRightModal"><i class="fa fa-file-import mr-1"></i>Import</a>
    @endif

    <div class="crm-chips">
        <a href="{{ $q(['status' => 'open']) }}" class="crm-chip {{ $status === 'open' && !request('queue') && !request('due') ? 'is-active' : '' }}">Open <b>{{ collect($statusCounts)->only(Leads::OPEN)->sum() }}</b></a>
        @foreach (Leads::STATUSES as $key => [$label, $colour])
            <a href="{{ $q(['status' => $key]) }}" class="crm-chip {{ $status === $key ? 'is-active' : '' }}"><span class="ld-dot" style="background: {{ $colour }}"></span>{{ $label }} <b>{{ $statusCounts[$key] ?? 0 }}</b></a>
        @endforeach
        <a href="{{ $q(['status' => 'all']) }}" class="crm-chip {{ $status === 'all' ? 'is-active' : '' }}">All <b>{{ array_sum($statusCounts) }}</b></a>
    </div>
    <div class="crm-chips">
        <a href="{{ $q(['status' => 'all', 'queue' => 'mine']) }}" class="crm-chip {{ request('queue') === 'mine' ? 'is-active' : '' }} {{ $myQueue ? 'ld-hot' : '' }}"><i class="fa fa-inbox"></i>Waiting for me to accept <b>{{ $myQueue }}</b></a>
        @if ($canAssign)
            <a href="{{ $q(['status' => 'all', 'queue' => 'unassigned']) }}" class="crm-chip {{ request('queue') === 'unassigned' ? 'is-active' : '' }}"><i class="fa fa-user-clock"></i>Sales Manager queue <b>{{ $unassigned }}</b></a>
        @endif
        <a href="{{ $q(['status' => 'open', 'due' => 'overdue']) }}" class="crm-chip {{ request('due') === 'overdue' ? 'is-active' : '' }}"><i class="fa fa-exclamation-triangle text-danger"></i>Follow-up overdue <b>{{ $overdue }}</b></a>
        <a href="{{ $q(['status' => 'open', 'due' => 'today']) }}" class="crm-chip {{ request('due') === 'today' ? 'is-active' : '' }}">Due today</a>
        <a href="{{ $q(['status' => 'open', 'due' => 'week']) }}" class="crm-chip {{ request('due') === 'week' ? 'is-active' : '' }}">Next 7 days</a>
        <a href="{{ route('crm.leads.board', request()->only(['owner', 'line', 'search'])) }}" class="crm-chip ml-auto"><i class="fa fa-columns"></i>Board</a>
        @if ($canAssign)<a href="{{ route('crm.leads.webform') }}" class="crm-chip openRightModal"><i class="fa fa-globe"></i>Website form</a>@endif
        <a href="{{ route('crm.leads.export') }}" class="crm-chip" download><i class="fa fa-file-excel"></i>Export</a>
    </div>

    <div class="crm-card rc-list-card">
        @if ($canAssign)
            <div class="ld-bulk p-3 border-bottom align-items-center flex-wrap" style="gap: 10px; display: none">
                <b class="f-13"><span class="ld-bulk-n">0</span> selected</b>
                <select id="ld-bulk-owner" class="form-control" style="max-width: 240px; height: 36px">
                    <option value="">Assign to…</option>
                    @foreach ($owners as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach
                </select>
                <button type="button" class="btn btn-primary btn-sm" id="ld-bulk-go">Assign</button>
            </div>
        @endif
        <div class="table-responsive">
            <table class="crm-table">
                <thead>
                    <tr>
                        @if ($canAssign)<th style="width: 32px"><input type="checkbox" id="ld-all"></th>@endif
                        <th>Lead</th>
                        <th>Contact</th>
                        <th>Line · Source</th>
                        <th>Status</th>
                        <th class="text-center">Fit</th>
                        <th class="text-right">Value</th>
                        <th>Owner</th>
                        <th>Next action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($leads as $l)
                        @php
                            $panel = route('crm.leads.show', $l->id);
                            $late = $l->next_action_date && $l->next_action_date < $today && in_array($l->status, Leads::OPEN, true);
                        @endphp
                        <tr>
                            @if ($canAssign)<td><input type="checkbox" class="ld-pick" value="{{ $l->id }}" @disabled(!in_array($l->status, Leads::OPEN, true))></td>@endif
                            <td>
                                <a href="{{ $panel }}" class="openRightModal text-dark f-w-500">{{ $l->company_name }}</a>
                                <div class="crm-muted">{{ $l->number }}@if ($l->rating) · <span class="ld-rating" data-v="{{ $l->rating }}">{{ Options::label('lead_rating', $l->rating) }}</span>@endif
                                    @if ($l->duplicate_flag) · <span class="text-warning" title="{{ $l->duplicate_note }}"><i class="fa fa-clone"></i> duplicate?</span>@endif</div>
                            </td>
                            <td>{{ Leads::name($l) }}<div class="crm-muted">{{ $l->title }}</div></td>
                            <td>{{ Leads::lines()[$l->service_line] ?? $l->service_line }}<div class="crm-muted">{{ Options::label('lead_source', $l->source) }}</div></td>
                            <td>
                                <span class="ld-status" style="--c: {{ Leads::STATUSES[$l->status][1] }}">{{ Leads::STATUSES[$l->status][0] }}</span>
                                @if ($l->handoff_status === 'pending')
                                    <div class="crm-muted text-warning">Waiting: {{ $l->handoff_name ?: 'Sales Manager queue' }}</div>
                                @endif
                            </td>
                            <td class="text-center"><span class="ld-score {{ $l->fit_score >= \AppModules\Crm\Support\CrmSettings::int('fit_threshold', 60) ? 'is-ok' : '' }}">{{ $l->fit_score }}</span></td>
                            <td class="text-right">{{ $l->estimated_value !== null ? $l->currency . ' ' . number_format((float) $l->estimated_value) : '--' }}</td>
                            <td>{{ $l->owner_name ?: '--' }}</td>
                            <td class="{{ $late ? 'text-danger' : '' }}">
                                {{ $l->next_action ?: '--' }}
                                <div class="crm-muted {{ $late ? 'text-danger' : '' }}">{{ $l->next_action_date ? \Carbon\Carbon::parse($l->next_action_date)->format($fmt) : '' }}</div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9"><x-cards.no-record icon="user-plus" message="{{ $filtering || request('queue') || request('due') ? 'No lead matches these filters.' : 'No leads here yet. Add one, or import a sheet.' }}" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('recruitment.partials.list-footer', ['paginator' => $leads])
    </div>
</div>
@include('recruitment.partials.standard-bar', ['form' => '#crm-leads-filter', 'active' => $filtering, 'searchLabel' => 'Search leads'])
@if ($canAssign)
<script>
    $(function () {
        var picks = function () { return $('.ld-pick:checked').map(function () { return this.value; }).get(); };
        var paint = function () { var n = picks().length; $('.ld-bulk-n').text(n); $('.ld-bulk').css('display', n ? 'flex' : 'none'); };
        $('#ld-all').on('change', function () { $('.ld-pick:not(:disabled)').prop('checked', this.checked); paint(); });
        $(document).on('change', '.ld-pick', paint);
        $('#ld-bulk-go').on('click', function () {
            $.easyAjax({ url: '{{ route('crm.leads.assign') }}', type: 'POST', blockUI: true,
                data: { _token: '{{ csrf_token() }}', owner_id: $('#ld-bulk-owner').val(), ids: picks() },
                success: function (r) { if (r.status === 'success') { PageSwap.reload(); } } });
        });
    });
</script>
@endif
@endsection

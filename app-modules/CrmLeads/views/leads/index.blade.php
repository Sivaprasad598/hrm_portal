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
    // CRM engage: saved views and how fresh each lead is (when that module is here)
    $engage = class_exists(\AppModules\CrmEngage\Services\Engage::class);
    $savedViews = $engage ? \AppModules\CrmEngage\Http\Controllers\LeadToolsController::viewsFor((int) user()->id) : collect();
    $touch = $engage ? \AppModules\CrmEngage\Services\Engage::lastTouch($leads->getCollection()->pluck('id')->all()) : [];
    $currentQuery = http_build_query(array_filter(request()->only(['status', 'owner', 'line', 'source', 'rating', 'budget', 'search', 'due', 'queue', 'per_page']), fn ($v) => $v !== null && $v !== ''));
@endphp
@if ($engage) @include('crmengage::styles') @endif
<div class="content-wrapper" data-swap-links>

    <form method="GET" action="{{ route('crm.leads.index') }}" id="crm-leads-filter" class="bg-white rounded b-shadow-4 p-3 mb-3">
        @foreach (['status', 'queue', 'due'] as $keep)
            @if (request($keep))<input type="hidden" name="{{ $keep }}" value="{{ request($keep) }}">@endif
        @endforeach
        <div class="row align-items-end">
            <div class="col-md-2 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Owner') }}</label>
                <select name="owner" class="form-control select-picker" data-live-search="true" data-size="8">
                    <option value="">{{ __('All') }}</option>
                    @foreach ($owners as $o)<option value="{{ $o->id }}" @selected((string) request('owner') === (string) $o->id)>{{ $o->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Service line') }}</label>
                <select name="line" class="form-control select-picker">
                    <option value="">{{ __('All') }}</option>
                    @foreach (Options::choices('service_line') as $k => $v)<option value="{{ $k }}" @selected(request('line') === $k)>{{ $v }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Source') }}</label>
                <select name="source" class="form-control select-picker" data-size="8">
                    <option value="">{{ __('All') }}</option>
                    @foreach (Options::choices('lead_source') as $k => $v)<option value="{{ $k }}" @selected(request('source') === $k)>{{ $v }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Rating') }}</label>
                <select name="rating" class="form-control select-picker">
                    <option value="">{{ __('All') }}</option>
                    @foreach (Options::choices('lead_rating') as $k => $v)<option value="{{ $k }}" @selected(request('rating') === $k)>{{ $v }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Budget') }}</label>
                <select name="budget" class="form-control select-picker">
                    <option value="">{{ __('All') }}</option>
                    @foreach (Options::choices('budget_status') as $k => $v)<option value="{{ $k }}" @selected(request('budget') === $k)>{{ $v }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2 col-12 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Search') }}</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control f-14" placeholder="{{ __('Company, person, email, LD-') }}">
            </div>
        </div>
    </form>

    @if ($canAdd)
        <a href="{{ route('crm.leads.create') }}" class="btn btn-primary rounded f-14 openRightModal"><i class="fa fa-plus mr-1"></i>{{ __('Add Lead') }}</a>
        <a href="{{ route('crm.leads.import') }}" class="btn btn-secondary rounded f-14 openRightModal"><i class="fa fa-file-import mr-1"></i>{{ __('Import') }}</a>
    @endif

    <div class="crm-chips">
        <a href="{{ $q(['status' => 'open']) }}" class="crm-chip {{ $status === 'open' && !request('queue') && !request('due') ? 'is-active' : '' }}">{{ __('app.open') }} <b>{{ collect($statusCounts)->only(Leads::OPEN)->sum() }}</b></a>
        @foreach (Leads::STATUSES as $key => [$label, $colour])
            <a href="{{ $q(['status' => $key]) }}" class="crm-chip {{ $status === $key ? 'is-active' : '' }}"><span class="ld-dot" style="background: {{ $colour }}"></span>{{ __t($label) }} <b>{{ $statusCounts[$key] ?? 0 }}</b></a>
        @endforeach
        <a href="{{ $q(['status' => 'all']) }}" class="crm-chip {{ $status === 'all' ? 'is-active' : '' }}">{{ __('All') }} <b>{{ array_sum($statusCounts) }}</b></a>
    </div>
    <div class="crm-chips">
        <a href="{{ $q(['status' => 'all', 'queue' => 'mine']) }}" class="crm-chip {{ request('queue') === 'mine' ? 'is-active' : '' }} {{ $myQueue ? 'ld-hot' : '' }}"><i class="fa fa-inbox"></i>{{ __('Waiting for me to accept') }} <b>{{ $myQueue }}</b></a>
        @if ($canAssign)
            <a href="{{ $q(['status' => 'all', 'queue' => 'unassigned']) }}" class="crm-chip {{ request('queue') === 'unassigned' ? 'is-active' : '' }}"><i class="fa fa-user-clock"></i>{{ __('Sales Manager queue') }} <b>{{ $unassigned }}</b></a>
        @endif
        <a href="{{ $q(['status' => 'open', 'due' => 'overdue']) }}" class="crm-chip {{ request('due') === 'overdue' ? 'is-active' : '' }}"><i class="fa fa-exclamation-triangle text-danger"></i>{{ __('Follow-up overdue') }} <b>{{ $overdue }}</b></a>
        <a href="{{ $q(['status' => 'open', 'due' => 'today']) }}" class="crm-chip {{ request('due') === 'today' ? 'is-active' : '' }}">{{ __('Due today') }}</a>
        <a href="{{ $q(['status' => 'open', 'due' => 'week']) }}" class="crm-chip {{ request('due') === 'week' ? 'is-active' : '' }}">{{ __('Next 7 days') }}</a>
        <a href="{{ route('crm.leads.board', request()->only(['owner', 'line', 'search'])) }}" class="crm-chip ml-auto"><i class="fa fa-columns"></i>{{ __('Board') }}</a>
        @if ($canAssign)<a href="{{ route('crm.leads.webform') }}" class="crm-chip openRightModal"><i class="fa fa-globe"></i>{{ __('Website form') }}</a>@endif
        <a href="{{ route('crm.leads.export') }}" class="crm-chip" download><i class="fa fa-file-excel"></i>{{ __('Export') }}</a>
    </div>
    @if ($engage)
        <div class="crm-chips align-items-center">
            <span class="crm-muted"><i class="fa fa-bookmark mr-1"></i>{{ __('Views:') }}</span>
            @foreach ($savedViews as $v)
                @php $vq = http_build_query($v->params); @endphp
                <span class="crm-chip {{ $vq === $currentQuery ? 'is-active' : '' }}" style="padding-right: 6px">
                    <a href="{{ route('crm.leads.index') . '?' . $vq }}" class="text-reset">{{ $v->name }}</a>
                    @if ($v->is_shared)<i class="fa fa-users crm-muted" title="{{ __('Shared with the team') }}"></i>@endif
                    @if ((int) $v->user_id === (int) user()->id || $canAssign)
                        <a href="#" class="crm-muted ld-view-del" data-url="{{ route('crm.views.destroy', $v->id) }}" title="{{ __('Remove the view') }}"><i class="fa fa-times"></i></a>
                    @endif
                </span>
            @endforeach
            @if ($currentQuery !== '')
                <a href="#" class="crm-chip" id="ld-view-save"><i class="fa fa-plus"></i>{{ __('Save these filters as a view') }}</a>
            @elseif ($savedViews->isEmpty())
                <span class="crm-muted">{{ __('choose filters, then save them here for one click next time') }}</span>
            @endif
        </div>
    @endif

    <div class="crm-card rc-list-card">
        @if ($canAssign)
            <div class="ld-bulk p-3 border-bottom align-items-center flex-wrap" style="gap: 10px; display: none">
                <b class="f-13"><span class="ld-bulk-n">0</span> {{ __('leads selected') }}</b>
                <select id="ld-bulk-owner" class="form-control" style="max-width: 240px; height: 36px">
                    <option value="">{{ __('Assign to…') }}</option>
                    @foreach ($owners as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach
                </select>
                <button type="button" class="btn btn-primary btn-sm" id="ld-bulk-go">{{ __('Assign') }}</button>
            </div>
        @endif
        <div class="table-responsive">
            <table class="crm-table">
                <thead>
                    <tr>
                        @if ($canAssign)<th style="width: 32px"><input type="checkbox" id="ld-all"></th>@endif
                        <th>{{ __('Lead') }}</th>
                        <th>{{ __('Contact') }}</th>
                        <th>{{ __('Line · Source') }}</th>
                        <th>{{ __('Status') }}</th>
                        <th class="text-center">{{ __('Fit') }}</th>
                        <th class="text-right">{{ __('Value') }}</th>
                        <th>{{ __('Owner') }}</th>
                        <th>{{ __('Next action') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($leads as $l)
                        @php
                            $panel = route('crm.leads.show', $l->id);
                            $late = $l->next_action_date && $l->next_action_date < $today && in_array($l->status, Leads::OPEN, true);
                            [$band, $days] = $engage && in_array($l->status, Leads::OPEN, true) ? \AppModules\CrmEngage\Services\Engage::band($touch[$l->id] ?? null, $l->created_at) : [null, 0];
                        @endphp
                        <tr class="{{ $band && $band !== 'fresh' ? 'eg-' . $band : '' }}">
                            @if ($canAssign)<td><input type="checkbox" class="ld-pick" value="{{ $l->id }}" @disabled(!in_array($l->status, Leads::OPEN, true))></td>@endif
                            <td>
                                <a href="{{ $panel }}" class="openRightModal text-dark f-w-500">{{ $l->company_name }}</a>
                                <div class="crm-muted">{{ $l->number }}@if ($l->rating) · <span class="ld-rating" data-v="{{ $l->rating }}">{{ Options::show('lead_rating', $l->rating) }}</span>@endif
                                    @if ($l->duplicate_flag) · <span class="text-warning" title="{{ $l->duplicate_note }}"><i class="fa fa-clone"></i> {{ __('duplicate?') }}</span>@endif</div>
                            </td>
                            <td>{{ Leads::name($l) }}<div class="crm-muted">{{ $l->title }}</div></td>
                            <td>{{ Leads::lines()[$l->service_line] ?? $l->service_line }}<div class="crm-muted">{{ Options::show('lead_source', $l->source) }}</div></td>
                            <td>
                                <span class="ld-status" style="--c: {{ Leads::STATUSES[$l->status][1] }}">{{ __t(Leads::STATUSES[$l->status][0]) }}</span>
                                @if ($l->handoff_status === 'pending')
                                    <div class="crm-muted text-warning">{{ __('Waiting: :v1', ['v1' => $l->handoff_name ?: 'Sales Manager queue']) }}</div>
                                @endif
                            </td>
                            <td class="text-center"><span class="ld-score {{ $l->fit_score >= \AppModules\Crm\Support\CrmSettings::int('fit_threshold', 60) ? 'is-ok' : '' }}">{{ $l->fit_score }}</span></td>
                            <td class="text-right">{{ $l->estimated_value !== null ? $l->currency . ' ' . number_format((float) $l->estimated_value) : '--' }}</td>
                            <td>{{ $l->owner_name ?: '--' }}</td>
                            <td class="{{ $late ? 'text-danger' : '' }}">
                                {{ $l->next_action ?: '--' }}
                                <div class="crm-muted {{ $late ? 'text-danger' : '' }}">{{ $l->next_action_date ? \Carbon\Carbon::parse($l->next_action_date)->translatedFormat($fmt) : '' }}</div>
                                @if ($band)<span class="eg-age" data-v="{{ $band }}" title="{{ \AppModules\CrmEngage\Services\Engage::bandLabel($band, $days) }}">{{ $days === 0 ? 'today' : $days . 'd' }}</span>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9"><x-cards.no-record icon="user-plus" message="{{ $filtering || request('queue') || request('due') ? __('No lead matches these filters.') : __('No leads here yet. Add one, or import a sheet.') }}" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('recruitment.partials.list-footer', ['paginator' => $leads])
    </div>
</div>
@include('recruitment.partials.standard-bar', ['form' => '#crm-leads-filter', 'active' => $filtering, 'searchLabel' => 'Search leads'])
@if ($engage)
<script>
    $(function () {
        $('#ld-view-save').on('click', function (e) {
            e.preventDefault();
            Swal.fire({ title: {!! json_encode(__('Save this view')) !!}, input: 'text', inputPlaceholder: {!! json_encode(__('e.g. My hot GIS leads')) !!}, inputAttributes: { maxlength: 60 },
                @if ($canAssign) html: '<label class="f-13 mt-2"><input type="checkbox" id="ld-view-shared"> Share with the team</label>', @endif
                showCancelButton: true, confirmButtonText: {!! json_encode(__('Save')) !!}, customClass: { confirmButton: 'btn btn-primary mr-3', cancelButton: 'btn btn-secondary' }, buttonsStyling: false,
                preConfirm: function (v) { if (!v || !v.trim()) { Swal.showValidationMessage('Name the view'); return false; } return v; } })
                .then(function (res) {
                    if (!res.isConfirmed) { return; }
                    $.easyAjax({ url: '{{ route('crm.views.store') }}', type: 'POST', blockUI: true,
                        data: { _token: '{{ csrf_token() }}', name: res.value, query_string: @json($currentQuery), shared: $('#ld-view-shared').is(':checked') ? 1 : 0 },
                        success: function (r) { if (r.status === 'success') { PageSwap.reload(); } } });
                });
        });
        $('.ld-view-del').on('click', function (e) { e.preventDefault(); crmDelete($(this).data('url'), 'The saved view is removed (the leads stay).'); });
    });
</script>
@endif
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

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
    $money = fn ($v) => class_exists(\AppModules\CrmEngage\Services\Dashboards::class) ? \AppModules\CrmEngage\Services\Dashboards::money((float) $v) : \AppModules\Crm\Support\Money::num((float) $v);
@endphp
<div class="content-wrapper" data-swap-links>
    <form method="GET" action="{{ route('crm.tenders.index') }}" id="tn-filter" class="bg-white rounded b-shadow-4 p-3 mb-3">
        @foreach (['status', 'band', 'approval'] as $keep)
            @if (request($keep))<input type="hidden" name="{{ $keep }}" value="{{ request($keep) }}">@endif
        @endforeach
        <div class="row align-items-end">
            <div class="col-md-2 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Type') }}</label>
                <select name="type" class="form-control select-picker"><option value="">{{ __('All') }}</option>
                    @foreach (Tenders::TYPES as $k => $v)<option value="{{ $k }}" @selected(request('type') === $k)>{{ __t($v) }}</option>@endforeach</select>
            </div>
            <div class="col-md-2 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Deadline month') }}</label>
                <select name="month" class="form-control select-picker"><option value="">{{ __('Any') }}</option>
                    @foreach ($months as $m)<option value="{{ $m }}" @selected(request('month') === $m)>{{ \Carbon\Carbon::createFromFormat('Y-m', $m)->translatedFormat('M Y') }}</option>@endforeach</select>
            </div>
            <div class="col-md-2 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Bid owner') }}</label>
                <select name="owner" class="form-control select-picker" data-live-search="true" data-size="8"><option value="">{{ __('All') }}</option>
                    @foreach ($owners as $o)<option value="{{ $o->id }}" @selected((string) request('owner') === (string) $o->id)>{{ $o->name }}</option>@endforeach</select>
            </div>
            <div class="col-md-2 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Service line') }}</label>
                <select name="line" class="form-control select-picker"><option value="">{{ __('All') }}</option>
                    @foreach (Options::choices('service_line') as $k => $v)<option value="{{ $k }}" @selected(request('line') === $k)>{{ __t($v) }}</option>@endforeach</select>
            </div>
            <div class="col-md-4 col-12 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Search') }}</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control f-14" placeholder="{{ __('Title, TN-, reference no., authority, account') }}">
            </div>
        </div>
    </form>

    @if ($canAdd)
        <a href="{{ route('crm.tenders.create') }}" class="btn btn-primary rounded f-14 openRightModal"><i class="fa fa-plus mr-1"></i>{{ __('Register tender') }}</a>
        <a href="{{ route('crm.tenders.import') }}" class="btn btn-secondary rounded f-14 openRightModal"><i class="fa fa-file-import mr-1"></i>{{ __('Import') }}</a>
    @endif

    {{-- SRS 6.3 Tenders: totals, deadline bands, government vs private, award rate --}}
    <div class="tn-kpis">
        <div class="tn-kpi"><b>{{ $s['active'] }}</b><span>{{ __('Active · :v1 in all', ['v1' => $s['total']]) }}</span></div>
        <div class="tn-kpi"><b>{{ $s['submitted'] }}</b><span>{{ __('Submitted, awaiting result') }}</span></div>
        <a href="{{ $q(['status' => 'all', 'approval' => 'pending']) }}" class="tn-kpi text-reset"><b class="{{ $s['awaiting'] ? 'text-warning' : '' }}">{{ $s['awaiting'] }}</b><span>{{ __('Awaiting Go/No-Go') }}</span></a>
        <div class="tn-kpi"><b>{{ $s['government'] }} / {{ $s['private'] }}</b><span>{{ __('Government / private') }}</span></div>
        <div class="tn-kpi"><b class="text-success">{{ $s['award_rate'] !== null ? $s['award_rate'] . '%' : '--' }}</b><span>{{ __('Award rate (:v1 won)', ['v1' => $s['awarded']]) }}</span></div>
    </div>

    <div class="crm-chips">
        <span class="crm-muted align-self-center">{{ __('Deadline:') }}</span>
        @foreach (['overdue', 'le3', 'd4_5', 'gt5'] as $b)
            <a href="{{ $q(['status' => 'open', 'band' => $b]) }}" class="crm-chip {{ request('band') === $b ? 'is-active' : '' }}">
                <span class="tn-band" style="--c: {{ Tenders::BANDS[$b][1] }}">{{ __t(Tenders::BANDS[$b][0]) }}</span> <b>{{ $s['bands'][$b] }}</b></a>
        @endforeach
        <a href="{{ route('crm.tenders.board') }}" class="crm-chip ml-auto"><i class="fa fa-columns"></i>{{ __('Board') }}</a>
        <a href="{{ route('crm.tenders.calendar') }}" class="crm-chip"><i class="fa fa-calendar-alt"></i>{{ __('Calendar') }}</a>
        <a href="{{ route('crm.tenders.securities') }}" class="crm-chip"><i class="fa fa-rupee-sign"></i>{{ __('EMD & guarantees') }}</a>
        <a href="{{ route('crm.tenders.library') }}" class="crm-chip"><i class="fa fa-folder-open"></i>{{ __('Document library') }}</a>
        <a href="{{ route('crm.tenders.portals') }}" class="crm-chip"><i class="fa fa-globe"></i>{{ __('Portals') }}</a>
        @include('crm::partials.export-links', ['class' => 'crm-chip'])
    </div>
    <div class="crm-chips">
        <a href="{{ $q(['status' => 'open']) }}" class="crm-chip {{ $status === 'open' && !request('band') && !request('approval') ? 'is-active' : '' }}">{{ __('app.open') }} <b>{{ collect($counts)->only(Tenders::OPEN)->sum() }}</b></a>
        @foreach (Tenders::STATUSES as $key => [$label, $colour])
            @if (($counts[$key] ?? 0) || in_array($key, ['identified', 'go_no_go', 'documents', 'submitted', 'awarded'], true))
                <a href="{{ $q(['status' => $key]) }}" class="crm-chip {{ $status === $key ? 'is-active' : '' }}"><span class="ld-dot" style="display:inline-block;width:8px;height:8px;border-radius:50%;background: {{ $colour }}"></span>{{ __t($label) }} <b>{{ $counts[$key] ?? 0 }}</b></a>
            @endif
        @endforeach
        <a href="{{ $q(['status' => 'all']) }}" class="crm-chip {{ $status === 'all' ? 'is-active' : '' }}">{{ __('All') }} <b>{{ array_sum($counts) }}</b></a>
    </div>

    <div class="crm-card rc-list-card">
        <div class="table-responsive">
            <table class="crm-table">
                <thead><tr><th>{{ __('Tender') }}</th><th>{{ __('Department / client') }}</th><th>{{ __('Status') }}</th><th>{{ __('Deadline') }}</th><th class="text-right">{{ __('Value · EMD') }}</th><th>{{ __('Bid owner') }}</th><th>{{ __('Next action') }}</th></tr></thead>
                <tbody>
                    @forelse ($tenders as $t)
                        @php [$band, $days] = Tenders::band($t); $appr = $approvals[$t->id] ?? null; $deadline = \Carbon\Carbon::parse($t->deadline_at)->timezone($tz); @endphp
                        <tr class="tn-{{ $band }}">
                            <td><a href="{{ route('crm.tenders.show', $t->id) }}" class="openRightModal text-dark f-w-500">{{ $t->title }}</a>
                                <div class="crm-muted">{{ $t->number }} · {{ __t(Tenders::TYPES[$t->type] ?? $t->type) }}{{ $t->reference_no ? ' · ' . $t->reference_no : '' }}{{ $t->service_line ? ' · ' . Options::show('service_line', $t->service_line) : '' }}</div></td>
                            <td>{{ $t->client_name ?: $t->authority ?: '--' }}@if ($t->client_code)<div class="crm-muted">{{ $t->client_code }}</div>@endif</td>
                            <td><span class="tn-status" style="--c: {{ Tenders::STATUSES[$t->status][1] }}">{{ __t(Tenders::STATUSES[$t->status][0]) }}</span>
                                @if ($appr && $appr !== 'none')<div class="mt-1"><span class="tn-approval" data-v="{{ $appr }}">Go/No-Go {{ $appr }}</span></div>@endif</td>
                            <td class="text-nowrap">{{ $deadline->translatedFormat('d M Y, H:i') }}
                                @if ($band !== 'done')<div><span class="tn-band" style="--c: {{ Tenders::BANDS[$band][1] }}">{{ $band === 'overdue' ? __('Overdue') : ($days === 0 ? __('Today') : $days . ' day' . ($days === 1 ? '' : 's')) }}</span></div>
                                @elseif ($t->submitted_at)<div class="crm-muted">{{ __('Submitted :v1', ['v1' => \Carbon\Carbon::parse($t->submitted_at)->timezone($tz)->translatedFormat('d M')]) }}</div>@endif</td>
                            <td class="text-right text-nowrap">{{ $t->estimated_value !== null ? $t->currency . ' ' . \AppModules\Crm\Support\Money::num((float) $t->estimated_value, 0, $t->currency) : '--' }}
                                <div class="crm-muted">{{ $t->emd_exempt ? __('EMD exempt') : ($t->emd_amount !== null ? __('EMD') . ' ' . \AppModules\Crm\Support\Money::num((float) $t->emd_amount) : '') }}</div></td>
                            <td>{{ $t->owner_name ?: '--' }}</td>
                            <td>{{ $t->next_action ?: '--' }}<div class="crm-muted">{{ $t->next_action_date ? \Carbon\Carbon::parse($t->next_action_date)->format(company()->date_format) : '' }}</div></td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><x-cards.no-record icon="file-contract" message="{{ $filtering || request()->anyFilled(['band', 'approval']) ? __('No tender matches these filters.') : __('No tenders yet. Register one, or import a sheet.') }}" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('recruitment.partials.list-footer', ['paginator' => $tenders])
    </div>
</div>
@include('recruitment.partials.standard-bar', ['form' => '#tn-filter', 'active' => $filtering, 'searchLabel' => 'Search tenders'])
@endsection

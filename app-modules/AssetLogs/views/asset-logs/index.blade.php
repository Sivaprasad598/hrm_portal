@extends('layouts.app')

{{-- Assets -> Asset Logs: who added, changed, assigned and deleted what. Deleted assets stay listed. --}}
@section('content')
@include('crm::partials.styles')
@php
    use AppModules\AssetLogs\Services\AssetLog;
    use Carbon\Carbon;
    $tz = company()->timezone;
    $fmt = company()->date_format;
    $filtering = request()->anyFilled(['person', 'from', 'to', 'search']);
    $keep = request()->only(['person', 'from', 'to', 'search']);
    $to_ = fn (array $q) => route('asset-logs.index', array_filter($q + $keep));
    $groupColours = ['added' => '#039855', 'edited' => '#175cd3', 'deleted' => '#d92d20', 'handover' => '#6172f3', 'other' => '#f79009'];
@endphp
<style>
    .al-tag { display: inline-flex; align-items: center; gap: 6px; font-size: 12.5px; font-weight: 600; color: var(--c); white-space: nowrap; }
    .al-tag::before { content: ''; width: 8px; height: 8px; border-radius: 50%; background: var(--c); }
    .al-dot { width: 8px; height: 8px; border-radius: 50%; background: var(--c); display: inline-block; }
</style>
<div class="content-wrapper" data-swap-links>
    <form method="GET" action="{{ route('asset-logs.index') }}" id="asset-log-filter" class="bg-white rounded b-shadow-4 p-3 mb-3">
        @if ($show)<input type="hidden" name="show" value="{{ $show }}">@endif
        <div class="row align-items-end">
            <div class="col-md-3 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Done by') }}</label>
                <select name="person" class="form-control select-picker" data-live-search="true" data-size="8"><option value="">{{ __('All') }}</option>
                    @foreach ($people as $p)<option value="{{ $p->id }}" @selected((string) request('person') === (string) $p->id)>{{ $p->name }}</option>@endforeach</select></div>
            <div class="col-md-2 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('From') }}</label><input type="date" name="from" value="{{ request('from') }}" class="form-control f-14"></div>
            <div class="col-md-2 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('To') }}</label><input type="date" name="to" value="{{ request('to') }}" class="form-control f-14"></div>
            <div class="col-md-5 col-12 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Search') }}</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control f-14" placeholder="{{ __('Asset, code, serial number, employee') }}"></div>
        </div>
    </form>

    <div class="crm-chips">
        <a href="{{ $to_([]) }}" class="crm-chip {{ $show ? '' : 'is-active' }}">{{ __('All') }} <b>{{ $total }}</b></a>
        @foreach (AssetLog::GROUPS as $key => [$label])
            <a href="{{ $to_(['show' => $key]) }}" class="crm-chip {{ $show === $key ? 'is-active' : '' }}"><span class="al-dot" style="--c: {{ $groupColours[$key] }}"></span>{{ __t($label) }} <b>{{ $counts[$key] }}</b></a>
        @endforeach
        <a href="{{ $to_(['show' => $show, 'format' => 'xlsx']) }}" class="crm-chip no-swap ml-auto" download><i class="fa fa-file-excel"></i>{{ __('Excel') }}</a>
        <a href="{{ $to_(['show' => $show, 'format' => 'csv']) }}" class="crm-chip no-swap" download>CSV</a>
    </div>

    <div class="crm-card rc-list-card">
        <div class="table-responsive"><table class="crm-table">
            <thead><tr><th>{{ __('When') }}</th><th>{{ __('Action') }}</th><th>{{ __('Asset') }}</th><th>{{ __('Type') }}</th><th>{{ __('Details') }}</th><th>{{ __('Done by') }}</th></tr></thead>
            <tbody>
                @forelse ($rows as $r)
                    @php
                        $at = Carbon::parse($r->created_at)->timezone($tz);
                        [$label, $colour] = AssetLog::ACTIONS[$r->action] ?? [ucfirst($r->action), '#667085'];
                        $changes = json_decode((string) $r->changes, true) ?: [];
                    @endphp
                    <tr>
                        <td class="text-nowrap">{{ $at->translatedFormat($fmt) }}<div class="crm-muted">{{ $at->format('h:i A') }}</div></td>
                        <td><span class="al-tag" style="--c: {{ $colour }}">{{ __t($label) }}</span></td>
                        <td>@if ($r->asset_id && isset($there[$r->asset_id]))<a href="{{ route('assets.show', $r->asset_id) }}" class="openRightModal text-dark f-w-500">{{ $r->asset_name }}</a>@else<span class="f-w-500">{{ $r->asset_name }}</span>@endif
                            <div class="crm-muted">{{ implode(' · ', array_filter([$r->asset_code, $r->serial_number])) }}</div></td>
                        <td>{{ $r->subject === 'type' ? __('Asset type') : ($r->type_name ?: '--') }}</td>
                        <td class="f-13" style="min-width: 220px">
                            @if ($r->employee_name)<div>{{ $r->action === 'assigned' ? __('To :v1', ['v1' => $r->employee_name]) : __('From :v1', ['v1' => $r->employee_name]) }}</div>@endif
                            @if ($r->notes)<div>{{ $r->notes }}</div>@endif
                            @foreach ($changes as $c)
                                <div><span class="crm-muted">{{ __t($c['field']) }}:</span> @if ($r->action === 'deleted'){{ $c['from'] }}@else{{ $c['from'] ?? '--' }} → {{ $c['to'] ?? '--' }}@endif</div>
                            @endforeach
                            @if (!$r->employee_name && !$r->notes && !$changes)<span class="crm-muted">--</span>@endif
                        </td>
                        <td>{{ $r->done_by_name ?: __('System') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-cards.no-record icon="history" message="{{ $filtering || $show ? __('Nothing matches these filters.') : __('Nothing logged yet. Every asset added, changed, assigned or deleted shows here.') }}" /></td></tr>
                @endforelse
            </tbody>
        </table></div>
        @include('recruitment.partials.list-footer', ['paginator' => $rows])
    </div>
</div>
@include('recruitment.partials.standard-bar', ['form' => '#asset-log-filter', 'active' => $filtering, 'searchLabel' => 'Search asset logs'])
@endsection

@extends('layouts.app')

{{-- Leave Management -> Permission Requests, for HR (PermissionRequestController). --}}
@section('content')
@include('crm::partials.styles')
@php
    use AppModules\TimePermissions\Services\TimePermissions;
    $filtering = request()->anyFilled(['from', 'to', 'search']);
    $to_ = fn (string $show) => route('time-permissions.index', array_filter(['show' => $show] + \App\Services\Access\HrTeam::carry() + request()->only(['from', 'to', 'search'])));
@endphp
<div class="content-wrapper" data-swap-links>
    <form method="GET" action="{{ route('time-permissions.index') }}" id="permission-filter" class="bg-white rounded b-shadow-4 p-3 mb-3">
        <input type="hidden" name="show" value="{{ $show }}">
        @if (\App\Services\Access\HrTeam::viewing())<input type="hidden" name="team" value="1">@endif
        <div class="row align-items-end">
            <div class="col-md-3 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('From') }}</label><input type="date" name="from" value="{{ request('from') }}" class="form-control f-14" onchange="PageSwap.submit(this.form)"></div>
            <div class="col-md-3 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('To') }}</label><input type="date" name="to" value="{{ request('to') }}" class="form-control f-14" onchange="PageSwap.submit(this.form)"></div>
            <div class="col-md-6 col-12 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Search') }}</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control f-14" placeholder="{{ __('Employee name or code') }}"></div>
        </div>
    </form>

    <a href="{{ route('time-permissions.create') }}" class="btn btn-primary rounded f-14 openRightModal"><i class="fa fa-plus mr-1"></i>{{ __('Add Permission') }}</a>
    <a href="{{ route('time-permissions.settings') }}" class="btn btn-secondary rounded f-14 openRightModal"><i class="fa fa-cog mr-1"></i>{{ __('Limits') }}</a>

    <div class="crm-chips">
        @foreach (array_map(fn ($s) => $s[0], TimePermissions::STATUSES) + ['all' => 'All'] as $key => $label)
            <a href="{{ $to_($key) }}" class="crm-chip {{ $show === $key ? 'is-active' : '' }}">{{ __t($label) }} <b>{{ $key === 'all' ? $total : ($counts[$key] ?? 0) }}</b></a>
        @endforeach
    </div>

    <div class="crm-card rc-list-card">
        <div class="table-responsive"><table class="crm-table">
            <thead><tr><th>{{ __('Employee') }}</th><th>{{ __('Date') }}</th><th>{{ __('Time') }}</th><th>{{ __('That month') }}</th><th>{{ __('Overall taken') }}</th><th>{{ __('Reason') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
            <tbody>
                @forelse ($rows as $r)
                    @php
                        [$label, $colour] = TimePermissions::STATUSES[$r->status];
                        $link = route('time-permissions.show', $r->id);
                        $u = $usages[substr((string) $r->date, 0, 7)][(int) $r->user_id];
                        $act = TimePermissions::canAct($r);
                    @endphp
                    <tr>
                        <td><a href="{{ $link }}" class="openRightModal text-dark f-w-500">{{ $r->name }}</a><div class="crm-muted">{{ $r->code }}</div></td>
                        <td class="text-nowrap">{{ \Carbon\Carbon::parse($r->date)->translatedFormat(company()->date_format) }}</td>
                        <td class="text-nowrap">{{ TimePermissions::hours($r) }}</td>
                        <td class="text-nowrap">{{ TimePermissions::used($u)[0] }}<div class="crm-muted">{{ TimePermissions::used($u)[1] }}</div></td>
                        <td class="text-nowrap">{{ $u['total'] }}@if ($u['total']) <span class="crm-muted">({{ TimePermissions::length($u['total_minutes']) }})</span>@endif</td>
                        <td class="f-13" style="min-width: 150px">{{ \Illuminate\Support\Str::limit($r->reason ?: '--', 80) }}</td>
                        <td class="text-nowrap"><b class="f-13" style="color: {{ $colour }}">{{ __t($label) }}</b>@if ($r->decided_name)<div class="crm-muted">{{ $r->decided_name }}</div>@endif</td>
                        <td class="text-right"><a href="{{ $link }}" class="btn {{ $act ? 'btn-primary' : 'btn-secondary' }} btn-sm openRightModal" data-no-bar>{{ $act ? __('Review') : __('View') }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8"><x-cards.no-record icon="clock" message="{{ $filtering ? __('Nothing matches these filters.') : __('No permission requests here.') }}" /></td></tr>
                @endforelse
            </tbody>
        </table></div>
        @include('recruitment.partials.list-footer', ['paginator' => $rows])
    </div>
    @if ($open)<a href="{{ route('time-permissions.show', $open) }}" class="openRightModal d-none" id="tp-open" data-no-bar></a>@endif
</div>
@include('recruitment.partials.standard-bar', ['form' => '#permission-filter', 'active' => $filtering, 'searchLabel' => __('Search requests')])
@if ($open)
<script>
    // from the bell: open the request, once
    $(function () {
        setTimeout(function () { $('#tp-open').trigger('click'); }, 300);
        history.replaceState(history.state, '', @json(route('time-permissions.index', \App\Services\Access\HrTeam::carry())));
    });
</script>
@endif
@endsection

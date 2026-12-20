@extends('layouts.app')

{{-- Shift change requests, for those who decide them. --}}
@section('content')
@include('crm::partials.styles')
@php
    use App\Services\Leaves\LeaveApprovals;
    use AppModules\Shifts\Services\ShiftRequests;
    $filtering = request()->anyFilled(['shift', 'from', 'to', 'search']);
    $to_ = fn (string $show) => route('shift-requests.index', array_filter(['show' => $show] + \App\Services\Access\HrTeam::carry() + request()->only(['shift', 'from', 'to', 'search'])));
    $chips = ['waiting' => 'Waiting for me'] + array_map(fn ($s) => $s[0], array_diff_key(ShiftRequests::STATUSES, ['withdrawn' => 1])) + ['all' => 'All'];
@endphp
<div class="content-wrapper" data-swap-links>
    <form method="GET" action="{{ route('shift-requests.index') }}" id="shift-request-filter" class="bg-white rounded b-shadow-4 p-3 mb-3">
        @if (\App\Services\Access\HrTeam::viewing())<input type="hidden" name="team" value="1">@endif
        <input type="hidden" name="show" value="{{ $show }}">
        <div class="row align-items-end">
            <div class="col-md-3 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Shift asked for') }}</label>
                <select name="shift" class="form-control select-picker"><option value="">{{ __('All') }}</option>
                    @foreach ($shifts as $s)<option value="{{ $s->id }}" @selected((string) request('shift') === (string) $s->id)>{{ $s->shift_name }}</option>@endforeach</select></div>
            <div class="col-md-2 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('From') }}</label><input type="date" name="from" value="{{ request('from') }}" class="form-control f-14" onchange="PageSwap.submit(this.form)"></div>
            <div class="col-md-2 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('To') }}</label><input type="date" name="to" value="{{ request('to') }}" class="form-control f-14" onchange="PageSwap.submit(this.form)"></div>
            <div class="col-md-5 col-12 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Search') }}</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control f-14" placeholder="{{ __('Employee name or code') }}"></div>
        </div>
    </form>

    @include('shifts::tabs')
    <div class="crm-chips">
        @foreach ($chips as $key => $label)
            <a href="{{ $to_($key) }}" class="crm-chip {{ $show === $key ? 'is-active' : '' }}">{{ __t($label) }} <b>{{ $key === 'all' ? $total : ($counts[$key] ?? 0) }}</b></a>
        @endforeach
    </div>

    <div class="crm-card rc-list-card">
        <div class="table-responsive"><table class="crm-table">
            <thead><tr><th>{{ __('Employee') }}</th><th>{{ __('Days') }}</th><th>{{ __('Shift change') }}</th><th>{{ __('Reason') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
            <tbody>
                @forelse ($rows as $r)
                    @php [$label, $colour] = ShiftRequests::STATUSES[$r->status]; $link = route('shift-requests.show', $r->id); @endphp
                    <tr>
                        <td><a href="{{ $link }}" class="openRightModal text-dark f-w-500">{{ $r->name }}</a><div class="crm-muted">{{ $r->code }}</div></td>
                        <td>{{ ShiftRequests::when($r) }}<div class="crm-muted">{{ __t(ShiftRequests::KINDS[$r->kind]) }}</div></td>
                        <td>{{ $r->current_name ?: '--' }} → <b>{{ $r->shift_name ?: '--' }}</b></td>
                        <td class="f-13" style="min-width: 160px">{{ \Illuminate\Support\Str::limit($r->reason ?: '--', 90) }}</td>
                        <td class="text-nowrap"><b class="f-13" style="color: {{ $colour }}">{{ __t($label) }}</b>@if ($r->status === 'pending')<div class="crm-muted">{{ __('With :v1', ['v1' => __t(LeaveApprovals::label($r->step))]) }}</div>@endif</td>
                        <td class="text-right"><a href="{{ $link }}" class="btn btn-secondary btn-sm openRightModal" data-no-bar>{{ ShiftRequests::canAct($r) === 'step' ? __('Review') : __('View') }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-cards.no-record icon="clock" message="{{ $show === 'waiting' ? __('Nothing is waiting for you.') : ($filtering ? __('Nothing matches these filters.') : __('No shift change requests here.')) }}" /></td></tr>
                @endforelse
            </tbody>
        </table></div>
        @include('recruitment.partials.list-footer', ['paginator' => $rows])
    </div>
    @if ($open)<a href="{{ route('shift-requests.show', $open) }}" class="openRightModal d-none" id="sr-open" data-no-bar></a>@endif
</div>
@include('recruitment.partials.standard-bar', ['form' => '#shift-request-filter', 'active' => $filtering, 'searchLabel' => __('Search requests')])
@if ($open)
<script>
    // from the bell: open the request, once
    $(function () {
        setTimeout(function () { $('#sr-open').trigger('click'); }, 300);
        history.replaceState(history.state, '', @json(route('shift-requests.index', \App\Services\Access\HrTeam::carry())));
    });
</script>
@endif
@endsection

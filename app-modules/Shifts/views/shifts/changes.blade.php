@extends('layouts.app')

{{-- Every change of anybody's shift: old, new, who, when, why. --}}
@section('content')
@include('crm::partials.styles')
@php $filtering = request()->anyFilled(['kind', 'from', 'to', 'search']); @endphp
<div class="content-wrapper" data-swap-links>
    <form method="GET" action="{{ route('shift-requests.changes') }}" id="shift-change-filter" class="bg-white rounded b-shadow-4 p-3 mb-3">
        @if (\App\Services\Access\HrTeam::viewing())<input type="hidden" name="team" value="1">@endif
        <div class="row align-items-end">
            <div class="col-md-3 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('How') }}</label>
                <select name="kind" class="form-control select-picker"><option value="">{{ __('All') }}</option>
                    @foreach (\AppModules\Shifts\Services\ShiftMonth::KINDS as $k => $l)<option value="{{ $k }}" @selected(request('kind') === $k)>{{ __t($l) }}</option>@endforeach</select></div>
            <div class="col-md-2 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('From') }}</label><input type="date" name="from" value="{{ request('from') }}" class="form-control f-14" onchange="PageSwap.submit(this.form)"></div>
            <div class="col-md-2 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('To') }}</label><input type="date" name="to" value="{{ request('to') }}" class="form-control f-14" onchange="PageSwap.submit(this.form)"></div>
            <div class="col-md-5 col-12 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Search') }}</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control f-14" placeholder="{{ __('Employee name or code') }}"></div>
        </div>
    </form>
    @include('shifts::tabs')
    <div class="crm-card rc-list-card">
        @include('shifts::log', ['who' => true])
        @include('recruitment.partials.list-footer', ['paginator' => $rows])
    </div>
</div>
@include('recruitment.partials.standard-bar', ['form' => '#shift-change-filter', 'active' => $filtering, 'searchLabel' => __('Search changes')])
@endsection

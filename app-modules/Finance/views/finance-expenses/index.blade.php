@extends('layouts.app')

{{-- Finance -> Expenses (ExpenseController::index): the period's spend, what waits for approval or payment, then every
     expense - company bills and employee claims. Filters at the top right apply at once; add / view / pay in the side panel. --}}
@section('content')
@include('recruitment.partials.styles')
@include('finance-expenses.styles')
@php
    use AppModules\Finance\Services\Expenses;
    $money = fn ($v) => Expenses::money($v);
    $q = fn (array $extra) => route('finance.expenses.index', array_filter(array_merge(request()->except(['page']), $extra), fn ($v) => $v !== null && $v !== ''));
    $filtering = request()->anyFilled(['kind', 'category', 'project', 'person', 'search']) || request('period', $periodKey) !== 'fy-' . \AppModules\Finance\Services\GstInvoice::financialYear(now());
    $periodName = $months[$periodKey] ?? 'the period';
@endphp
<div class="content-wrapper" data-swap-links>

    <form method="GET" action="{{ route('finance.expenses.index') }}" id="rc-filter-form" class="bg-white rounded b-shadow-4 p-3 mb-3">
        @if (request('show'))<input type="hidden" name="show" value="{{ request('show') }}">@endif
        <div class="row align-items-end">
            <div class="col-md-2 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Period') }}</label>
                <select name="period" class="form-control select-picker" data-size="10">
                    @foreach ($months as $k => $l)<option value="{{ $k }}" @selected($periodKey === $k)>{{ $l }}</option>@endforeach
                </select></div>
            <div class="col-md-2 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Kind') }}</label>
                <select name="kind" class="form-control select-picker"><option value="">{{ __('All') }}</option>
                    <option value="company" @selected(request('kind') === 'company')>{{ __('Company expenses') }}</option><option value="claim" @selected(request('kind') === 'claim')>{{ __('Employee claims') }}</option></select></div>
            <div class="col-md-2 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Category') }}</label>
                <select name="category" class="form-control select-picker" data-size="8"><option value="">{{ __('All') }}</option>
                    @foreach ($categories as $c)<option value="{{ $c->id }}" @selected(request('category') == $c->id)>{{ $c->category_name }}</option>@endforeach</select></div>
            <div class="col-md-2 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Project') }}</label>
                <select name="project" class="form-control select-picker" data-live-search="true" data-size="8"><option value="">{{ __('All') }}</option>
                    @foreach ($projects as $p)<option value="{{ $p->id }}" @selected(request('project') == $p->id)>{{ $p->project_name }}</option>@endforeach</select></div>
            <div class="col-md-2 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Person') }}</label>
                <select name="person" class="form-control select-picker" data-live-search="true" data-size="8"><option value="">{{ __('All') }}</option>
                    @foreach ($people as $u)<option value="{{ $u->id }}" @selected(request('person') == $u->id)>{{ $u->name }}</option>@endforeach</select></div>
            <div class="col-md-2 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Search') }}</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control f-14" placeholder="{{ __('What, vendor, bill no.') }}"></div>
        </div>
    </form>

    <div class="d-inline-flex" data-rc-bar data-no-bar>
        <a href="{{ route('finance.expenses.create') }}" class="btn btn-primary openRightModal"><i class="fa fa-plus mr-1"></i>{{ __('Add Expense') }}</a>
        <a href="{{ route('finance.expenses.create', ['kind' => 'claim']) }}" class="btn btn-secondary openRightModal ml-2" title="{{ __('An expense you paid yourself, to be paid back') }}"><i class="fa fa-receipt mr-1"></i>{{ __('My Claim') }}</a>
        <a href="{{ route('finance.expenses.recurring') }}" class="btn btn-secondary ml-2" title="{{ __('Rent, internet ... made every month') }}"><i class="fa fa-redo mr-1"></i>{{ __('Recurring') }}</a>
        <a href="{{ route('finance.expenses.categories') }}" class="btn btn-secondary openRightModal ml-2" title="{{ __('Categories') }}"><i class="fa fa-tags"></i></a>
    </div>

    <div class="iv-tiles">
        <div class="iv-tile"><span>{{ __('Spent · :v1', ['v1' => $periodName]) }}</span><b>{{ $money($summary['spent']) }}</b><small>{{ $summary['count'] }} {{ __('approved') }} {{ \Illuminate\Support\Str::plural('expense', $summary['count']) }}</small></div>
        <div class="iv-tile"><span>{{ __('GST in it (input)') }}</span><b>{{ $money($summary['gst']) }}</b><small>{{ __('on bills with GST') }}</small></div>
        <div class="iv-tile {{ $summary['toPay'] > 0 ? 'is-warn' : '' }}"><span>{{ __('To pay') }}</span><b>{{ $money($summary['toPay']) }}</b><small>{{ __(':v1 approved, not paid yet', ['v1' => $summary['toPayCount']]) }}</small></div>
        <div class="iv-tile {{ $summary['waiting'] ? 'is-warn' : '' }}"><span>{{ __('Claims waiting') }}</span><b>{{ $summary['waiting'] }}</b><small>{{ __(':v1 to approve', ['v1' => $money($summary['waitingValue'])]) }}</small></div>
    </div>

    @if ($byCategory->count())
        <div class="fx-card py-2"><div class="fx-cats"><span>{{ __('By category:') }}</span>
            @foreach ($byCategory as $c)<span>{{ $c->name }} <b>{{ $money($c->total) }}</b></span>@endforeach</div></div>
    @endif

    <div class="fx-chips">
        <a href="{{ $q(['show' => null]) }}" class="fx-chip {{ $show === 'all' ? 'is-on' : '' }}">{{ __('All · :v1', ['v1' => $periodName]) }}</a>
        <a href="{{ $q(['show' => 'approve']) }}" class="fx-chip {{ $show === 'approve' ? 'is-on' : '' }}"><i class="fa fa-hourglass-half"></i>{{ __('Claims to approve') }} <b>{{ $summary['waiting'] }}</b></a>
        <a href="{{ $q(['show' => 'pay']) }}" class="fx-chip {{ $show === 'pay' ? 'is-on' : '' }}"><i class="fa fa-wallet"></i>{{ __('To pay') }} <b>{{ $summary['toPayCount'] }}</b></a>
        <a href="{{ $q(['show' => 'paid']) }}" class="fx-chip {{ $show === 'paid' ? 'is-on' : '' }}">{{ __('Paid') }}</a>
        <a href="{{ $q(['show' => 'rejected']) }}" class="fx-chip {{ $show === 'rejected' ? 'is-on' : '' }}">{{ __('Rejected') }}</a>
    </div>

    <div class="rc-list-card">
        <div class="table-responsive">
            <table class="table iv-table mb-0">
                <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Expense') }}</th><th>{{ __('Paid to · by') }}</th><th>{{ __('Kind') }}</th><th class="text-right">{{ __('Amount') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($expenses as $e)
                        @php [$label, $tone] = Expenses::state($e); @endphp
                        <tr class="{{ $e->status === 'rejected' ? 'is-off' : '' }}">
                            <td class="text-nowrap">{{ \Carbon\Carbon::parse($e->purchase_date)->format('d M Y') }}</td>
                            <td><a href="{{ route('finance.expenses.show', $e->id) }}" class="iv-no openRightModal">{{ $e->item_name }}</a>
                                <small>{{ $e->category_name ?: 'No category' }}{{ $e->project_name ? ' · ' . $e->project_name : '' }}{{ $e->expenses_recurring_id ? ' · recurring' : '' }}</small></td>
                            <td>{{ $e->purchase_from ?: '—' }}<small>{{ $e->kind === 'claim' ? 'claimed by ' . ($e->user_name ?: '—') : ($e->bill_no ? 'bill ' . $e->bill_no : '') }}</small></td>
                            <td><span class="iv-pill {{ $e->kind === 'claim' ? 'iv-pill--violet' : 'iv-pill--grey' }}">{{ $e->kind === 'claim' ? 'Claim' : 'Company' }}</span></td>
                            <td class="text-right text-nowrap"><b>{{ $money($e->price) }}</b>@if ((float) $e->gst_amount > 0)<small>GST {{ $money($e->gst_amount) }}</small>@endif</td>
                            <td><span class="iv-pill iv-pill--{{ $tone }}">{{ $label }}</span></td>
                            <td class="text-right text-nowrap">
                                @if ($e->bill)<a href="{{ route('finance.expenses.bill', $e->id) }}" target="_blank" class="iv-icon" title="{{ __('The bill') }}"><i class="fa fa-paperclip"></i></a>@endif
                                <a href="{{ route('finance.expenses.show', $e->id) }}" class="iv-icon openRightModal" title="{{ __('Open') }}"><i class="fa fa-chevron-right"></i></a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="p-4"><x-cards.no-record icon="receipt" message="{{ $filtering || $show !== 'all' ? 'No expenses match.' : 'No expenses in this period. Add one with Add Expense.' }}" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('recruitment.partials.list-footer', ['paginator' => $expenses, 'sizes' => [25, 50, 100]])
    </div>
</div>
@include('recruitment.partials.standard-bar', ['form' => '#rc-filter-form', 'searchLabel' => 'Search expenses', 'active' => $filtering])
@endsection

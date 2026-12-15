@extends('layouts.app')

{{-- My Space -> My Expense Claims (ExpenseController::mine): what I paid for work and wait to get back; for managers, the
     claims of the people who report to them that wait for a decision. New claim / open one in the side panel. --}}
@section('content')
@include('recruitment.partials.styles')
@include('finance-expenses.styles')
@php
    use AppModules\Finance\Services\Expenses;
    $money = fn ($v) => Expenses::money($v);
    $d = fn ($v) => \Carbon\Carbon::parse($v)->translatedFormat('d M Y');
@endphp
<div class="content-wrapper" data-swap-links>

    <form method="GET" action="{{ route('finance.claims.mine') }}" id="rc-filter-form" class="bg-white rounded b-shadow-4 p-3 mb-3">
        <div class="row align-items-end">
            <div class="col-md-3 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Show') }}</label>
                <select name="show" class="form-control select-picker"><option value="">{{ __('All my claims') }}</option>
                    <option value="pending" @selected($show === 'pending')>{{ __('Waiting approval') }}</option>
                    <option value="approved" @selected($show === 'approved')>{{ __('Approved') }}</option>
                    <option value="rejected" @selected($show === 'rejected')>{{ __('Rejected') }}</option></select></div>
        </div>
    </form>

    <div class="d-inline-flex" data-rc-bar data-no-bar>
        <a href="{{ route('finance.expenses.create', ['kind' => 'claim']) }}" class="btn btn-primary openRightModal"><i class="fa fa-plus mr-1"></i>{{ __('New Claim') }}</a>
    </div>

    <div class="iv-tiles" style="grid-template-columns:repeat(3,1fr)">
        <div class="iv-tile {{ $totals['waiting'] > 0 ? 'is-warn' : '' }}"><span>{{ __('Waiting approval') }}</span><b>{{ $money($totals['waiting']) }}</b><small>{{ __('with your manager') }}</small></div>
        <div class="iv-tile"><span>{{ __('To receive') }}</span><b>{{ $money($totals['toReceive']) }}</b><small>{{ __('approved, Finance to pay') }}</small></div>
        <div class="iv-tile"><span>{{ __('Received this year') }}</span><b>{{ $money($totals['received']) }}</b><small>{{ __('since 1 Jan') }}</small></div>
    </div>

    @if ($toApprove->count())
        <div class="fx-card">
            <h5><i class="fa fa-hourglass-half mr-1"></i>{{ __('Waiting for your decision · :v1', ['v1' => $toApprove->count()]) }}</h5>
            <div class="table-responsive">
                <table class="table iv-table mb-0">
                    <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Who') }}</th><th>{{ __('Claim') }}</th><th class="text-right">{{ __('Amount') }}</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($toApprove as $e)
                            <tr>
                                <td class="text-nowrap">{{ $d($e->purchase_date) }}</td>
                                <td>{{ $e->user_name ?: '—' }}</td>
                                <td><a href="{{ route('finance.expenses.show', $e->id) }}" class="iv-no openRightModal">{{ $e->item_name }}</a><small>{{ $e->category_name ? __t($e->category_name) : __('No category') }}</small></td>
                                <td class="text-right text-nowrap"><b>{{ $money($e->price) }}</b></td>
                                <td class="text-right">@if ($e->bill)<a href="{{ route('finance.expenses.bill', $e->id) }}" target="_blank" class="iv-icon" title="{{ __('The bill') }}"><i class="fa fa-paperclip"></i></a>@endif
                                    <a href="{{ route('finance.expenses.show', $e->id) }}" class="btn btn-sm btn-primary openRightModal">{{ __('Decide') }}</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="rc-list-card">
        <div class="table-responsive">
            <table class="table iv-table mb-0">
                <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Claim') }}</th><th>{{ __('Paid to') }}</th><th class="text-right">{{ __('Amount') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($claims as $e)
                        @php [$label, $tone] = Expenses::state($e); @endphp
                        <tr class="{{ $e->status === 'rejected' ? 'is-off' : '' }}">
                            <td class="text-nowrap">{{ $d($e->purchase_date) }}</td>
                            <td><a href="{{ route('finance.expenses.show', $e->id) }}" class="iv-no openRightModal">{{ $e->item_name }}</a>
                                <small>{{ $e->category_name ? __t($e->category_name) : __('No category') }}{{ $e->project_name ? ' · ' . $e->project_name : '' }}</small></td>
                            <td>{{ $e->purchase_from ?: '—' }}</td>
                            <td class="text-right text-nowrap"><b>{{ $money($e->price) }}</b></td>
                            <td><span class="iv-pill iv-pill--{{ $tone }}">{{ $label }}</span>@if ($e->status === 'rejected' && $e->decision_note)<small>{{ \Illuminate\Support\Str::limit($e->decision_note, 60) }}</small>@endif</td>
                            <td class="text-right"><a href="{{ route('finance.expenses.show', $e->id) }}" class="iv-icon openRightModal" title="{{ __('Open') }}"><i class="fa fa-chevron-right"></i></a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-4"><x-cards.no-record icon="receipt" message="{{ $show ? __('No claims match.') : __('No claims yet. Paid for something for work? Add it with New Claim.') }}" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('recruitment.partials.list-footer', ['paginator' => $claims, 'sizes' => [25]])
    </div>
</div>
@include('recruitment.partials.standard-bar', ['form' => '#rc-filter-form', 'searchLabel' => 'Search claims', 'active' => (bool) $show])
@endsection

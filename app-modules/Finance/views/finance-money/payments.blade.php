@extends('layouts.app')

{{-- Finance -> Payments (PaymentController::index): money received against invoices in the year - the receipts, the TDS
     clients kept, and what is still owed. Record a payment / open a receipt in the side panel. --}}
@section('content')
@include('recruitment.partials.styles')
@include('finance-expenses.styles')
@php
    use AppModules\Finance\Services\Receivables;
    $money = fn ($v) => Receivables::money($v);
    $filtering = request()->anyFilled(['mode', 'client', 'search', 'show']) || $fyKey !== \AppModules\Finance\Services\GstInvoice::financialYear(now());
@endphp
<div class="content-wrapper" data-swap-links>

    <form method="GET" action="{{ route('finance.payments.index') }}" id="rc-filter-form" class="bg-white rounded b-shadow-4 p-3 mb-3">
        <div class="row align-items-end">
            <div class="col-md-2 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Financial year') }}</label>
                <select name="fy" class="form-control select-picker">@foreach ($years as $k => $l)<option value="{{ $k }}" @selected($fyKey === (string) $k)>{{ __t($l) }}</option>@endforeach</select></div>
            <div class="col-md-2 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Mode') }}</label>
                <select name="mode" class="form-control select-picker"><option value="">{{ __('All') }}</option>
                    @foreach (Receivables::MODES as $k => $l)<option value="{{ $k }}" @selected(request('mode') === $k)>{{ __t($l) }}</option>@endforeach</select></div>
            <div class="col-md-3 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Client') }}</label>
                <select name="client" class="form-control select-picker" data-live-search="true" data-size="8"><option value="">{{ __('All') }}</option>
                    @foreach ($clients as $c)<option value="{{ $c->id }}" @selected(request('client') == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
            <div class="col-md-2 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Show') }}</label>
                <select name="show" class="form-control select-picker"><option value="">{{ __('Receipts') }}</option><option value="cancelled" @selected(request('show') === 'cancelled')>{{ __('Cancelled receipts') }}</option></select></div>
            <div class="col-md-3 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Search') }}</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control f-14" placeholder="{{ __('Receipt, invoice, client, UTR') }}"></div>
        </div>
    </form>

    <div class="d-inline-flex" data-rc-bar data-no-bar>
        <a href="{{ route('finance.payments.create') }}" class="btn btn-primary openRightModal"><i class="fa fa-plus mr-1"></i>{{ __('Record Payment') }}</a>
        @include('crm::partials.export-links', ['class' => 'btn btn-secondary ml-2'])
    </div>

    <div class="iv-tiles">
        <div class="iv-tile"><span>{{ __('Received · :v1', ['v1' => $years[$fyKey] ?? 'FY']) }}</span><b>{{ $money($summary['received']) }}</b><small>{{ $summary['count'] }} {{ __t(\Illuminate\Support\Str::plural('receipt', $summary['count'])) }}</small></div>
        <div class="iv-tile"><span>{{ __('TDS kept by clients') }}</span><b>{{ $money($summary['tds']) }}</b><small>{{ __('to claim from Form 26AS') }}</small></div>
        <div class="iv-tile {{ $summary['owed'] > 0 ? 'is-warn' : '' }}"><span>{{ __('Still owed') }}</span><b>{{ $money($summary['owed']) }}</b><small>{{ __('on :v1', ['v1' => $summary['owedCount'] . ' ' . __t(\Illuminate\Support\Str::plural('invoice', $summary['owedCount']))]) }}</small></div>
        <div class="iv-tile {{ $summary['overdue'] > 0 ? 'is-bad' : '' }}"><span>{{ __('Overdue') }}</span><b>{{ $money($summary['overdue']) }}</b><small>{{ __(':v1 past the due date', ['v1' => $summary['overdueCount']]) }}</small></div>
    </div>

    <div class="rc-list-card">
        <div class="table-responsive">
            <table class="table iv-table mb-0">
                <thead><tr><th>{{ __('Receipt') }}</th><th>{{ __('Client') }}</th><th>{{ __('Invoice') }}</th><th>{{ __('Mode') }}</th><th class="text-right">{{ __('Received') }}</th><th class="text-right">TDS</th><th></th></tr></thead>
                <tbody>
                    @forelse ($payments as $p)
                        <tr class="{{ $p->status === 'complete' ? '' : 'is-off' }}">
                            <td><a href="{{ route('finance.payments.show', $p->id) }}" class="iv-no openRightModal">{{ $p->receipt_number }}</a>
                                <small>{{ \Carbon\Carbon::parse($p->paid_on)->translatedFormat('d M Y') }}{{ $p->status === 'complete' ? '' : ' · ' . __('cancelled') }}</small></td>
                            <td><b>{{ $p->client }}</b>@if ($p->project_name)<small>{{ $p->project_name }}</small>@endif</td>
                            <td>@if ($p->invoice_id)<a href="{{ route('invoices.show', $p->invoice_id) }}">{{ $p->invoice_number }}</a>@else — @endif</td>
                            <td>{{ __t(Receivables::MODES[$p->mode] ?? ($p->mode ?: '—')) }}@if ($p->reference)<small>{{ $p->reference }}</small>@endif</td>
                            <td class="text-right text-nowrap"><b>{{ Receivables::money($p->amount, $p) }}</b></td>
                            <td class="text-right text-nowrap">{{ (float) $p->tds_amount > 0 ? Receivables::money($p->tds_amount, $p) : '—' }}</td>
                            <td class="text-right text-nowrap">
                                <a href="{{ route('finance.payments.receipt', $p->id) }}" class="iv-icon" title="{{ __('Receipt PDF') }}"><i class="fa fa-file-pdf"></i></a>
                                <a href="{{ route('finance.payments.show', $p->id) }}" class="iv-icon openRightModal" title="{{ __('Open') }}"><i class="fa fa-chevron-right"></i></a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="p-4"><x-cards.no-record icon="wallet" message="{{ $filtering ? __('No receipts match.') : __('No payments recorded this year. Record one with Record Payment, or from the invoice.') }}" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('recruitment.partials.list-footer', ['paginator' => $payments, 'sizes' => [25, 50, 100]])
    </div>
</div>
@include('recruitment.partials.standard-bar', ['form' => '#rc-filter-form', 'searchLabel' => 'Search receipts', 'active' => $filtering])
@endsection

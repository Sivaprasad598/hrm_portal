@extends('layouts.app')

{{-- Finance -> Credit / Debit Notes (NoteController::index): GST notes against issued invoices, by financial year.
     New notes open in the side panel; a note opens as its own page with the PDF. --}}
@section('content')
@include('recruitment.partials.styles')
@include('finance-expenses.styles')
@php
    use AppModules\Finance\Services\Receivables;
    $money = fn ($v) => Receivables::money($v);
    $filtering = request()->anyFilled(['type', 'search', 'show']) || $fyKey !== \AppModules\Finance\Services\GstInvoice::financialYear(now());
@endphp
<div class="content-wrapper" data-swap-links>

    <form method="GET" action="{{ route('finance.notes.index') }}" id="rc-filter-form" class="bg-white rounded b-shadow-4 p-3 mb-3">
        <div class="row align-items-end">
            <div class="col-md-3 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Financial year') }}</label>
                <select name="fy" class="form-control select-picker">@foreach ($years as $k => $l)<option value="{{ $k }}" @selected($fyKey === (string) $k)>{{ $l }}</option>@endforeach</select></div>
            <div class="col-md-3 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Type') }}</label>
                <select name="type" class="form-control select-picker"><option value="">{{ __('Both') }}</option>
                    <option value="credit" @selected(request('type') === 'credit')>{{ __('Credit notes') }}</option><option value="debit" @selected(request('type') === 'debit')>{{ __('Debit notes') }}</option></select></div>
            <div class="col-md-3 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Show') }}</label>
                <select name="show" class="form-control select-picker"><option value="">{{ __('Issued') }}</option><option value="cancelled" @selected(request('show') === 'cancelled')>{{ __('Cancelled') }}</option></select></div>
            <div class="col-md-3 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Search') }}</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control f-14" placeholder="{{ __('Note, invoice, client') }}"></div>
        </div>
    </form>

    <div class="d-inline-flex" data-rc-bar data-no-bar>
        <a href="{{ route('finance.notes.create', ['type' => 'credit']) }}" class="btn btn-primary openRightModal"><i class="fa fa-minus-circle mr-1"></i>{{ __('Credit Note') }}</a>
        <a href="{{ route('finance.notes.create', ['type' => 'debit']) }}" class="btn btn-secondary openRightModal ml-2"><i class="fa fa-plus-circle mr-1"></i>{{ __('Debit Note') }}</a>
    </div>

    <div class="iv-tiles">
        <div class="iv-tile"><span>{{ __('Credit notes · :v1', ['v1' => $years[$fyKey] ?? 'FY']) }}</span><b>{{ $money($summary['credit']) }}</b><small>{{ $summary['creditCount'] }} {{ __('issued') }}</small></div>
        <div class="iv-tile"><span>{{ __('GST reduced') }}</span><b>{{ $money($summary['creditTax']) }}</b><small>{{ __('output tax given back') }}</small></div>
        <div class="iv-tile"><span>{{ __('Debit notes') }}</span><b>{{ $money($summary['debit']) }}</b><small>{{ $summary['debitCount'] }} {{ __('issued') }}</small></div>
        <div class="iv-tile"><span>{{ __('GST added') }}</span><b>{{ $money($summary['debitTax']) }}</b><small>{{ __('more output tax') }}</small></div>
    </div>

    <div class="rc-list-card">
        <div class="table-responsive">
            <table class="table iv-table mb-0">
                <thead><tr><th>{{ __('Note') }}</th><th>{{ __('Client') }}</th><th>{{ __('Against') }}</th><th>{{ __('Reason') }}</th><th class="text-right">{{ __('Taxable') }}</th><th class="text-right">GST</th><th class="text-right">{{ __('Total') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($notes as $n)
                        <tr class="{{ $n->status === 'issued' ? '' : 'is-off' }}">
                            <td><a href="{{ route('finance.notes.show', $n->id) }}" class="iv-no">{{ $n->number }}</a>
                                <small><span class="iv-pill {{ $n->type === 'credit' ? 'iv-pill--violet' : 'iv-pill--amber' }}" style="font-size:10.5px;padding:1px 7px">{{ $n->type === 'credit' ? __('Credit') : __('Debit') }}</span>
                                    {{ \Carbon\Carbon::parse($n->issue_date)->translatedFormat('d M Y') }}{{ $n->status === 'issued' ? '' : ' · ' . __('cancelled') }}</small></td>
                            <td><b>{{ $n->client }}</b></td>
                            <td><a href="{{ route('invoices.show', $n->invoice_id) }}">{{ $n->invoice_number }}</a></td>
                            <td>{{ __t(Receivables::REASONS[$n->type][$n->reason] ?? $n->reason) }}</td>
                            <td class="text-right">{{ Receivables::money($n->sub_total, $n) }}</td>
                            <td class="text-right">{{ Receivables::money($n->cgst + $n->sgst + $n->igst, $n) }}<small>{{ $n->supply_type === 'inter' ? 'IGST' : __('CGST+SGST') }}</small></td>
                            <td class="text-right"><b>{{ Receivables::money($n->total, $n) }}</b></td>
                            <td class="text-right text-nowrap"><a href="{{ route('finance.notes.download', $n->id) }}" class="iv-icon" title="PDF"><i class="fa fa-file-pdf"></i></a>
                                <a href="{{ route('finance.notes.show', $n->id) }}" class="iv-icon" title="{{ __('Open') }}"><i class="fa fa-chevron-right"></i></a></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="p-4"><x-cards.no-record icon="file-invoice" message="{{ $filtering ? __('No notes match.') : __('No credit or debit notes this year.') }}" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('recruitment.partials.list-footer', ['paginator' => $notes, 'sizes' => [25, 50, 100]])
    </div>
</div>
@include('recruitment.partials.standard-bar', ['form' => '#rc-filter-form', 'searchLabel' => 'Search notes', 'active' => $filtering])
@endsection

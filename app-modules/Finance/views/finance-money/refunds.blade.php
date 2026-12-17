@extends('layouts.app')

{{-- Finance -> Refunds (RefundController::index): refund vouchers in the year, and the invoices where the client is
     owed money back (more settled than billed, after a credit note). --}}
@section('content')
@include('recruitment.partials.styles')
@include('finance-expenses.styles')
@php
    use AppModules\Finance\Services\Receivables;
    $money = fn ($v) => Receivables::money($v);
    $filtering = request()->anyFilled(['search', 'show']) || $fyKey !== \AppModules\Finance\Services\GstInvoice::financialYear(now());
@endphp
<div class="content-wrapper" data-swap-links>

    <form method="GET" action="{{ route('finance.refunds.index') }}" id="rc-filter-form" class="bg-white rounded b-shadow-4 p-3 mb-3">
        <div class="row align-items-end">
            <div class="col-md-4 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Financial year') }}</label>
                <select name="fy" class="form-control select-picker">@foreach ($years as $k => $l)<option value="{{ $k }}" @selected($fyKey === (string) $k)>{{ $l }}</option>@endforeach</select></div>
            <div class="col-md-4 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Show') }}</label>
                <select name="show" class="form-control select-picker"><option value="">{{ __('Refunds') }}</option><option value="cancelled" @selected(request('show') === 'cancelled')>{{ __('Cancelled') }}</option></select></div>
            <div class="col-md-4 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Search') }}</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control f-14" placeholder="{{ __('Voucher, invoice, client, UTR') }}"></div>
        </div>
    </form>

    <div class="d-inline-flex" data-rc-bar data-no-bar>
        <a href="{{ route('finance.refunds.create') }}" class="btn btn-primary openRightModal"><i class="fa fa-undo mr-1"></i>{{ __('Refund Voucher') }}</a>
    </div>

    <div class="iv-tiles" style="grid-template-columns:repeat(3,1fr)">
        <div class="iv-tile"><span>{{ __('Refunded · :v1', ['v1' => $years[$fyKey] ?? 'FY']) }}</span><b>{{ $money($summary['refunded']) }}</b><small>{{ $summary['count'] }} {{ __t(\Illuminate\Support\Str::plural('voucher', $summary['count'])) }}</small></div>
        <div class="iv-tile {{ $summary['owed'] > 0 ? 'is-warn' : '' }}"><span>{{ __('Owed back to clients') }}</span><b>{{ $money($summary['owed']) }}</b><small>{{ __('on :v1', ['v1' => $owed->count() . ' ' . __t(\Illuminate\Support\Str::plural('invoice', $owed->count()))]) }}</small></div>
        <div class="iv-tile"><span>{{ __('How it works') }}</span><b style="font-size:14px;white-space:normal;font-weight:500">{{ __('Credit note on a paid invoice → refund the difference') }}</b></div>
    </div>

    @if ($owed->count())
        <div class="fx-card">
            <h5><i class="fa fa-hand-holding-usd mr-1"></i>{{ __('Owed back · :v1', ['v1' => $owed->count()]) }}</h5>
            <div class="table-responsive"><table class="table iv-table mb-0">
                <tbody>
                    @foreach ($owed as $i)
                        <tr><td><a href="{{ route('invoices.show', $i->id) }}" class="iv-no">{{ $i->invoice_number }}</a></td><td>{{ $i->client }}</td>
                            <td class="text-right"><b>{{ Receivables::money($i->credit, $i) }}</b></td>
                            <td class="text-right"><a href="{{ route('finance.refunds.create', ['invoice' => $i->id]) }}" class="btn btn-sm btn-primary openRightModal">{{ __('Refund') }}</a></td></tr>
                    @endforeach
                </tbody>
            </table></div>
        </div>
    @endif

    <div class="rc-list-card">
        <div class="table-responsive">
            <table class="table iv-table mb-0">
                <thead><tr><th>{{ __('Voucher') }}</th><th>{{ __('Client') }}</th><th>{{ __('Invoice') }}</th><th>{{ __('Mode') }}</th><th class="text-right">{{ __('Amount') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($refunds as $r)
                        <tr class="{{ $r->status === 'issued' ? '' : 'is-off' }}">
                            <td><a href="{{ route('finance.refunds.show', $r->id) }}" class="iv-no openRightModal">{{ $r->number }}</a>
                                <small>{{ \Carbon\Carbon::parse($r->refund_date)->translatedFormat('d M Y') }}{{ $r->status === 'issued' ? '' : ' · ' . __('cancelled') }}</small></td>
                            <td><b>{{ $r->client }}</b>@if ($r->reason)<small>{{ \Illuminate\Support\Str::limit($r->reason, 60) }}</small>@endif</td>
                            <td><a href="{{ route('invoices.show', $r->invoice_id) }}">{{ $r->invoice_number }}</a></td>
                            <td>{{ __t(Receivables::MODES[$r->mode] ?? $r->mode) }}@if ($r->reference)<small>{{ $r->reference }}</small>@endif</td>
                            <td class="text-right"><b>{{ Receivables::money($r->amount, $r) }}</b></td>
                            <td class="text-right text-nowrap"><a href="{{ route('finance.refunds.download', $r->id) }}" class="iv-icon" title="PDF"><i class="fa fa-file-pdf"></i></a>
                                <a href="{{ route('finance.refunds.show', $r->id) }}" class="iv-icon openRightModal" title="{{ __('Open') }}"><i class="fa fa-chevron-right"></i></a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-4"><x-cards.no-record icon="undo" message="{{ $filtering ? __('No refunds match.') : __('No refunds this year.') }}" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('recruitment.partials.list-footer', ['paginator' => $refunds, 'sizes' => [25, 50, 100]])
    </div>
</div>
@include('recruitment.partials.standard-bar', ['form' => '#rc-filter-form', 'searchLabel' => 'Search refunds', 'active' => $filtering])
@endsection

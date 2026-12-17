@extends('layouts.app')

@section('content')
@include('crm::partials.styles')
@include('crmtenders::tenders.styles')
@php use AppModules\CrmTenders\Services\BidWork; $show = request('show', 'open'); @endphp
<div class="content-wrapper" data-swap-links>
    <div class="d-flex flex-wrap align-items-center mb-3" style="gap: 10px">
        <a href="{{ route('crm.tenders.index') }}" class="btn btn-secondary rounded f-14"><i class="fa fa-list mr-1"></i>{{ __('Register') }}</a>
        <span class="crm-muted">{{ __('EMD, bid securities and performance guarantees given on tenders: what is still with the clients, and what is due back.') }}</span>
    </div>
    <div class="tn-kpis">
        <div class="tn-kpi"><b>₹{{ \AppModules\Crm\Support\Money::num((float) $totals['held']) }}</b><span>{{ __('Still with clients (:v1)', ['v1' => $totals['count']]) }}</span></div>
        <div class="tn-kpi"><b class="{{ $totals['due_count'] ? 'text-danger' : '' }}">₹{{ \AppModules\Crm\Support\Money::num((float) $totals['due']) }}</b><span>{{ __('Refund due now (:v1)', ['v1' => $totals['due_count']]) }}</span></div>
    </div>
    <div class="crm-chips">
        @foreach (['open' => 'Still with clients', 'due' => 'Refund due', 'expiring' => 'Validity ending in 30 days', 'all' => 'All'] as $k => $v)
            <a href="{{ route('crm.tenders.securities', ['show' => $k]) }}" class="crm-chip {{ $show === $k ? 'is-active' : '' }}">{{ __t($v) }}</a>
        @endforeach
    </div>
    <div class="crm-card rc-list-card">
        <div class="table-responsive">
            <table class="crm-table">
                <thead><tr><th>{{ __('Tender') }}</th><th>{{ __('What · how') }}</th><th class="text-right">{{ __('Amount') }}</th><th>{{ __('Reference') }}</th><th>{{ __('Valid until') }}</th><th>{{ __('Refund due') }}</th><th>{{ __('Status') }}</th></tr></thead>
                <tbody>
                    @forelse ($rows as $s)
                        @php $due = $s->refund_due && $s->refund_due <= now()->toDateString() && in_array($s->status, ['held', 'refund_requested'], true); @endphp
                        <tr>
                            <td><a href="{{ route('crm.tenders.show', $s->tender_id) }}?tab=emd" class="openRightModal text-dark f-w-500">{{ $s->title }}</a><div class="crm-muted">{{ $s->number }} · {{ __t(\AppModules\CrmTenders\Services\Tenders::STATUSES[$s->tender_status][0] ?? '') }}</div></td>
                            <td>{{ __t(BidWork::SECURITY_KINDS[$s->kind] ?? $s->kind) }}<div class="crm-muted">{{ __t(BidWork::SECURITY_MODES[$s->mode] ?? $s->mode) }}{{ $s->bank ? ' · ' . $s->bank : '' }}</div></td>
                            <td class="text-right">{{ $s->amount !== null ? \AppModules\Crm\Support\Money::num((float) $s->amount, 2) : '--' }}</td>
                            <td>{{ $s->reference ?: '--' }}</td>
                            <td>{{ $s->valid_until ? \Carbon\Carbon::parse($s->valid_until)->translatedFormat('d M Y') : '--' }}</td>
                            <td class="{{ $due ? 'text-danger f-w-500' : '' }}">{{ $s->refund_due ? \Carbon\Carbon::parse($s->refund_due)->translatedFormat('d M Y') : '--' }}</td>
                            <td>{{ __t(BidWork::SECURITY_STATUS[$s->status] ?? $s->status) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center crm-muted py-4">{{ __('Nothing here.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@extends('layouts.app')

{{-- Finance -> Recurring Invoices (RecurringInvoiceController::index): schedules that make an invoice every month / quarter /
     half-year / year from an invoice's lines - as a draft to check, or issued. Made each morning and when this page opens. --}}
@section('content')
@include('recruitment.partials.styles')
@include('finance-expenses.styles')
@php
    use AppModules\Finance\Services\RecurringInvoices;
    $money = fn ($v) => \AppModules\Finance\Services\Receivables::money($v);
    $filtering = request()->anyFilled(['search']) || $show !== 'active';
    $pill = ['active' => ['Running', 'green'], 'paused' => ['Paused', 'amber'], 'finished' => ['Finished', 'grey']];
@endphp
<div class="content-wrapper" data-swap-links>

    <form method="GET" action="{{ route('finance.recurring.index') }}" id="rc-filter-form" class="bg-white rounded b-shadow-4 p-3 mb-3">
        <div class="row align-items-end">
            <div class="col-md-4 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Show') }}</label>
                <select name="show" class="form-control select-picker">
                    @foreach (['active' => 'Running', 'paused' => 'Paused', 'finished' => 'Finished', 'all' => 'All'] as $k => $l)<option value="{{ $k }}" @selected($show === $k)>{{ __t($l) }}</option>@endforeach
                </select></div>
            <div class="col-md-8 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Search') }}</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control f-14" placeholder="{{ __('Schedule, client, line') }}"></div>
        </div>
    </form>

    <div class="d-inline-flex" data-rc-bar data-no-bar>
        <a href="{{ route('finance.recurring.create') }}" class="btn btn-primary openRightModal"><i class="fa fa-redo mr-1"></i>{{ __('Recurring Invoice') }}</a>
    </div>

    <div class="iv-tiles">
        <div class="iv-tile"><span>{{ __('Running') }}</span><b>{{ $summary['active'] }}</b><small>{{ __t(\Illuminate\Support\Str::plural('schedule', $summary['active'])) }}</small></div>
        <div class="iv-tile"><span>{{ __('Billed a month') }}</span><b>{{ $money($summary['monthly']) }}</b><small>{{ __('the running ones, as a month, GST included') }}</small></div>
        <div class="iv-tile"><span>{{ __('Due in 30 days') }}</span><b>{{ $summary['next30'] }}</b><small>{{ __(':v1 to be made', ['v1' => __t(\Illuminate\Support\Str::plural('invoice', $summary['next30']))]) }}</small></div>
        <div class="iv-tile {{ $summary['drafts'] ? 'is-warn' : '' }}"><span>{{ __('Drafts to check') }}</span><b>{{ $summary['drafts'] }}</b>
            <small>{{ __('made by schedules, not yet issued') }}</small></div>
    </div>

    <div class="rc-list-card">
        <div class="table-responsive">
            <table class="table iv-table mb-0">
                <thead><tr><th>{{ __('Schedule') }}</th><th>{{ __('Repeats') }}</th><th class="text-right">{{ __('Amount') }}</th><th>{{ __('Next') }}</th><th>{{ __('Made') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($schedules as $r)
                        @php [$label, $tone] = $pill[$r->status] ?? [$r->status, 'grey']; @endphp
                        <tr class="{{ $r->status === 'active' ? '' : 'is-off' }}">
                            <td><a href="{{ route('finance.recurring.edit', $r->id) }}" class="iv-no openRightModal">{{ $r->name }}</a>
                                <small>{{ $r->client }}{{ $r->project_name ? ' · ' . $r->project_name : '' }}</small>
                                @if ($r->last_note)<small class="text-warning"><i class="fa fa-exclamation-triangle mr-1"></i>{{ \Illuminate\Support\Str::limit($r->last_note, 90) }}</small>@endif</td>
                            <td>{{ __t(RecurringInvoices::FREQUENCIES[$r->frequency] ?? $r->frequency) }}
                                <small>{{ $r->mode === 'issue' ? 'issued' : __('as drafts') }} · {{ $r->end_type === 'count' ? $r->end_count . ' in all' : ($r->end_type === 'date' ? __('until') . ' ' . \Carbon\Carbon::parse($r->end_date)->translatedFormat('d M Y') : __('until stopped')) }}</small></td>
                            <td class="text-right text-nowrap"><b>{{ $money($r->amount) }}</b></td>
                            <td class="text-nowrap">{{ $r->status === 'active' && $r->next_date ? \Carbon\Carbon::parse($r->next_date)->translatedFormat('d M Y') : '—' }}</td>
                            <td>{{ $r->made_count }}
                                @if ($r->last_invoice_id)<small><a href="{{ route('invoices.show', $r->last_invoice_id) }}">{{ $r->last_status === 'draft' ? __('last: draft') : $r->last_number }}</a></small>@endif</td>
                            <td><span class="iv-pill iv-pill--{{ $tone }}">{{ $label }}</span></td>
                            <td class="text-right text-nowrap">
                                @if ($r->status !== 'finished')
                                    <a href="javascript:;" class="iv-icon" data-fx-toggle="{{ route('finance.recurring.toggle', $r->id) }}" title="{{ $r->status === 'active' ? __('Pause') : __('Resume') }}">
                                        <i class="fa {{ $r->status === 'active' ? 'fa-pause' : 'fa-play' }}"></i></a>
                                @endif
                                <a href="{{ route('finance.recurring.edit', $r->id) }}" class="iv-icon openRightModal" title="{{ __('Open') }}"><i class="fa fa-pen"></i></a>
                                @if (\AppModules\Finance\Services\Receivables::canUndo())
                                    <a href="javascript:;" class="iv-icon" data-fx-del="{{ route('finance.recurring.destroy', $r->id) }}" title="{{ __('Delete') }}"><i class="fa fa-trash"></i></a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="p-4"><x-cards.no-record icon="redo" message="{{ $filtering ? __('No schedules match.') : __('No recurring invoices. Open an invoice and choose Repeat, or add one here from an invoice.') }}" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('recruitment.partials.list-footer', ['paginator' => $schedules, 'sizes' => [25, 50, 100]])
    </div>
</div>
@include('recruitment.partials.standard-bar', ['form' => '#rc-filter-form', 'searchLabel' => 'Search schedules', 'active' => $filtering])
<script>
    $(function () {
        $('[data-fx-toggle]').on('click', function () { fxPost($(this).data('fx-toggle')); });
        $('[data-fx-del]').on('click', function () { fxDelete($(this).data('fx-del'), {!! json_encode(__('Delete this schedule? The invoices it made are kept.')) !!}); });
    });
</script>
@endsection

@extends('layouts.app')

{{-- Finance -> Expenses -> Recurring (ExpenseController::recurring): rent, internet, subscriptions ... Each makes an approved
     company expense on its date (daily at 06:30, and whenever Finance opens Expenses). Add / edit in the side panel. --}}
@section('content')
@include('recruitment.partials.styles')
@include('finance-expenses.styles')
@php
    use AppModules\Finance\Services\Expenses;
    $money = fn ($v) => Expenses::money($v);
    $active = $rows->where('status', 'active');
@endphp
<div class="content-wrapper" data-swap-links>

    <div class="d-flex align-items-center justify-content-between flex-wrap mb-3" style="gap:10px">
        <a href="{{ route('finance.expenses.index') }}" class="f-14 text-dark-grey"><i class="fa fa-arrow-left mr-1"></i>{{ __('Expenses') }}</a>
        <a href="{{ route('finance.expenses.recurring.create') }}" class="btn btn-primary openRightModal"><i class="fa fa-plus mr-1"></i>{{ __('Add Recurring Expense') }}</a>
    </div>

    <div class="iv-tiles">
        <div class="iv-tile"><span>{{ __('Running') }}</span><b>{{ $active->count() }}</b><small>{{ __('of :v1 recurring :v2', ['v1' => $rows->count(), 'v2' => __t(\Illuminate\Support\Str::plural('expense', $rows->count()))]) }}</small></div>
        <div class="iv-tile"><span>{{ __('Monthly commitment') }}</span><b>{{ $money($monthly) }}</b><small>{{ __('the running ones, as a month') }}</small></div>
        <div class="iv-tile"><span>{{ __('Next due') }}</span><b>{{ $active->min('next_expense_date') ? \Carbon\Carbon::parse($active->min('next_expense_date'))->translatedFormat('d M') : '—' }}</b>
            <small>{{ optional($active->sortBy('next_expense_date')->first())->item_name ?: __('nothing running') }}</small></div>
        <div class="iv-tile"><span>{{ __('Entries made') }}</span><b>{{ $rows->sum('made') }}</b><small>{{ __('so far, by all of them') }}</small></div>
    </div>

    <div class="rc-list-card">
        <div class="table-responsive">
            <table class="table iv-table mb-0">
                <thead><tr><th>{{ __('Expense') }}</th><th>{{ __('Repeats') }}</th><th class="text-right">{{ __('Amount') }}</th><th>{{ __('Next') }}</th><th>{{ __('Made') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($rows as $r)
                        <tr class="{{ $r->status === 'active' ? '' : 'is-off' }}">
                            <td><a href="{{ route('finance.expenses.recurring.edit', $r->id) }}" class="iv-no openRightModal">{{ $r->item_name }}</a>
                                <small>{{ $r->category_name ? __t($r->category_name) : __('No category') }}{{ $r->project_name ? ' · ' . $r->project_name : '' }}{{ $r->purchase_from ? ' · ' . $r->purchase_from : '' }}</small></td>
                            <td>{{ __t(Expenses::ROTATIONS[$r->rotation] ?? $r->rotation) }}<small>{{ $r->unlimited_recurring ? __('until stopped') : __(':v1 times in all', ['v1' => $r->billing_cycle]) }}</small></td>
                            <td class="text-right text-nowrap"><b>{{ $money($r->price) }}</b>@if ((float) $r->gst_amount > 0)<small>GST {{ $money($r->gst_amount) }}</small>@endif</td>
                            <td class="text-nowrap">{{ $r->status === 'active' && $r->next_expense_date ? \Carbon\Carbon::parse($r->next_expense_date)->translatedFormat('d M Y') : '—' }}</td>
                            <td>{{ $r->made }}</td>
                            <td><span class="iv-pill {{ $r->status === 'active' ? 'iv-pill--green' : 'iv-pill--grey' }}">{{ $r->status === 'active' ? __('Running') : __('Stopped') }}</span></td>
                            <td class="text-right text-nowrap">
                                <a href="javascript:;" class="iv-icon" data-fx-toggle="{{ route('finance.expenses.recurring.toggle', $r->id) }}" title="{{ $r->status === 'active' ? __('Stop') : __('Start again') }}">
                                    <i class="fa {{ $r->status === 'active' ? 'fa-pause' : 'fa-play' }}"></i></a>
                                <a href="{{ route('finance.expenses.recurring.edit', $r->id) }}" class="iv-icon openRightModal" title="{{ __('Edit') }}"><i class="fa fa-pen"></i></a>
                                @if (Expenses::canPay())<a href="javascript:;" class="iv-icon" data-fx-del="{{ route('finance.expenses.recurring.delete', $r->id) }}" title="{{ __('Delete') }}"><i class="fa fa-trash"></i></a>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="p-4"><x-cards.no-record icon="redo" message="{{ __('No recurring expenses. Add rent, internet or a subscription once and it is entered on its date.') }}" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
<script>
    $(function () {
        $('[data-fx-toggle]').on('click', function () { fxPost($(this).data('fx-toggle')); });
        $('[data-fx-del]').on('click', function () { fxDelete($(this).data('fx-del'), {!! json_encode(__('Delete this recurring expense? The entries it made stay.')) !!}); });
    });
</script>
@endsection

{{-- Payroll -> Payroll Import -> Import history (PayrollImportHistoryController): every payroll sheet that
     generated payslips, who uploaded it and what it issued; a row opens the import in the side panel. --}}
@extends('layouts.app')

@section('content')
@include('recruitment.partials.styles')
@php
    $tz = company()->timezone ?? 'Asia/Kolkata';
    $inr = fn ($v) => '₹' . number_format((float) $v, 2);
    $formats = ['traditional' => 'Arowana traditional', 'detailed' => 'Detailed'];
@endphp
<div class="content-wrapper" data-swap-links>

    <form method="GET" action="{{ route('payroll-import.history') }}" id="ph-filter-form" class="bg-white rounded b-shadow-4 p-3 mb-3">
        <div class="row align-items-end">
            <div class="col-lg-3 col-md-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Search') }}</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control f-14" placeholder="{{ __('File name') }}">
            </div>
            <div class="col-lg-2 col-md-3 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Pay period') }}</label>
                <select name="period" class="form-control select-picker">
                    <option value="">{{ __('All') }}</option>
                    @foreach ($periodOptions as $p)
                        <option value="{{ $p->period }}" @selected(request('period') === $p->period)>{{ $p->period_label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-lg-2 col-md-3 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Format') }}</label>
                <select name="format" class="form-control select-picker">
                    <option value="">{{ __('Any') }}</option>
                    @foreach ($formats as $key => $label)
                        <option value="{{ $key }}" @selected(request('format') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-lg-2 col-md-3 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Uploaded by') }}</label>
                <select name="by" class="form-control select-picker" data-live-search="true">
                    <option value="">{{ __('Anyone') }}</option>
                    @foreach ($uploaders as $u)
                        <option value="{{ $u->id }}" @selected((string) request('by') === (string) $u->id)>{{ $u->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-lg-2 col-md-3 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Uploaded from') }}</label>
                <input type="date" name="from" value="{{ request('from') }}" class="form-control f-14" onchange="PageSwap.submit(this.form)">
            </div>
            <div class="col-lg-2 col-md-3 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Uploaded to') }}</label>
                <input type="date" name="to" value="{{ request('to') }}" class="form-control f-14" onchange="PageSwap.submit(this.form)">
            </div>
        </div>
    </form>

    <a href="{{ route('payroll-import.index') }}" class="btn btn-secondary rounded f-14" data-rc-bar><i class="fa fa-arrow-left mr-1"></i>{{ __('Payroll Import') }}</a>

    <p class="f-13 text-lightest mb-2">
        {{ $totals->imports }} {{ __('import') }}{{ $totals->imports == 1 ? '' : 's' }} {{ __('in all') }}: {{ number_format($totals->payslips) }} {{ __('payslips issued') }}, {{ $inr($totals->net) }} {{ __('net pay.') }}
        {{ __('Click an import to see its payslips.') }}
    </p>

    <div class="rc-list-card">
        <div class="table-responsive">
            <table class="table table-hover mb-0 f-14 rc-list">
                <thead>
                    <tr>
                        <th>{{ __('When') }}</th>
                        <th>{{ __('Pay period') }}</th>
                        <th>{{ __('File') }}</th>
                        <th>{{ __('Format') }}</th>
                        <th>{{ __('Attendance') }}</th>
                        <th>{{ __('Uploaded by') }}</th>
                        <th class="text-right">{{ __('Payslips') }}</th>
                        <th class="text-right">{{ __('Net pay') }}</th>
                        <th class="text-right">{{ __('Left out') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($imports as $h)
                        <tr class="ph-row" style="cursor: pointer" title="{{ __('See the payslips this import issued') }}">
                            <td class="text-nowrap">{{ \Carbon\Carbon::parse($h->created_at)->timezone($tz)->format('d M Y h:i A') }}</td>
                            <td class="text-nowrap">{{ $h->period_label }}</td>
                            <td><a href="{{ route('payroll-import.history.show', $h->id) }}" class="openRightModal"><i class="fa fa-file-excel text-success mr-1"></i>{{ $h->file_name ?: 'upload' }}</a></td>
                            <td>{{ $formats[$h->format] ?? ucfirst((string) $h->format) }}</td>
                            <td>{{ $h->attendance ? 'deducted' : 'full month' }}</td>
                            <td>{{ $h->by_name ?: '—' }}</td>
                            <td class="text-right">{{ $h->payslips }}</td>
                            <td class="text-right text-nowrap">{{ $inr($h->total_net) }}</td>
                            <td class="text-right {{ $h->skipped ? 'text-red' : 'text-lightest' }}">{{ $h->skipped }}</td>
                            <td class="text-right"><a href="{{ route('payroll-import.history.download', $h->id) }}" class="btn btn-sm btn-outline-secondary" download title="{{ __('Download the sheet') }}"><i class="fa fa-download"></i></a></td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="text-center text-lightest py-4">
                            {{ request()->anyFilled(['search', 'period', 'format', 'by', 'from', 'to']) ? 'No imports match these filters.' : 'No payroll has been imported yet.' }}
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('recruitment.partials.list-footer', ['paginator' => $imports])
    </div>
</div>

<script>
    $(function () {
        // a row opens the import in the side panel, as its file link does
        $('.ph-row').on('click', function (e) {
            if ($(e.target).closest('a').length) { return; }
            e.preventDefault();
            $(this).find('a.openRightModal').trigger('click');
        });
    });
</script>
@include('recruitment.partials.standard-bar', ['form' => '#ph-filter-form', 'searchLabel' => 'Search file names', 'active' => request()->anyFilled(['search', 'period', 'format', 'by', 'from', 'to'])])
@endsection

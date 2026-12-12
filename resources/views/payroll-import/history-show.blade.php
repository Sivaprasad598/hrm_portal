{{-- One payroll import (PayrollImportHistoryController::show): what it was, and the payslips it issued as they
     stand now. Side panel, or a page (history-show-page). --}}
@php
    $i = $import;
    $inr = fn ($v) => '₹' . number_format((float) $v, 2);
    $when = \Carbon\Carbon::parse($i->created_at)->timezone(company()->timezone ?? 'Asia/Kolkata');
    $stillActive = $payslips->filter(fn ($p) => $p->status === 'active' && !$p->deleted_at);
@endphp
<div class="ph-panel">
    <style>
        /* a wide pop-up for this one: a payslip per line with all its figures */
        body.epic .task-detail-panel.in:has(.ph-panel) { width: calc(100vw - 40px) !important; top: 16px !important; max-height: calc(100vh - 32px); }
        .ph-panel .ph-head-row { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 12px; }
        .ph-panel .ph-head { padding: 20px; border-bottom: 1px solid #eaecf0; }
        .ph-panel .ph-tiles { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 14px; }
        .ph-panel .ph-tile { flex: 1 1 120px; border: 1px solid #eaecf0; border-radius: 10px; padding: 8px 12px; background: #f9fafb; }
        .ph-panel .ph-tile b { display: block; font-size: 18px; font-weight: 600; }
        .ph-panel .ph-tile span { font-size: 12px; color: #667085; }
        html body .ph-panel .ph-list td, html body .ph-panel .ph-list th { padding: 8px 12px !important; white-space: nowrap; }
        .ph-panel .ph-list thead th { position: sticky; top: 0; background: #f8f9fa; z-index: 1; }
    </style>
    <div class="ph-head">
        <div class="ph-head-row">
            <div>
                <h4 class="mb-1 f-19 font-weight-normal"><i class="fa fa-file-excel text-success mr-1"></i> {{ $i->file_name ?: 'Payroll import' }}</h4>
                <p class="f-13 text-lightest mb-0">
                    {{ __('Pay period') }} {{ $i->period_label }} · {{ $i->format === 'traditional' ? 'Arowana traditional' : ucfirst((string) $i->format) }} {{ __('format') }} ·
                    attendance {{ $i->attendance ? 'deducted' : 'off (full month)' }} · uploaded by {{ $i->by_name ?: '—' }} on {{ $when->format('d M Y, h:i A') }}
                </p>
            </div>
            @php $kept = \App\Services\Imports\UploadedSheets::path($i->stored_file ?? null); @endphp
            <a href="{{ route('payroll-import.history.download', $i->id) }}" class="btn btn-secondary rounded f-14" download
               title="{{ $kept ? 'The sheet as it was uploaded' : 'Imported before sheets were kept: the payslips it issued, figure by figure' }}">
                <i class="fa fa-download mr-1"></i>{{ $kept ? 'Download uploaded sheet' : 'Download payslips issued (Excel)' }}
            </a>
        </div>
        <div class="ph-tiles">
            <div class="ph-tile"><b class="text-success">{{ $i->payslips }}</b><span>{{ __('payslips issued') }}</span></div>
            <div class="ph-tile"><b>{{ $inr($i->total_net) }}</b><span>{{ __('net pay when issued') }}</span></div>
            <div class="ph-tile"><b class="{{ $stillActive->count() < $i->payslips ? 'text-red' : 'text-success' }}">{{ $stillActive->count() }}</b><span>{{ __('still active') }}</span></div>
            <div class="ph-tile"><b class="{{ $i->skipped ? 'text-red' : 'text-lightest' }}">{{ $i->skipped }}</b><span>{{ __('left out when saved') }}</span></div>
        </div>
    </div>
    <div class="table-responsive" style="max-height: 60vh">
        <table class="table table-hover mb-0 f-13 ph-list">
            <thead><tr><th>{{ __('Payslip') }}</th><th>@lang('app.employee')</th><th class="text-right">{{ __('Days') }}</th><th class="text-right">LOP</th><th class="text-right">{{ __('Gross') }}</th><th class="text-right">{{ __('Deductions') }}</th><th class="text-right">{{ __('Net') }}</th><th>{{ __('Now') }}</th><th></th></tr></thead>
            <tbody>
                @forelse ($payslips as $p)
                    <tr><td>{{ $p->payslip_number ?: '#' . $p->id }}</td><td>{{ $p->emp_name }} <span class="f-11 text-lightest d-block">{{ $p->emp_id }}</span></td><td class="text-right">{{ $p->days_present !== null ? (float) $p->days_present . ' / ' . (float) $p->working_days : '—' }}</td><td class="text-right">{{ (float) $p->lop_days ?: '' }}</td><td class="text-right">{{ $inr($p->gross) }}</td><td class="text-right">{{ $inr($p->total_deductions) }}</td><td class="text-right font-weight-bold">{{ $inr($p->net_salary) }}</td><td>@if ($p->deleted_at)<span class="badge badge-secondary">{{ __('deleted') }}</span>@elseif ($p->status === 'revoked')<span class="badge badge-danger">{{ __('revoked') }}</span>@else<span class="badge badge-{{ $p->approval_status === 'approved' ? 'success' : 'light' }}">{{ $p->approval_status ?: 'active' }}</span>@endif</td><td>@if (!$p->deleted_at)<a href="{{ route('payslips.generated.pdf', $p->id) }}" class="f-12" target="_blank"><i class="fa fa-file-pdf mr-1"></i>PDF</a>@endif</td></tr>
                @empty
                    <tr><td colspan="9" class="text-center text-lightest py-4">None of this import's payslips are on record any more.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($missing > 0)
        <p class="f-12 text-lightest p-3 mb-0 border-top">{{ __(':v1 payslip:v2 of this import :v3 no longer on record.', ['v1' => $missing, 'v2' => $missing === 1 ? '' : 's', 'v3' => $missing === 1 ? 'is' : 'are']) }}</p>
    @endif
</div>

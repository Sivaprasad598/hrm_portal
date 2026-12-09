<?php

namespace App\Http\Controllers;

use App\Helper\Reply;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Payroll -> Payroll Import -> Import history: every payroll sheet that generated payslips, newest first,
 * with who uploaded it, the format, and what it issued; an import opens in the side panel with its payslips
 * (and where each stands now: active, revoked or deleted). Who may: the same people as Payroll Import
 * (its middleware).
 */
class PayrollImportHistoryController extends PayrollImportController
{
    public function list(Request $request)
    {
        $this->pageTitle = 'Payroll Import History';
        $base = DB::table('payroll_imports as i');

        $this->periodOptions = (clone $base)->select('i.period', 'i.period_label')->distinct()->orderByDesc('i.period')->get();
        $this->uploaders = (clone $base)->join('users as u', 'u.id', '=', 'i.created_by')->select('u.id', 'u.name')->distinct()->orderBy('u.name')->get();

        $perPage = in_array((int) $request->per_page, [10, 25, 50, 100], true) ? (int) $request->per_page : 25;

        $this->imports = (clone $base)->leftJoin('users as u', 'u.id', '=', 'i.created_by')
            ->when($request->filled('period'), fn ($q) => $q->where('i.period', $request->period))
            ->when($request->filled('by'), fn ($q) => $q->where('i.created_by', (int) $request->by))
            ->when($request->filled('format'), fn ($q) => $q->where('i.format', $request->format))
            ->when($request->filled('search'), fn ($q) => $q->where('i.file_name', 'like', '%' . $request->search . '%'))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('i.created_at', '>=', $request->from))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('i.created_at', '<=', $request->to))
            ->orderByDesc('i.id')
            ->select(['i.id', 'i.period', 'i.period_label', 'i.file_name', 'i.format', 'i.attendance', 'i.payslips', 'i.total_net', 'i.skipped', 'i.created_at', 'u.name as by_name'])
            ->paginate($perPage)->withQueryString();

        $this->totals = (clone $base)->selectRaw('count(*) as imports, coalesce(sum(payslips), 0) as payslips, coalesce(sum(total_net), 0) as net')->first();

        return view('payroll-import.history', $this->data);
    }

    /** One import: the payslips it issued, as they stand now. Side panel, or a page when opened directly. */
    public function show(int $id)
    {
        $import = DB::table('payroll_imports as i')->leftJoin('users as u', 'u.id', '=', 'i.created_by')
            ->where('i.id', $id)->first(['i.*', 'u.name as by_name']);
        abort_if(!$import, 404);

        $ids = array_map('intval', json_decode((string) $import->payslip_ids, true) ?: []);
        $this->import = $import;
        $this->payslips = $ids === [] ? collect() : DB::table('payslips')->whereIn('id', $ids)->orderBy('emp_name')
            ->get(['id', 'payslip_number', 'emp_name', 'emp_id', 'gross', 'total_deductions', 'net_salary', 'lop_days', 'working_days', 'days_present',
                'status', 'approval_status', 'revoked_at', 'deleted_at']);
        $this->missing = count($ids) - $this->payslips->count();   // removed from the table altogether
        $this->pageTitle = 'Payroll import: ' . ($import->file_name ?: $import->period_label);

        if (request()->ajax()) {
            return Reply::dataOnly(['status' => 'success', 'html' => view('payroll-import.history-show', $this->data)->render(), 'title' => $this->pageTitle]);
        }

        return view('payroll-import.history-show-page', $this->data);
    }

    /**
     * The sheet of an import: the file as it was uploaded when it was kept (imports from 10 Dec 2026 on);
     * otherwise the payslips it issued, figure by figure.
     */
    public function uploadedSheet(int $id)
    {
        $row = DB::table('payroll_imports')->where('id', $id)->first();
        abort_if(!$row, 404);
        $stored = \App\Services\Imports\UploadedSheets::path($row->stored_file ?? null);
        $base = pathinfo((string) ($row->file_name ?: 'payroll-import-' . $id), PATHINFO_FILENAME);

        if ($stored) {
            return response()->download($stored, $base . '.' . pathinfo($stored, PATHINFO_EXTENSION));
        }

        $ids = array_map('intval', json_decode((string) $row->payslip_ids, true) ?: []);
        $rows = DB::table('payslips')->whereIn('id', $ids ?: [0])->orderBy('emp_name')->get()
            ->map(fn ($p) => [$p->emp_id, $p->emp_name, $p->payslip_number, (float) $p->working_days, (float) $p->days_present, (float) $p->lop_days,
                (float) $p->gross, (float) $p->basic, (float) $p->hra, (float) $p->ca, (float) $p->others, (float) $p->pf, (float) $p->esi, (float) $p->pt,
                (float) $p->tds, (float) $p->total_deductions, (float) $p->net_salary, (float) $p->attendance_net,
                $p->deleted_at ? 'deleted' : ($p->status === 'revoked' ? 'revoked' : ($p->approval_status ?: 'active'))])->all();

        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\RowsExport(['Employee Code', 'Name', 'Payslip No.', 'Working Days', 'Days Present', 'LOP Days', 'Gross', 'Basic', 'HRA', 'CA',
                'Special Allowance', 'PF', 'ESI', 'PT', 'TDS', 'Total Deductions', 'Net Salary', 'Net after LOP', 'Now'], $rows, 'Payslips'),
            $base . ' (payslips issued).xlsx'
        );
    }
}

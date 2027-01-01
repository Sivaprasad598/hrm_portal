<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * HR -> Attendance Import -> Upload history: every attendance sheet ever saved, newest first,
 * with who saved it and what it wrote. A row opens the upload (AttendanceImportController::show)
 * in the side panel. Who may: the same people as Attendance Import (its middleware).
 */
class AttendanceUploadHistoryController extends AttendanceImportController
{
    public function list(Request $request)
    {
        abort_403(!self::seesHistory());   // the upload log: Super Admin and Admin only (2027-01-02)
        $this->pageTitle = 'Attendance Upload History';
        $companyId = company()->id;

        $base = DB::table('attendance_imports as i')->where('i.company_id', $companyId);

        $this->periodOptions = (clone $base)->select('i.period', 'i.period_label')->distinct()->orderByDesc('i.period')->get();
        $this->uploaders = (clone $base)->join('users as u', 'u.id', '=', 'i.created_by')
            ->select('u.id', 'u.name')->distinct()->orderBy('u.name')->get();

        $perPage = in_array((int) $request->per_page, [10, 25, 50, 100], true) ? (int) $request->per_page : 25;

        $this->uploads = (clone $base)->leftJoin('users as u', 'u.id', '=', 'i.created_by')
            ->when($request->filled('period'), fn ($q) => $q->where('i.period', $request->period))
            ->when($request->filled('by'), fn ($q) => $q->where('i.created_by', (int) $request->by))
            ->when($request->filled('search'), fn ($q) => $q->where('i.file_name', 'like', '%' . $request->search . '%'))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('i.created_at', '>=', $request->from))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('i.created_at', '<=', $request->to))
            ->orderByDesc('i.id')
            ->select(['i.id', 'i.period', 'i.period_label', 'i.file_name', 'i.days_created', 'i.days_replaced', 'i.days_skipped', 'i.created_at', 'u.name as by_name'])
            ->paginate($perPage)->withQueryString();

        $this->totals = (clone $base)->selectRaw('count(*) as uploads, coalesce(sum(days_created), 0) as added, coalesce(sum(days_replaced), 0) as corrected')->first();

        return view('attendance-import.uploads', $this->data);
    }

    /**
     * The sheet of an upload: the file as it was uploaded when it was kept (uploads from 10 Dec 2026 on);
     * otherwise the days the upload saved, in the import sheet's own layout (so it can be uploaded again).
     */
    public function uploadedSheet(int $id, \App\Services\Attendance\AttendanceImport $import)
    {
        abort_403(!self::seesHistory());
        $row = DB::table('attendance_imports')->where('id', $id)->first();
        abort_if(!$row, 404);
        $stored = \App\Services\Imports\UploadedSheets::path($row->stored_file ?? null);
        $base = pathinfo((string) ($row->file_name ?: 'attendance-upload-' . $id), PATHINFO_FILENAME);

        if ($stored) {
            return response()->download($stored, $base . '.' . pathinfo($stored, PATHINFO_EXTENSION));
        }

        $upload = $import->upload($id);
        abort_if(!$upload, 404);
        $rows = array_map(fn ($d) => [$d['code'], $d['name'], date('d-m-Y', strtotime($d['date'])), $d['mark'],
            $d['state'] === 'absent' ? '' : ($d['in'] ?? ''), $d['state'] === 'absent' ? '' : ($d['out'] ?? ''), $d['from'] ?: 'nothing on record'], $upload['days']);

        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\RowsExport(['Employee Code', 'Name', 'Date', 'Attendance', 'In', 'Out', 'Before the upload'], $rows, 'Attendance'),
            $base . ' (as saved).xlsx'
        );
    }
}

<?php

namespace App\Http\Controllers;

use App\Exports\AttendanceRegisterExport;
use App\Exports\AttendanceSheetExport;
use App\Helper\Reply;
use App\Services\Attendance\AttendanceImport;
use App\Services\Attendance\AttendanceRegisterImport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use Maatwebsite\Excel\Facades\Excel;

/**
 * HR -> Attendance Import: a pay period's attendance from a spreadsheet, until
 * payroll for the period is generated (AttendanceImport has the rules).
 *
 * Three steps, as Employee Import: download the period's sheet, upload it and
 * read what it would change, apply. The upload is only ever a preview.
 */
class AttendanceImportController extends AccountBaseController
{

    protected const SESSION = 'attendance-import.preview';

    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'Attendance Import';

        $this->middleware(function ($request, $next) {
            // The HR team: attendance for everybody, which payroll pays from.
            abort_403(!array_intersect(['admin', 'manager_admin', 'hr', 'cfo'], user_roles()));   // Admin added 2026-11-23, CFO 2026-11-24

            return $next($request);
        });
    }

    public function index(Request $request, AttendanceImport $import)
    {
        $cycle = $import->period($request->query('period'));
        $key = $import->key($cycle);
        $employees = $import->employees($cycle);
        $locks = $import->locks($employees->pluck('id')->map(fn ($id) => (int) $id)->all(), $cycle);

        $this->periods = collect($import->periods())->map(fn ($c, $k) => [
            'key' => $k, 'label' => $c->describe(), 'running' => $c->end->toDateString() >= now($import->timezone())->toDateString(),
        ]);
        $this->cycle = $cycle;
        $this->periodKey = $key;
        $this->lastDay = $import->lastDay($cycle);
        $this->employeeCount = $employees->count();
        $this->lockedCount = count($locks);
        $preview = Session::get(self::SESSION);
        $this->preview = $preview && ($preview['period'] ?? null) === $key ? $preview : null;
        // draft payslips of the people in the sheet: made again when it is saved
        $this->draftsToRemake = $this->preview ? \App\Services\Attendance\ImportOverride::drafts(array_merge(array_column($this->preview['changes'] ?? [], 'user_id'),
            array_column($this->preview['leaves'] ?? [], 'user_id'), array_column($this->preview['withdraw'] ?? [], 'user_id'),
            array_column(array_values($this->preview['settle']['days'] ?? []), 'user_id')), $cycle)->count() : 0;
        $this->otherPreview = $preview && !$this->preview ? $preview : null;
        $this->seesHistory = self::seesHistory();
        $this->history = $this->seesHistory ? $import->history() : collect();
        $this->shift = $this->generalShift($import);
        $this->leaveCodes = array_map(fn ($t) => $t->type_name, app(AttendanceRegisterImport::class)->leaveTypes());   // Arowana format: CL, SL, ...

        return view('attendance-import.index', $this->data);
    }

    /** The period's sheet, with what is on record filled in. */
    public function download(Request $request, AttendanceImport $import)
    {
        $cycle = $import->period($request->query('period'));

        if ($request->query('format') === 'arowana') {
            $register = app(AttendanceRegisterImport::class);

            return Excel::download(
                new AttendanceRegisterExport($register->register($cycle), $cycle->describe(), $register->marks(), $this->generalShift($import)),
                'arowana-attendance-' . $cycle->start->format('d-M') . '-to-' . $cycle->end->format('d-M-Y') . '.xlsx'
            );
        }

        return Excel::download(
            new AttendanceSheetExport($import->sheet($cycle), $cycle->describe(), $this->generalShift($import)),
            'attendance-' . $cycle->start->format('d-M') . '-to-' . $cycle->end->format('d-M-Y') . '.xlsx'
        );
    }

    /** A small sample: each way a day can be filled (P, HD, A, with and without times). */
    public function sample(Request $request, AttendanceImport $import)
    {
        $cycle = $import->period($request->query('period'));

        if ($request->query('format') === 'arowana') {
            $register = app(AttendanceRegisterImport::class);

            return Excel::download(
                new AttendanceRegisterExport($register->registerSample($cycle), $cycle->describe(), $register->marks(), $this->generalShift($import)),
                'arowana-attendance-sample.xlsx'
            );
        }

        return Excel::download(
            new AttendanceSheetExport($import->sample($cycle), $cycle->describe(), $this->generalShift($import)),
            'attendance-upload-sample.xlsx'
        );
    }

    /** Read an uploaded sheet and keep what it would change. Nothing is written. */
    public function preview(Request $request, AttendanceImport $import)
    {
        $request->validate([
            'sheet' => 'required|file|mimes:xlsx,xls,csv,txt|max:10240',
            'period' => 'required|string',
        ], [], ['sheet' => 'spreadsheet']);

        $periods = $import->periods();

        if (!isset($periods[$request->period])) {
            return Reply::error('Attendance can only be uploaded for the running pay period and the one before it.');
        }

        $cycle = $periods[$request->period];

        try {
            $sheets = Excel::toArray(null, $request->file('sheet'));
            $rows = $sheets[0] ?? [];
        } catch (\Throwable $e) {
            return Reply::error('That file could not be read as a spreadsheet.');
        }

        if (count($rows) < 2) {
            return Reply::error('That sheet has no lines under its headings.');
        }

        // The Arowana format (days across) is known by its headings, and goes to the period its dates are in.
        $register = app(AttendanceRegisterImport::class);

        if ($this->hasFormulas($sheets)) {
            $sheets = rescue(fn () => Excel::toArray(new class implements \Maatwebsite\Excel\Concerns\WithCalculatedFormulas {}, $request->file('sheet')), $sheets);
        }

        if ($register->isRegister($sheets)) {
            $cycle = $register->periodOf($sheets);

            if (!$cycle) {
                return Reply::error('The dates in this sheet are not in ' . collect($periods)->map->describe()->implode(' or ') . ', the periods that can be uploaded.');
            }

            $preview = $register->previewRegister($sheets, $cycle);
        } else {
            $preview = $import->preview($rows, $cycle);
        }

        if (!empty($preview['error'])) {
            return Reply::error($preview['error']);
        }

        $preview['file'] = $request->file('sheet')->getClientOriginalName();
        // the sheet itself, kept so the upload history can hand it back (tied to the upload when saved)
        $preview['stored_file'] = \App\Services\Imports\UploadedSheets::keep($request->file('sheet'), 'attendance');
        Session::put(self::SESSION, $preview);

        return Reply::successWithData('Read. Nothing has been written yet.', ['open' => route('attendance-import.index', ['period' => $import->key($cycle)])]);
    }

    /** Write what the preview showed (the locks are checked again). */
    public function apply(AttendanceImport $import, Request $request)
    {
        $preview = Session::get(self::SESSION);

        if (!$preview) {
            return Reply::error('There is nothing waiting to be applied. Upload the sheet again.');
        }

        $periods = $import->periods();

        if (!isset($periods[$preview['period']])) {
            Session::forget(self::SESSION);

            return Reply::error('That period can no longer be uploaded. Upload the sheet for the current period.');
        }

        if (($preview['changes'] ?? []) === [] && ($preview['leaves'] ?? []) === [] && empty($preview['settle']['days']) && empty($preview['withdraw'])) {
            return Reply::error('That sheet changes nothing.');
        }

        if (($preview['layout'] ?? null) === 'register') {
            $import = app(AttendanceRegisterImport::class);

            // the L days: covered by OT or leave as HR ticked, LOP where nothing is ticked
            try {
                $preview = $import->settle($preview, (array) $request->input('settle', []));
            } catch (\RuntimeException $e) {
                return Reply::error($e->getMessage());
            }
        }

        $cycle = $periods[$preview['period']];
        $result = $import->apply($preview, $cycle, (int) user()->id, $preview['file'] ?? null);
        \App\Services\Imports\UploadedSheets::attach('attendance_imports', $result['import_id'] ?? null, $preview['stored_file'] ?? null);
        Session::forget(self::SESSION);

        $message = sprintf('%d day(s) added, %d corrected, %d marked absent.', $result['created'], $result['replaced'], $result['removed']);

        if (!empty($result['leaves'])) {
            $message .= sprintf(' %d leave day(s) added to Leave Requests as approved.', $result['leaves']);
        }

        if (!empty($result['withdrawn'])) {
            $message .= sprintf(' %d leave day(s) deleted: the sheet marks those days otherwise.', $result['withdrawn']);
        }

        // The upload overrides: the draft payslips of the people it changed are made again with the new count
        $people = array_merge(array_column($preview['changes'] ?? [], 'user_id'), array_column($preview['leaves'] ?? [], 'user_id'),
            array_column($preview['withdraw'] ?? [], 'user_id'), array_column(array_values($preview['settle']['days'] ?? []), 'user_id'));

        if ($people && \App\Services\Attendance\ImportOverride::drafts($people, $cycle)->isNotEmpty()) {
            if (\App\Services\Access\PayrollAccess::can('revoke')) {
                @set_time_limit(600);
                $drafts = \App\Services\Attendance\ImportOverride::remakeDrafts($people, $cycle, (int) user()->id);
                $message .= sprintf(' %d draft payslip(s) made again with the new attendance.', $drafts['remade']);

                if ($drafts['failed']) {
                    $message .= ' Not made again (still the old figures): ' . implode('; ', array_slice($drafts['failed'], 0, 3)) . (count($drafts['failed']) > 3 ? '; ...' : '') . '.';
                }
            } else {
                $message .= ' Their draft payslips still have the old figures: someone allowed to revoke payslips has to make them again on Payroll Run.';
            }
        }

        if ($result['skipped']) {
            $message .= ' ' . count($result['skipped']) . ' left out: ' . implode('; ', array_slice($result['skipped'], 0, 5))
                . (count($result['skipped']) > 5 ? '; ...' : '');
        }

        return Reply::successWithData($message, $result);
    }

    /**
     * One upload from "Recent uploads": what it saved, as a register and day by day. A side panel
     * when opened from the page, a page of its own when opened directly.
     */
    public function show(int $id, AttendanceImport $import)
    {
        abort_403(!self::seesHistory());
        $upload = $import->upload($id);
        abort_if(!$upload, 404);

        $this->upload = $upload;
        $this->pageTitle = 'Attendance upload: ' . ($upload['import']->file_name ?: $upload['import']->period_label);

        if (request()->ajax()) {
            return Reply::dataOnly(['status' => 'success', 'html' => view('attendance-import.upload', $this->data)->render(), 'title' => $this->pageTitle]);
        }

        return view('attendance-import.upload-page', $this->data);
    }

    /**
     * The upload log (Upload history, Recent uploads, an old upload, its sheet): Super Admin and Admin only
     * (2027-01-02). HR, CFO ... still upload; an upload saved is the final attendance and is logged for them to see.
     */
    public static function seesHistory(): bool
    {
        return (bool) array_intersect(['admin', 'manager_admin'], user_roles());
    }

    /** Forget an uploaded sheet without writing any of it. */
    public function discard()
    {
        Session::forget(self::SESSION);

        return Reply::success('Discarded. Nothing was written.');
    }

    /** Whether a sheet has formulas (headings such as =C2+1), which are then read by their result. */
    protected function hasFormulas(array $sheets): bool
    {
        foreach ($sheets as $rows) {
            foreach (array_slice($rows, 0, 10) as $row) {
                foreach ($row as $cell) {
                    if (is_string($cell) && str_starts_with($cell, '=')) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /** The company's default shift (the General Shift), as the sheet and the page describe it. */
    protected function generalShift(AttendanceImport $import): ?array
    {
        return $import->generalShift(company()?->id);
    }

}

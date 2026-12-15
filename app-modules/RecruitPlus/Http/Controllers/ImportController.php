<?php

namespace AppModules\RecruitPlus\Http\Controllers;

use App\Helper\Reply;
use App\Http\Controllers\Recruit\RecruitBaseController;
use App\Models\JobPosition;
use AppModules\RecruitPlus\Services\Importer;
use AppModules\RecruitPlus\Services\JobBoards;
use Illuminate\Http\Request;

/**
 * Resumes -> Import (side panel): choose the job board, its export sheet and / or the resumes -> a preview of every
 * row -> import. The page sends the resumes one by one and the import in batches, so no PHP upload or time limit is hit.
 */
class ImportController extends RecruitBaseController
{
    public const BATCH = 25;

    private const ENDED = 'This import has ended. Start again.';

    public function form()
    {
        $this->needManage();
        $this->positions = JobPosition::whereIn('status', ['open', 'on_hold'])->orderBy('title')->get(['id', 'title', 'code']);

        return $this->panel('recruitplus::import', 'Import Candidates');
    }

    public function template()
    {
        $this->needManage();
        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $book->getActiveSheet()->setTitle('Candidates');
        $sheet->fromArray([
            ['Name', 'Email', 'Mobile', 'Applied For', 'Total Experience', 'Qualification', 'Current Company', 'Current Designation',
                'Current Location', 'Current CTC', 'Expected CTC', 'Notice Period', 'Key Skills'],
            ['Asha Rao', 'asha.rao@example.com', '9848000000', 'JOB-0001', '5 years 3 months', 'B.Tech Civil', 'Example Constructions', 'Site Engineer',
                'Hyderabad', '6.5 Lacs', '8 Lacs', '30 days', 'AutoCAD, Site supervision'],
        ], null, 'A1');
        $sheet->getStyle('A1:M1')->getFont()->setBold(true);

        foreach (range('A', 'M') as $c) {
            $sheet->getColumnDimension($c)->setAutoSize(true);
        }

        return response()->streamDownload(fn () => (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save('php://output'),
            'Candidates import template.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function start(Request $request, Importer $importer)
    {
        $this->needManage();

        if (!is_string($request->source) || !isset(JobBoards::CHOICES[$request->source])) {
            return Reply::error('Choose where the candidates come from.');
        }

        $sheet = $request->file('sheet');

        if ($sheet && (!$sheet->isValid() || !in_array(strtolower($sheet->getClientOriginalExtension()), ['xlsx', 'xls', 'csv'], true))) {
            return Reply::error('The sheet must be an Excel or CSV file, not too large for the server.');
        }

        if (!$sheet && !$request->boolean('has_resumes')) {
            return Reply::error('Choose the sheet, the resumes, or both.');
        }

        $position = $request->filled('position_id') ? JobPosition::whereIn('status', ['open', 'on_hold'])->find($request->position_id) : null;

        return Reply::dataOnly(['status' => 'success', 'token' => $importer->start($request->source, $position?->id, $sheet)]);
    }

    /** One resume. Answered as a success with the problem in it: a file that cannot be used does not stop the others. */
    public function resume(Request $request, Importer $importer)
    {
        $this->needManage();
        $about = $importer->about($request->token);
        $file = $request->file('resume');

        if (!$about) {
            return Reply::error(self::ENDED);
        }

        $problem = $file && $file->isValid() ? $importer->addResume($about, $file) : 'The file is too large for the server.';

        return Reply::dataOnly(['status' => 'success', 'problem' => __m($problem)]);
    }

    public function preview(Request $request, Importer $importer)
    {
        $this->needManage();

        if (!$about = $importer->about($request->token)) {
            return Reply::error(self::ENDED);
        }

        $rows = $importer->rows($about);

        return is_string($rows) ? Reply::error($rows)
            : Reply::dataOnly(['status' => 'success', 'html' => view('recruitplus::import-preview', ['rows' => $rows])->render()]);
    }

    public function run(Request $request, Importer $importer)
    {
        $this->needManage();

        if (!$about = $importer->about($request->token)) {
            return Reply::error(self::ENDED);
        }

        $rows = $importer->rows($about);

        if (is_string($rows)) {
            return Reply::error($rows);
        }

        $picked = array_values(array_unique(array_map('intval', array_filter(explode(',', (string) $request->rows), 'ctype_digit'))));

        if (!$picked) {
            return Reply::error('Tick at least one candidate.');
        }

        $result = $importer->run($about, $rows, array_slice($picked, 0, self::BATCH));

        if ($request->boolean('last')) {
            $importer->finish($about);
        }

        return Reply::dataOnly(['status' => 'success', 'result' => $result]);
    }
}

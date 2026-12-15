<?php

namespace AppModules\RecruitPlus\Http\Controllers;

use App\Http\Controllers\Recruit\RecruitBaseController;
use App\Models\JobApplication;
use App\Models\JobPosition;
use App\Models\Team;
use AppModules\RecruitPlus\Services\Reports;
use Illuminate\Http\Request;

/** Recruitment -> Recruitment Reports, and the same figures as an Excel file. */
class ReportController extends RecruitBaseController
{
    public const PERIODS = [
        'month' => 'This month', 'last_month' => 'Last month', '3m' => 'Last 3 months', '6m' => 'Last 6 months', '12m' => 'Last 12 months', 'fy' => 'This financial year',
    ];

    public function index(Request $request)
    {
        $this->needView();
        $this->pageTitle = 'Recruitment Reports';
        $this->load($request);
        $this->positions = JobPosition::orderBy('title')->get(['id', 'title', 'code']);
        $this->departments = Team::allDepartments();

        return view('recruitplus::reports', $this->data);
    }

    /** English, like the portal's other downloads. */
    public function excel(Request $request)
    {
        $this->needView();
        $this->load($request);
        $r = $this->report;
        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = function (string $title, array $rows) use ($book) {
            $s = $book->getSheetCount() === 1 && $book->getActiveSheet()->getHighestRow() === 1 && $book->getActiveSheet()->getCell('A1')->getValue() === null
                ? $book->getActiveSheet() : $book->createSheet();
            $s->setTitle($title);

            foreach ($rows as $y => $row) {
                foreach (array_values($row) as $x => $value) {
                    // names and reasons come from outside: as text, never as a formula
                    $s->getCell([$x + 1, $y + 1])->setValueExplicit($value, is_numeric($value) && !is_string($value)
                        ? \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC : \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                }
            }

            $s->getStyle('1:1')->getFont()->setBold(true);

            foreach (range(1, max(array_map('count', $rows))) as $x) {
                $s->getColumnDimensionByColumn($x)->setAutoSize(true);
            }
        };
        $line = fn ($x) => [$x['total'], $x['interview'], $x['offered'], $x['joined'], $x['rejected'], $x['active']];
        $head = ['Applications', 'Reached interview', 'Offered', 'Joined', 'Rejected', 'Still active'];

        $sheet('Summary', array_merge([['Recruitment report', $this->from->format('d M Y') . ' to ' . $this->to->format('d M Y')],
            ['Applications', $r['total']], ['Joined', $r['joined']], ['Offers sent', $r['offers']], ['Offers accepted', $r['accepted']],
            ['Offer acceptance %', $r['acceptance'] ?? '-'], ['Average days from application to joining', $r['days'] ?? '-'], ['Open positions now', $r['open']],
            ['', ''], ['Reached stage', 'Applications']], $r['funnel']->map(fn ($n, $s) => [JobApplication::STAGES[$s][0], $n])->values()->all()));
        $sheet('By position', array_merge([array_merge(['Position', 'Code', 'Openings'], $head)],
            $r['positions']->map(fn ($x) => array_merge([$x['label'] ?? 'Unassigned', $x['code'] ?? '', $x['openings'] ?? ''], $line($x)))->all()));
        $sheet('By source', array_merge([array_merge(['Source'], $head)], $r['sources']->map(fn ($x) => array_merge([$x['label']], $line($x)))->all()));
        $sheet('Rejections', array_merge([['Reason', 'Applications']], $r['reasons']->map(fn ($n, $reason) => [(string) $reason, $n])->values()->all()));
        $sheet('By month', array_merge([['Month', 'Applications', 'Of them joined']], $r['months']->map(fn ($x, $m) => [(string) $m, $x['total'], $x['joined']])->values()->all()));
        $sheet('Interviewers', array_merge([['Interviewer', 'Interviews', 'Scorecards given', 'Waiting', 'Average rating']],
            $r['interviewers']->map(fn ($x) => [$x['name'], $x['interviews'], $x['given'], $x['pending'], $x['rating'] ?? ''])->all()));
        $book->setActiveSheetIndex(0);

        return response()->streamDownload(fn () => (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save('php://output'),
            'Recruitment report ' . $this->from->format('d-m-Y') . ' to ' . $this->to->format('d-m-Y') . '.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private function load(Request $request): void
    {
        $now = now()->tz(company()->timezone);
        $this->period = is_string($request->period) && isset(self::PERIODS[$request->period]) ? $request->period : '6m';

        [$this->from, $this->to] = match ($this->period) {
            'month' => [$now->copy()->startOfMonth(), $now->copy()],
            'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()],
            '3m' => [$now->copy()->subMonthsNoOverflow(2)->startOfMonth(), $now->copy()],
            '12m' => [$now->copy()->subMonthsNoOverflow(11)->startOfMonth(), $now->copy()],
            'fy' => [$now->copy()->setDate($now->month >= 4 ? $now->year : $now->year - 1, 4, 1)->startOfDay(), $now->copy()],
            default => [$now->copy()->subMonthsNoOverflow(5)->startOfMonth(), $now->copy()],
        };

        $id = fn ($value) => is_string($value) && ctype_digit($value) ? (int) $value : null;
        $this->departmentId = $department = $id($request->department_id);
        $this->positionId = $position = $id($request->position_id);
        $this->report = (new Reports($this->from->copy()->utc(), $this->to->copy()->utc(), $position,
            $department ? Team::withDescendants($department) : null))->all();
    }
}

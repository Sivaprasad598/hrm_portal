<?php

namespace App\Services\Attendance;

use App\Helper\LeaveHelper;
use App\Models\EmployeeLeaveQuota;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\LeaveType;
use App\Models\User;
use App\Scopes\ActiveScope;
use App\Services\Leaves\DayOffLeaves;
use App\Services\Leaves\EarnedLeavePolicy;
use App\Services\Leaves\LeaveApprovals;
use App\Services\Leaves\LeaveRules;
use App\Services\Payroll\OtBank;
use App\Services\Payroll\OtCover;
use App\Services\Payroll\PayPeriod;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * The Arowana format of the attendance sheet: one line per employee, the days of the pay period
 * across, a block per division (its name on top), and totals at the end that are never read.
 *
 *   Cyclone                     | Sat    | Sun    | ...            | CL SL LOP 0.5 TL
 *   S.No | Employee Code | Name | 21-Nov | 22-Nov | ...
 *
 * A day takes: P present, 0.5 half day, A absent, a leave type's code (CL, SL, EL, LOP) or a day-off
 * mark (Sun, WO, H), which leaves the day as it is, as a blank does.
 *
 * P, 0.5 and A are handed to AttendanceImport and follow its rules. A leave code becomes an approved
 * leave, under the rules Leave Requests applies when HR adds one (balance, monthly limit, who may
 * take it, not on a day off), tied to the upload. The employee is told in the bell; no mail is sent.
 * L is settled by HR on the review, with OT, leave or LOP (SettlesLeaveDays).
 */
class AttendanceRegisterImport extends AttendanceImport
{
    use SettlesLeaveDays;

    /** Marks that leave the day as it is. */
    protected const OFF = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday',
        'friday', 'saturday', 'wo', 'w', 'weekoff', 'off', 'dayoff', 'h', 'hol', 'holiday', 'ph', ''];

    /** @var array<string, object>|null leave types by code */
    protected ?array $types = null;

    /** @return array<string, object> the leave types a sheet may use, by code (CL, SL, EL, LOP) */
    public function leaveTypes(): array
    {
        return $this->types ??= DB::table('leave_types')->whereNull('deleted_at')->whereNotNull('code')->where('code', '!=', '')
            ->when(company()?->id, fn ($q) => $q->where('company_id', company()->id))->orderBy('id')
            ->get(['id', 'code', 'type_name', 'paid'])->keyBy(fn ($t) => strtoupper(trim($t->code)))->all();
    }

    // ---------------------------------------------------------------- reading

    /** Whether the workbook is in this format: a row with three dates or more across. */
    public function isRegister(array $sheets): bool
    {
        foreach ($sheets as $rows) {
            foreach (array_slice($rows, 0, 15) as $row) {
                if ($this->headings($row)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** The open period the sheet's dates are in, or null when they are in neither. */
    public function periodOf(array $sheets): ?PayPeriod
    {
        $dates = [];

        foreach ($sheets as $rows) {
            foreach ($rows as $row) {
                $dates = array_merge($dates, array_values($this->headings($row)['dates'] ?? []));
            }
        }

        $best = null;
        $most = 0;

        foreach ($this->periods() as $cycle) {
            $in = count(array_filter($dates, fn ($d) => $d >= $cycle->start->toDateString() && $d <= $cycle->end->toDateString()));

            if ($in > $most) {
                [$best, $most] = [$cycle, $in];
            }
        }

        return $best;
    }

    /**
     * A row of headings: where the code and the name are, and the date of each day column.
     *
     * @return array{code: ?int, name: ?int, dates: array<int, string>, bad: array<int, string>, twice: array<int, string>}|null
     *         bad = headings among the days that are no date (31-Nov), twice = a date that has a column already
     */
    protected function headings(array $row): ?array
    {
        $found = ['code' => null, 'name' => null, 'dates' => [], 'bad' => [], 'twice' => []];
        $other = [];

        foreach ($row as $index => $cell) {
            if ($cell === null || $cell === '') {
                continue;
            }

            $key = preg_replace('/[^a-z]/', '', mb_strtolower((string) $cell));

            if ($found['code'] === null && in_array($key, ['employeecode', 'empcode', 'code', 'employeeid', 'empid', 'employeeno', 'empno'], true)) {
                $found['code'] = $index;
            } elseif ($found['name'] === null && in_array($key, ['name', 'employeename', 'nameoftheemployee', 'employee', 'nameofemployee'], true)) {
                $found['name'] = $index;
            } elseif ($date = $this->dayHeading($cell)) {
                if (in_array($date, $found['dates'], true)) {
                    $found['twice'][$index] = $date;
                } else {
                    $found['dates'][$index] = $date;
                }
            } else {
                $other[$index] = trim((string) $cell);
            }
        }

        if (count($found['dates']) < 3) {
            return null;
        }

        $columns = array_keys($found['dates']);
        $found['bad'] = array_filter($other, fn ($text, $i) => $text !== '' && (($i > min($columns) && $i < max($columns))
            || preg_match('/^\d{1,2}[-\/ ][A-Za-z]{3,9}$/', $text)), ARRAY_FILTER_USE_BOTH);

        return $found;
    }

    /** A day column's heading as 'Y-m-d': a date, or a day and month ("21-Nov") in one of the open periods. */
    protected function dayHeading($cell): ?string
    {
        if ($date = $this->date($cell)) {
            return $date;
        }

        if (!preg_match('/^(\d{1,2})[-\/ ]([A-Za-z]{3,9})$/', trim((string) $cell), $m)) {
            return null;
        }

        $date = null;

        foreach ($this->periods() as $cycle) {
            foreach (array_unique([$cycle->start->year, $cycle->end->year]) as $year) {
                $text = (int) $m[1] . ' ' . ucfirst(strtolower(substr($m[2], 0, 3))) . ' ' . $year;

                try {
                    $day = Carbon::createFromFormat('!j M Y', $text);
                } catch (\Throwable) {
                    return null;
                }

                if ($day->format('j M Y') !== $text) {
                    continue;   // 31 Nov: no such day
                }

                $date = $day->toDateString();

                if ($date >= $cycle->start->toDateString() && $date <= $cycle->end->toDateString()) {
                    return $date;
                }
            }
        }

        return $date;   // a day and month outside both periods: refused as such later
    }

    /** A day's cell: [P | HD | HD1 | HD2 | A | off | leave | settle | bad, the leave type]. */
    protected function cell($value): array
    {
        $text = trim((string) $value);

        if (in_array(str_replace(',', '.', $text), ['0.5', '.5', '0.50', '1/2', '½'], true)) {
            return ['HD', null];
        }

        if ($type = $this->leaveTypes()[strtoupper($text)] ?? null) {
            return ['leave', $type];
        }

        if (strtoupper($text) === 'L' && $this->takesL()) {
            return ['settle', null];
        }

        if (!preg_match('/\d/', $text) && in_array(preg_replace('/[^a-z]/', '', mb_strtolower($text)), self::OFF, true)) {
            return ['off', null];
        }

        // "2nd Sat", "4th Saturday", "1st Sat off": an alternate-Saturday week off, as branch registers write it
        if (preg_match('/^[1-5]\s*(st|nd|rd|th)\s*([a-z]+)(\s*off)?$/i', $text, $m)
            && in_array(mb_strtolower($m[2]), ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'], true)) {
            return ['off', null];
        }

        return [$this->mark($value) ?: 'bad', null];
    }

    // ---------------------------------------------------------------- preview

    /**
     * The workbook against the period and what is on record. Nothing is written.
     *
     * @param array<int, array<int, array<int, mixed>>> $sheets every tab's rows
     */
    public function previewRegister(array $sheets, PayPeriod $cycle): array
    {
        $employees = $this->employees($cycle);
        $ids = $employees->pluck('id')->map(fn ($id) => (int) $id)->all();
        $from = $cycle->start->toDateString();
        $end = $cycle->end->toDateString();
        $to = $this->lastDay($cycle);
        $record = $this->onRecord($ids, $from, $to);
        $locks = $this->locks($ids, $cycle);
        $onLeave = $this->leavesOnRecord($ids, $from, $to);
        $codes = implode(', ', array_keys($this->leaveTypes()));
        $list = [self::HEADINGS];   // the P / 0.5 / A days, as lines of the other format
        $lines = [];                // line there => line in this sheet
        $wanted = [];
        $unsettled = [];            // the L days
        $problems = [];
        $notes = [];
        $withdraw = [];             // leave an earlier upload added, which this sheet replaces
        $seen = [];
        $counts = [];               // what the sheet's own CL / SL / LOP / 0.5 / TL columns count
        $codeless = false;
        $checks = ['missing' => [], 'weekdays' => []];
        $blank = [];
        $today = Carbon::now($this->tz)->toDateString();   // not over yet: never called a missed day
        $holidays = $this->holidays($cycle);

        $problem = function ($line, $code, $date, $message) use (&$problems) {
            $problems[] = ['line' => $line, 'code' => $code, 'date' => $date ? Carbon::parse($date)->format('d-m-Y') : null, 'message' => $message];
        };

        foreach (array_values($sheets) as $tab => $rows) {
            $head = null;

            foreach ($rows as $index => $row) {
                if ($next = $this->headings($row)) {
                    $head = $next;
                    $codeless = $codeless || $head['code'] === null;
                    $at = ($tab ? 'tab ' . ($tab + 1) . ', ' : '') . ($index + 1);

                    foreach ($head['bad'] as $text) {
                        $problem($at, null, null, '"' . $text . '" in the headings is not a day of the calendar: that column is left out');
                    }

                    foreach ($head['twice'] as $date) {
                        $problem($at, null, $date, 'this day has two columns: the second one is left out');
                    }

                    $this->checkDays($head, $rows[$index - 1] ?? [], $cycle, $to, $checks);
                    continue;
                }

                if (!$head || $head['code'] === null) {
                    continue;
                }

                $line = ($tab ? 'tab ' . ($tab + 1) . ', ' : '') . ($index + 1);
                $code = trim((string) ($row[$head['code']] ?? ''));
                $name = $head['name'] !== null ? trim((string) ($row[$head['name']] ?? '')) : '';

                if ($code === '') {
                    // the Total line, a division's title or an empty line; a person without a code is told
                    $marked = array_filter(array_keys($head['dates']), fn ($i) => !in_array($this->cell($row[$i] ?? null)[0], ['off', 'bad'], true));

                    if ($name !== '' && $marked && !preg_match('/^(grand\s*)?total/i', $name)) {
                        $problem($line, null, null, $name . ' has no employee code' . $this->likely($name, $employees));
                    }
                    continue;
                }

                $employee = $employees[mb_strtolower($code)] ?? null;

                if (!$employee) {
                    $problem($line, $code, null, 'no employee with this code for this period' . ($name !== '' ? ' (' . $name . ')' : ''));
                    continue;
                }

                $userId = (int) $employee->id;

                if (isset($seen[$userId])) {
                    $problem($line, $code, null, $employee->name . ' is already on line ' . $seen[$userId]);
                    continue;
                }

                $seen[$userId] = $line;

                if ($name !== '' && !$this->sameName($name, (string) $employee->name)) {
                    $notes[] = ['line' => $line, 'code' => (string) $employee->code, 'name' => $employee->name, 'sheet' => $name];
                }

                $ahead = 0;
                $empty = [];

                foreach ($head['dates'] as $column => $date) {
                    [$kind, $type] = $this->cell($row[$column] ?? null);

                    if ($kind === 'off') {
                        if ($date >= $from && $date <= $to && $date < $today && !isset($record[$userId][$date]) && empty($onLeave[$userId][$date])
                            && !self::isLocked($locks, $userId, $date) && $this->employed($employee, $date)
                            && $this->offMark($employee, $date, $holidays) === null) {
                            $empty[] = $date;
                        }
                        continue;
                    }

                    if ($date < $from || $date > $end) {
                        $problem($line, $code, $date, 'not in the period ' . $cycle->describe());
                        continue;
                    }

                    if (in_array($kind, ['leave', 'settle', 'HD'], true)) {
                        $mark = $kind === 'HD' ? '0.5' : strtoupper(trim((string) $row[$column]));
                        $counts[(string) $employee->code][$mark] = ($counts[(string) $employee->code][$mark] ?? 0) + 1;
                    }

                    if ($date > $to) {
                        $ahead++;
                        continue;
                    }

                    $shown = $this->shown($row[$column] ?? null);

                    if ($kind === 'bad') {
                        $problem($line, $code, $date, strtoupper($shown) === 'L'
                            ? '"L" does not say which leave: use ' . $codes . ' (or P for someone who came late)'
                            : '"' . $shown . '" is not P, 0.5, A, ' . $codes . ' or a day off');
                        continue;
                    }

                    $current = $record[$userId][$date] ?? null;
                    $leave = $onLeave[$userId][$date] ?? [];

                    // Leave on the day (approved or pending, LOP too, from an earlier upload or applied by the employee):
                    // the sheet decides the day again and the leave is deleted on save. The same leave code again keeps
                    // it (a pending one is approved by the sheet); a 0.5 keeps a half-day leave (it takes the other half).
                    $fromSheet = array_values(array_filter($leave, fn ($l) => $kind !== 'HD' || $l->duration !== 'half day'));
                    $keep = $kind === 'leave' && count($leave) === 1 && (int) $leave[0]->leave_type_id === (int) $type->id && $leave[0]->duration !== 'half day';

                    if ($fromSheet && $kind !== 'settle' && !$keep && !self::isLocked($locks, $userId, $date)) {
                        $withdraw[$userId . '|' . $date] = self::replacing($fromSheet, $line, $userId, (string) $employee->code, $employee->name, $date, strtoupper($shown), $kind === 'leave');
                        $leave = array_values(array_filter($leave, fn ($l) => !in_array($l, $fromSheet, true)));
                    }

                    if ($kind === 'leave') {
                        $wanted[] = compact('line', 'employee', 'date', 'type', 'current', 'leave');
                        continue;
                    }

                    if ($kind === 'settle') {
                        $unsettled[] = compact('line', 'employee', 'date', 'current', 'leave');
                        continue;
                    }

                    $approved = array_values(array_filter($leave, fn ($l) => $l->status === 'approved'));

                    if ($kind !== 'A' && array_filter($approved, fn ($l) => $l->duration !== 'half day')) {
                        $problem($line, $code, $date, 'marked ' . $shown . ', but ' . $approved[0]->type_name
                            . ' leave is approved on this day: cancel it in Leave Requests first');
                        continue;
                    }

                    if ($kind === 'HD') {
                        // which half: the one on record; with a morning leave, the afternoon; otherwise the morning
                        $kind = $current && $current['half'] ? $this->markOf($current)
                            : (($approved[0]->half_day_type ?? null) === 'first_half' ? 'HD2' : 'HD1');

                        if ($current && $current['half'] && $current['out'] !== null) {
                            $kind = null;   // a half day already, with its own times
                        }
                    }

                    $list[] = [$employee->code, null, Carbon::parse($date)->format('d-m-Y'), $kind, $kind === null ? $current['in'] : null,
                        $kind === null ? $current['out'] : null, null];
                    $lines[count($list)] = $line;
                }

                if ($empty) {
                    $blank[] = ['line' => $line, 'code' => (string) $employee->code, 'name' => $employee->name, 'dates' => $empty];
                }

                if ($ahead) {
                    $problem($line, $code, null, $ahead . ' day(s) after ' . Carbon::parse($to)->format('d M') . ' are filled in but have not happened yet');
                }
            }
        }

        if ($codeless && !$seen) {
            return ['error' => 'The sheet has no "Employee Code" column. Add it next to the names'
                . ' (the Arowana sheet on this page has the codes filled in) and upload it again.'];
        }

        if (!$seen && !$problems) {
            return ['error' => 'No employee lines were found under the dates in this sheet.'];
        }

        $result = parent::preview($list, $cycle);

        foreach (['changes', 'problems'] as $part) {
            foreach ($result[$part] as $i => $entry) {
                $result[$part][$i]['line'] = $lines[$entry['line']] ?? $entry['line'];
            }
        }

        // leave this upload deletes (the sheet marks the day otherwise) no longer counts against balance or monthly limit
        $gone = array_merge([], ...array_map(fn ($w) => $w['ids'], array_values(array_filter($withdraw, fn ($w) => !$w['for_leave']))));
        [$leaves, $same] = $this->planLeaves($wanted, $locks, $cycle, $problem, $gone);
        [$settle, $settled] = $this->planSettle($unsettled, $leaves, $locks, $cycle, $problem);

        // a leave replaced by another leave goes only when the new one can be added (else the day keeps the old one)
        $adding = array_flip(array_map(fn ($l) => $l['user_id'] . '|' . $l['date'], $leaves));
        $withdraw = array_values(array_filter($withdraw, fn ($w) => !$w['for_leave'] || isset($adding[$w['user_id'] . '|' . $w['date']])));
        $result['withdraw'] = $withdraw;
        $result['summary']['withdraw'] = count($withdraw);
        $same = array_merge($same, $settled);
        $result['problems'] = array_merge($result['problems'], $problems);
        $result['summary']['problems'] = count($result['problems']);
        $result['summary']['unchanged'] += count($same);
        $result['summary']['leave'] = count($leaves);
        $result['layout'] = 'register';
        $result['leaves'] = $leaves;
        $result['settle'] = $settle;
        $result['summary']['settle'] = count($settle['days']);
        $result['leaves_there'] = $same;
        $result['counts'] = $this->leaveCounts($counts);
        $result['notes'] = $notes;
        $result['checks'] = ['days' => count($this->days($cycle)), 'missing' => array_keys($checks['missing']), 'weekdays' => array_values($checks['weekdays']),
            'blank' => $blank, 'not_in_sheet' => $employees->reject(fn ($e) => isset($seen[(int) $e->id]))->count()];
        $result['grid'] = $this->registerGrid($result['changes'], array_merge($leaves,
            array_map(fn ($d) => $d + ['type_code' => 'L', 'type' => 'L'], array_values($settle['days']))), $cycle, $record, $employees);

        return $result;
    }

    /**
     * Whether two names can be one person: "K TULASI RAO" and "Kudara Tulasi Rao" can. They cannot when no word is
     * shared, or when each has a word the other lacks ("Musidipalli / Merupula Venkata Ramana").
     */
    protected function sameName(string $a, string $b): bool
    {
        [$a, $b] = [$this->words($a), $this->words($b)];

        if (!$a || !$b) {
            return true;
        }

        $extraA = array_filter($a, fn ($w) => !$this->hasWord($w, $b));
        $extraB = array_filter($b, fn ($w) => !$this->hasWord($w, $a));

        return count($extraA) < count($a) && (!$extraA || !$extraB);
    }

    /** @return string[] the words of a name, without initials */
    protected function words(string $name): array
    {
        return array_values(array_filter(preg_split('/[^\pL]+/u', mb_strtolower($name)), fn ($w) => mb_strlen($w) > 2));
    }

    /** Whether a word is among others, give or take the spelling ("Venkat", "Venkata") or two written as one ("Venkataramana"). */
    protected function hasWord(string $word, array $words): bool
    {
        foreach ($words as $w) {
            if ($w === $word || str_starts_with($w, $word) || str_starts_with($word, $w)
                || (min(strlen($w), strlen($word)) > 4 && (levenshtein($w, $word) <= 2 || str_contains($w, $word) || str_contains($word, $w)))) {
                return true;
            }
        }

        return false;
    }

    /** For a name without a code: who in the portal has the nearest name, for HR to look at. Never used as a match. */
    protected function likely(string $name, $employees): string
    {
        $words = $this->words($name);
        $score = [];

        foreach ($employees as $key => $e) {
            if ($n = count(array_filter($words, fn ($w) => $this->hasWord($w, $this->words((string) $e->name))))) {
                $score[$key] = $n;
            }
        }

        if (!$score) {
            return ': nobody in the portal has a name like it for this period';
        }

        $best = array_slice(array_keys($score, max($score)), 0, 3);

        return '. Nearest in the portal: ' . implode(', ', array_map(fn ($k) => $employees[$k]->name . ' (' . $employees[$k]->code . ')', $best))
            . '. If it is the same person, put that code in the sheet';
    }

    /** The day columns against the period: days without a column, and day names that do not go with their date. */
    protected function checkDays(array $head, array $above, PayPeriod $cycle, string $to, array &$checks): void
    {
        foreach ($this->days($cycle) as $date) {
            if ($date <= $to && $date < Carbon::now($this->tz)->toDateString() && !in_array($date, $head['dates'], true)) {
                $checks['missing'][$date] = true;
            }
        }

        foreach ($head['dates'] as $column => $date) {
            $written = trim((string) ($above[$column] ?? ''));
            $real = Carbon::parse($date)->format('D');

            if (preg_match('/^(sun|mon|tue|wed|thu|fri|sat)[a-z]*$/i', $written, $m) && strcasecmp($m[1], $real) !== 0) {
                $checks['weekdays'][$date] = ['date' => $date, 'written' => $written];
            }
        }
    }

    protected function employed(object $employee, string $date): bool
    {
        return !($employee->joining_date && $date < substr((string) $employee->joining_date, 0, 10))
            && !($employee->last_date && $date > substr((string) $employee->last_date, 0, 10));
    }

    /** Approved and pending leave, by employee and day. */
    protected function leavesOnRecord(array $ids, string $from, string $to): array
    {
        $out = [];

        foreach (array_chunk($ids, 500) as $chunk) {
            foreach (DB::table('leaves as l')->join('leave_types as t', 't.id', '=', 'l.leave_type_id')->whereIn('l.user_id', $chunk)
                ->whereIn('l.status', ['approved', 'pending'])->whereBetween('l.leave_date', [$from, $to])
                ->get(['l.id', 'l.user_id', 'l.leave_date', 'l.leave_type_id', 'l.duration', 'l.half_day_type', 'l.status', 'l.attendance_import_id', 't.type_name', 't.code']) as $l) {
                $out[(int) $l->user_id][substr((string) $l->leave_date, 0, 10)][] = $l;
            }
        }

        return $out;
    }

    /**
     * The leave days that can be added, under the rules of LeaveController::store for HR.
     *
     * @return array{0: array<int, array>, 1: array<int, array>}  the leaves to add, and those in Leave Requests already
     */
    protected function planLeaves(array $wanted, array $locks, PayPeriod $cycle, callable $problem, array $gone = []): array
    {
        $plan = [];
        $same = [];
        $people = User::withoutGlobalScope(ActiveScope::class)->with('roles', 'employeeDetail')
            ->whereIn('id', array_unique(array_map(fn ($w) => (int) $w['employee']->id, $wanted)))->get()->keyBy('id');
        $types = LeaveType::whereIn('id', array_unique(array_map(fn ($w) => (int) $w['type']->id, $wanted)))->get()->keyBy('id');
        $left = [];
        $month = [];
        $sickPlanned = [];   // probation Sick leave planned in this upload, by person and pay month

        foreach ($wanted as $w) {
            [$employee, $date, $line, $type] = [$w['employee'], $w['date'], $w['line'], $types[(int) $w['type']->id] ?? null];
            $userId = (int) $employee->id;
            $person = $people[$userId] ?? null;
            $refuse = fn ($why) => $problem($line, (string) $employee->code, $date, strtoupper($w['type']->code) . ': ' . $why);

            if (!$type || !$person) {
                $refuse('this leave type cannot be used');
                continue;
            }

            $full = array_values(array_filter($w['leave'], fn ($l) => (int) $l->leave_type_id === (int) $type->id && $l->duration !== 'half day'));

            if ($full && $full[0]->status === 'approved') {
                $same[] = ['line' => $line, 'code' => (string) $employee->code, 'name' => $employee->name, 'date' => $date,
                    'type_code' => strtoupper(trim($w['type']->code)), 'type' => $type->type_name];
                continue;
            }

            if (self::isLocked($locks, $userId, $date)) {
                $refuse('the payslip for ' . $cycle->describe() . ' is already approved for ' . $employee->name);
                continue;
            }

            if ($w['leave'] && (!$full || count($w['leave']) > 1)) {
                $other = $w['leave'][0];
                $refuse($other->type_name . ' leave (' . $other->status . ($other->duration === 'half day' ? ', half day' : '')
                    . ') is already on this day: change it in Leave Requests first');
                continue;
            }

            $pending = $full ? (int) $full[0]->id : null;   // they asked for it: the sheet approves it

            if ($pending && ($awaited = LeaveRules::documentAwaited(Leave::find($pending)))) {
                $refuse($awaited);
                continue;
            }

            if (!$this->employed($employee, $date)) {
                $refuse('not employed on this day');
                continue;
            }

            if ($this->isOff($person, $employee, $date)) {
                $refuse('a day off or holiday for ' . $employee->name . ', so no leave is needed');
                continue;
            }

            $earned = new EarnedLeavePolicy((int) $employee->company_id);

            if ($earned->isEarnedLeave((int) $type->id) && !$earned->canUse($userId)) {
                $refuse($earned->refusal($userId));
                continue;
            }

            if (!$type->leaveTypeCondition($type, $person)) {
                $refuse($employee->name . ' cannot take ' . $type->type_name . ' leave (probation, notice or the leave type\'s own rules)');
                continue;
            }

            // In probation, Sick leave only up to the branch's limit a pay month (0.5 = a half day; Settings > Branch
            // Attendance). A day beyond it stays unpaid; with half a day left the leave is a half day.
            $half = false;
            $sickKey = $userId . '|sick|' . PayPeriod::containing(Carbon::parse($date))->start->toDateString();
            $sickLeft = BranchCalendar::probationSickLeft($userId, $type, $date, $sickPlanned[$sickKey] ?? 0, array_merge($gone, $pending ? [$pending] : []));

            if ($sickLeft !== null) {
                if ($sickLeft < 0.5) {
                    $refuse($employee->name . ' is in probation: only ' . rtrim(rtrim(number_format((float) BranchCalendar::probationSickLimit($userId, $date), 1), '0'), '.')
                        . ' day of ' . $type->type_name . ' leave a month, already used in ' . PayPeriod::containing(Carbon::parse($date))->describe() . ' (the day stays unpaid)');
                    continue;
                }

                $half = $sickLeft < 1;
                $sickPlanned[$sickKey] = ($sickPlanned[$sickKey] ?? 0) + ($half ? 0.5 : 1);
            }

            if ($type->over_utilization === 'not_allowed' && !$type->isUnlimited()) {
                $key = $userId . '|' . $type->id;

                if (!isset($left[$key])) {
                    $quota = EmployeeLeaveQuota::where('user_id', $userId)->where('leave_type_id', $type->id)->first();
                    $left[$key] = $quota ? (float) LeaveHelper::effectiveLeavesRemaining($quota, $type, company(), $person) : 0.0;
                    $left[$key] += $gone ? (float) DB::table('leaves')->whereIn('id', $gone)->where('user_id', $userId)->where('leave_type_id', $type->id)
                        ->where('status', 'approved')->selectRaw("coalesce(sum(case when duration = 'half day' then 0.5 else 1 end), 0) as n")->value('n') : 0.0;
                }

                if ($left[$key] < ($half ? 0.5 : 1)) {
                    $refuse('no ' . $type->type_name . ' leave left for ' . $employee->name . ' (mark it LOP, or correct the balance)');
                    continue;
                }

                if ((float) $type->monthly_limit > 0) {
                    // the month is the salary period (21st to 20th), not the calendar month
                    $salaryPeriod = PayPeriod::containing(Carbon::parse($date));
                    $monthKey = $key . '|' . $salaryPeriod->start->toDateString();
                    $month[$monthKey] ??= (float) DB::table('leaves')->where('user_id', $userId)->where('leave_type_id', $type->id)
                        ->whereIn('status', ['approved', 'pending'])->where('id', '!=', $pending ?? 0)->whereNotIn('id', $gone ?: [0])
                        ->whereBetween('leave_date', [$salaryPeriod->start->toDateString() . ' 00:00:00', $salaryPeriod->end->toDateString() . ' 23:59:59'])
                        ->selectRaw("coalesce(sum(case when duration = 'half day' then 0.5 else 1 end), 0) as n")->value('n');

                    if ($month[$monthKey] + 1 > (float) $type->monthly_limit) {
                        $refuse('only ' . (float) $type->monthly_limit . ' day(s) of ' . $type->type_name . ' leave a month, already used in '
                            . $salaryPeriod->describe() . ' by ' . $employee->name);
                        continue;
                    }

                    $month[$monthKey]++;
                }

                $left[$key] -= $half ? 0.5 : 1;
            }

            $current = $w['current'];
            $plan[] = ['line' => $line, 'user_id' => $userId, 'company_id' => (int) $employee->company_id, 'code' => (string) $employee->code,
                'name' => $employee->name, 'date' => $date, 'type_id' => (int) $type->id, 'type_code' => strtoupper(trim($w['type']->code)),
                'type' => $type->type_name . ($half ? ' (half day, probation)' : ''), 'paid' => (int) $type->paid, 'pending' => $pending, 'half' => $half,
                'from' => $current ? $this->markOf($current) . ' ' . $current['in'] . '–' . ($current['out'] ?? 'no clock-out') : null];
        }

        return [$plan, $same];
    }

    /** A holiday, a roster Day Off or a weekly off of this employee. */
    protected function isOff(User $person, object $employee, string $date): bool
    {
        return Holiday::where('date', $date)->applicableTo($person->employeeDetail)->exists()
            || DayOffLeaves::dayOffDates((int) $person->id, [$date]) !== []
            || !ShiftResolver::worksOn(ShiftResolver::shared((int) $employee->company_id ?: null)->shiftOn((int) $person->id, $date), $date);
    }

    /**
     * The leave of the sheet as its own columns show it: CL, SL and LOP always, the others when they are used, half
     * days as 0.5, and TL = every leave day + half of each half day.
     *
     * @param array<string, array<string, int>> $counts employee code => mark => days
     */
    protected function leaveCounts(array $counts): array
    {
        $sum = [];

        foreach ($counts as $marks) {
            foreach ($marks as $mark => $n) {
                $sum[$mark] = ($sum[$mark] ?? 0) + $n;
            }
        }

        $columns = array_values(array_filter($this->marks(), fn ($m) => in_array($m, ['CL', 'SL', 'LOP'], true) || isset($sum[$m])));
        $total = fn ($marks) => array_sum(array_diff_key($marks, ['0.5' => 1])) + ($marks['0.5'] ?? 0) / 2;

        return ['columns' => array_merge($columns, ['0.5']), 'people' => array_map(fn ($m) => $m + ['TL' => $total($m)], $counts), 'sheet' => $sum + ['TL' => $total($sum)]];
    }

    /** The register after saving, with the leave days under their own code. */
    protected function registerGrid(array $changes, array $leaves, PayPeriod $cycle, array $record, $employees): array
    {
        $grid = $this->grid(array_merge($changes, array_map(fn ($l) => $this->clearing($l), $leaves)), $cycle, $record, $employees);
        $byCode = [];

        foreach ($leaves as $l) {
            $byCode[$l['code']][$l['date']] = $l;
        }

        foreach ($grid['rows'] as $i => $row) {
            foreach ($byCode[$row['code']] ?? [] as $date => $l) {
                $grid['rows'][$i]['days'][$date] = [$l['type_code'], true, ($l['type_code'] === 'L' ? 'L: choose OT or leave below' : $l['type'] . ' leave, approved') . ($l['from'] ? ' (was ' . $l['from'] . ')' : '')];
                $grid['rows'][$i]['totals']['absent']--;
            }
        }

        return $grid;
    }

    /** A leave day as the attendance change that goes with it: what is on record comes off. */
    protected function clearing(array $l): array
    {
        return ['state' => 'absent', 'half' => false, 'line' => $l['line'], 'user_id' => $l['user_id'], 'company_id' => $l['company_id'],
            'code' => $l['code'], 'name' => $l['name'], 'date' => $l['date'], 'from' => $l['from']];
    }

    // ------------------------------------------------------------------ apply

    /** Attendance as the other format saves it, then the leave, tied to the upload. */
    public function apply(array $preview, PayPeriod $cycle, int $by, ?string $file = null): array
    {
        $withdraw = $preview['withdraw'] ?? [];
        $locks = $this->locks(array_values(array_unique(array_merge(array_column($preview['leaves'] ?? [], 'user_id'), array_column($withdraw, 'user_id')))), $cycle);
        $to = $this->lastDay($cycle);
        $skipped = [];
        $leaves = [];
        $otLeft = [];

        // first, the leave of an earlier upload that this sheet replaces (not on days whose payslip was approved meanwhile)
        $withdrawn = ImportOverride::withdraw(array_values(array_filter($withdraw, function ($w) use ($locks, &$skipped) {
            if (self::isLocked($locks, (int) $w['user_id'], $w['date'])) {
                $skipped[] = $w['name'] . ' ' . Carbon::parse($w['date'])->format('d-m-Y') . ': payslip approved meanwhile';

                return false;
            }

            return true;
        })), $file, $by);

        // looked at again: payroll or somebody else's leave may have come in between
        foreach ($preview['leaves'] ?? [] as $l) {
            $who = $l['name'] . ' ' . Carbon::parse($l['date'])->format('d-m-Y');
            $there = DB::table('leaves')->where('user_id', $l['user_id'])->whereDate('leave_date', $l['date'])
                ->whereIn('status', ['approved', 'pending'])->get(['id', 'status']);
            $asPlanned = $l['pending'] ? $there->count() === 1 && (int) $there[0]->id === (int) $l['pending'] && $there[0]->status === 'pending' : $there->isEmpty();

            if (self::isLocked($locks, (int) $l['user_id'], $l['date'])) {
                $skipped[] = $who . ': payslip approved meanwhile';
            } elseif ($l['date'] < $cycle->start->toDateString() || $l['date'] > $to) {
                $skipped[] = $who . ': outside the period';
            } elseif (!$asPlanned) {
                $skipped[] = $who . ': the leave on this day changed meanwhile';
            } elseif (!empty($l['ot']) && ($otLeft[$l['user_id']] ??= (new OtCover())->free((int) $l['user_id'])) < $l['ot']) {
                $skipped[] = $who . ': the OT balance was used meanwhile';
            } else {
                if (!empty($l['ot'])) {
                    $otLeft[$l['user_id']] -= $l['ot'];
                }

                $leaves[] = $l;
            }
        }

        $clear = array_values(array_filter($leaves, fn ($l) => $l['from'] !== null));
        $result = parent::apply(['changes' => array_merge($preview['changes'] ?? [], array_map(fn ($l) => $this->clearing($l), $clear)), 'withdraw' => []] + $preview, $cycle, $by, $file);
        $result['skipped'] = array_merge($result['skipped'], $skipped);
        $result['leaves'] = count($leaves);
        $result['withdrawn'] = $withdrawn;

        if (!$leaves) {
            return $result;
        }

        $result['removed'] = max(0, $result['removed'] - count($clear));
        $importId = DB::transaction(fn () => $this->saveLeaves($leaves, $result['import_id'], count($clear), count($skipped), $cycle, $by, $file));
        $result['import_id'] = $importId;

        foreach (collect($leaves)->unique(fn ($l) => $l['user_id'] . '|' . $l['type_id']) as $l) {
            try {
                Artisan::call('app:recalculate-leaves-quotas', ['company' => $l['company_id'], 'user' => $l['user_id'], 'leaveType' => $l['type_id']]);
            } catch (\Throwable $e) {
                Log::warning('Leave balance not recalculated after attendance upload ' . $importId, ['user' => $l['user_id'], 'error' => $e->getMessage()]);
            }
        }

        $this->tellEmployees($leaves);
        \App\Services\Payroll\AttendanceDays::forgetShared();
        $review = new DailyAttendanceReview();
        $today = Carbon::now($this->tz)->toDateString();

        foreach ($leaves as $l) {
            if ($l['date'] < $today) {
                rescue(fn () => $review->refresh((int) $l['user_id'], Carbon::parse($l['date'], $this->tz)->startOfDay()));
            }
        }

        return $result;
    }

    /** One notice in the bell for each employee, with the leave the system added for them. No mail. */
    protected function tellEmployees(array $leaves): void
    {
        $byUser = collect($leaves)->groupBy('user_id');

        foreach (User::whereIn('id', $byUser->keys())->get() as $person) {
            $days = $byUser[$person->id]->sortBy('date')->map(fn ($l) => (empty($l['ot']) ? $l['type_code'] : 'OT') . ' ' . Carbon::parse($l['date'])->format('d M'))->implode(', ');
            rescue(fn () => $person->notifyNow(new \App\Notifications\LeaveFromSheetNotice($days)));
        }
    }

    /** Write the leave days and the upload's log of them. Returns the upload's id. */
    protected function saveLeaves(array $leaves, ?int $importId, int $cleared, int $skipped, PayPeriod $cycle, int $by, ?string $file): int
    {
        $importId ??= DB::table('attendance_imports')->insertGetId([
            'company_id' => DB::table('companies')->value('id'), 'period' => $this->key($cycle), 'period_label' => $cycle->describe(),
            'file_name' => $file ? mb_substr($file, 0, 191) : null, 'days_created' => 0, 'days_replaced' => 0, 'days_skipped' => 0,
            'replaced_rows' => '[]', 'changes' => '[]', 'created_by' => $by, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $note = 'Created by the system from an Excel upload (attendance sheet)' . ($file ? ': ' . $file : '');
        $log = [];

        foreach ($leaves as $l) {
            $approved = ['status' => 'approved', 'approved_by' => $by, 'approved_at' => now(), 'approval_step' => LeaveApprovals::DONE,
                'attendance_import_id' => $importId, 'last_updated_by' => $by, 'updated_at' => now()];
            $group = Str::random(16);

            if ($l['pending']) {
                $id = (int) $l['pending'];
                $group = DB::table('leaves')->where('id', $id)->value('unique_id');
                DB::table('leaves')->where('id', $id)->update($approved + (!empty($l['half']) ? ['duration' => 'half day', 'half_day_type' => 'first_half'] : []));
            } else {
                $id = DB::table('leaves')->insertGetId($approved + ['company_id' => $l['company_id'], 'user_id' => $l['user_id'],
                    'leave_type_id' => $l['type_id'], 'unique_id' => $group, 'duration' => !empty($l['half']) ? 'half day' : 'single',
                    'half_day_type' => !empty($l['half']) ? 'first_half' : null, 'leave_date' => $l['date'],
                    'paid' => $l['paid'], 'added_by' => $by, 'reason' => $this->settledAs($l) . $note, 'created_at' => now()]);
            }

            if (!empty($l['ot'])) {
                (new OtCover())->hold($id, (int) $l['user_id'], (int) $l['company_id'], $cycle, (float) $l['ot'], $l['date'], $by);
            }

            DB::table('leave_approvals')->insert(['leave_id' => $id, 'unique_id' => $group, 'step' => 'hr', 'action' => 'approved',
                'user_id' => $by, 'note' => mb_substr($this->settledAs($l) . $note, 0, 500), 'created_at' => now()]);
            $log[$l['user_id'] . '|' . $l['date']] = ['user_id' => $l['user_id'], 'code' => $l['code'], 'name' => $l['name'], 'date' => $l['date'],
                'state' => 'leave', 'mark' => empty($l['ot']) ? $l['type_code'] : 'OT', 'in' => null, 'out' => null, 'overnight' => false, 'from' => $l['from'], 'line' => $l['line']];
        }

        // the attendance taken off for a leave is logged with the leave, not as an absence
        $row = DB::table('attendance_imports')->where('id', $importId)->first(['changes', 'days_created', 'days_skipped']);
        $kept = array_filter(json_decode((string) $row->changes, true) ?: [], fn ($c) => !isset($log[$c['user_id'] . '|' . $c['date']]));
        DB::table('attendance_imports')->where('id', $importId)->update([
            'changes' => json_encode(array_merge(array_values($kept), array_values($log))),
            'days_created' => $row->days_created + count($leaves) - $cleared,   // a leave over attendance is counted as corrected
            'days_skipped' => $row->days_skipped + $skipped,
        ]);

        return $importId;
    }

    /** For an L day, how HR settled it: the start of the leave's reason. */
    protected function settledAs(array $l): string
    {
        if (empty($l['l'])) {
            return '';
        }

        return 'L, ' . match (true) {
            !empty($l['ot']) => 'covered by ' . OtBank::fmt((float) $l['ot']) . 'h of OT',
            (bool) $l['paid'] => 'covered by ' . $l['type'] . ' leave',
            default => 'loss of pay',
        } . '. ';
    }

    // ------------------------------------------------------------------ sheet

    /**
     * The sheet to fill in: a block per division, what is on record already in it.
     *
     * A day whose attendance is late, short or without a clock-out is left blank and listed in
     * 'check': P there would pay it as a full day, which only HR should decide.
     *
     * @return array{dates: string[], blocks: array<int, array{title: string, rows: array<int, array>}>}
     */
    public function register(PayPeriod $cycle): array
    {
        $employees = $this->employees($cycle);
        $ids = $employees->pluck('id')->map(fn ($id) => (int) $id)->all();
        $dates = $this->days($cycle);
        $record = $this->onRecord($ids, $dates[0], $this->lastDay($cycle));
        $onLeave = $this->leavesOnRecord($ids, $dates[0], end($dates));
        $byOt = OtCover::ofLeaves(array_map(fn ($l) => (int) $l->id, array_merge([], ...array_map(fn ($d) => array_merge([], ...array_values($d)), array_values($onLeave)))));
        $holidays = $this->holidays($cycle);
        $divisions = DB::table('employee_details as d')->leftJoin('teams as t', 't.id', '=', 'd.department_id')
            ->whereIn('d.user_id', $ids)->pluck('t.team_name', 'd.user_id');
        $blocks = [];

        foreach ($employees as $e) {
            $id = (int) $e->id;
            $row = ['code' => (string) $e->code, 'name' => $e->name, 'days' => [], 'check' => []];

            foreach ($dates as $date) {
                $day = $record[$id][$date] ?? null;
                $approved = array_values(array_filter($onLeave[$id][$date] ?? [], fn ($l) => $l->status === 'approved'));

                if ($approved && $approved[0]->duration !== 'half day') {
                    $mark = isset($byOt[(int) $approved[0]->id]) && $this->takesL() ? 'L' : (strtoupper(trim((string) $approved[0]->code)) ?: null);
                } elseif ($day && $day['half'] && $day['out'] !== null) {
                    $mark = 0.5;
                } elseif ($day) {
                    $full = $day['out'] !== null && $this->plan('P', null, null, $day, $id, (int) $e->company_id ?: null, $date)['state'] === 'unchanged';
                    $mark = $full ? 'P' : null;

                    if (!$full) {
                        $row['check'][] = $date;
                    }
                } else {
                    $mark = $this->offMark($e, $date, $holidays);
                }

                $row['days'][$date] = $mark;
            }

            $blocks[trim((string) ($divisions[$id] ?? '')) ?: 'No division'][] = $row;
        }

        ksort($blocks, SORT_NATURAL | SORT_FLAG_CASE);

        return ['dates' => $dates, 'blocks' => array_map(fn ($title, $rows) => ['title' => (string) $title, 'rows' => $rows], array_keys($blocks), $blocks)];
    }

    /** A small filled-in sheet on real codes that can be uploaded as it is: P, 0.5, CL, SL, LOP and A. */
    public function registerSample(PayPeriod $cycle): array
    {
        $employees = $this->employees($cycle);
        $ids = $employees->pluck('id')->map(fn ($id) => (int) $id)->all();
        $locks = $this->locks($ids, $cycle);
        $dates = $this->days($cycle);
        $to = $this->lastDay($cycle);
        $onLeave = $this->leavesOnRecord($ids, $dates[0], end($dates));
        $holidays = $this->holidays($cycle);
        [$sl, $cl, $lop] = array_map(fn ($code) => isset($this->leaveTypes()[$code]) ? $code : 'P', ['SL', 'CL', 'LOP']);
        // the mark on the employee's nth working day; P on the others
        $marks = [[4 => $sl], [5 => 0.5], [3 => $cl], [6 => 'A'], [2 => $lop], [4 => 0.5, 7 => $sl]];
        $rows = [];

        foreach ($employees as $e) {
            if (count($rows) === count($marks)) {
                break;
            }

            if (isset($locks[(int) $e->id]) || isset($onLeave[(int) $e->id]) || $e->last_date
                || ($e->joining_date && substr((string) $e->joining_date, 0, 10) > $dates[0])) {
                continue;
            }

            $special = $marks[count($rows)];
            $days = [];
            $n = 0;

            foreach ($dates as $date) {
                $days[$date] = $this->offMark($e, $date, $holidays) ?? ($date > $to ? null : ($special[++$n] ?? 'P'));
            }

            $rows[] = ['code' => (string) $e->code, 'name' => $e->name, 'days' => $days, 'check' => []];
        }

        return ['dates' => $dates, 'blocks' => [['title' => 'Sample', 'rows' => $rows]]];
    }

    /** @return string[] every day of the period */
    protected function days(PayPeriod $cycle): array
    {
        $dates = [];

        for ($d = $cycle->start->copy(); $d->toDateString() <= $cycle->end->toDateString(); $d->addDay()) {
            $dates[] = $d->toDateString();
        }

        return $dates;
    }

    /** @return array<string, object[]> the period's holidays by date, with who each is for */
    protected function holidays(PayPeriod $cycle): array
    {
        $out = [];
        $columns = ['date', 'department_id_json', 'designation_id_json', 'employment_type_json'];

        foreach (DB::table('holidays')->whereBetween('date', [$cycle->start->toDateString(), $cycle->end->toDateString()])
            ->get(BranchCalendar::holidaysHaveBranches() ? array_merge($columns, ['branch_id_json']) : $columns) as $h) {
            $out[substr((string) $h->date, 0, 10)][] = $h;
        }

        return $out;
    }

    /** @var array<int, object> division, designation and employment type by employee, for the holiday limits */
    protected array $holidayPeople = [];

    /**
     * "Sun" on a weekly off, "H" on a holiday, null on a working day. A holiday counts only for the people it is
     * for (divisions, designations, employment types and branches), as payroll counts it (AttendanceDays).
     */
    protected function offMark(object $employee, string $date, array $holidays): ?string
    {
        if (!ShiftResolver::worksOn(ShiftResolver::shared((int) $employee->company_id ?: null)->shiftOn((int) $employee->id, $date), $date)) {
            return Carbon::parse($date)->format('D');
        }

        $userId = (int) $employee->id;

        foreach ($holidays[$date] ?? [] as $holiday) {
            $person = $this->holidayPeople[$userId] ??= DB::table('employee_details')->where('user_id', $userId)
                ->first(['department_id', 'designation_id', 'employment_type']) ?? (object) [];
            $for = true;

            foreach (['department_id_json' => 'department_id', 'designation_id_json' => 'designation_id', 'employment_type_json' => 'employment_type'] as $column => $field) {
                $limit = $holiday->{$column} ?? null;
                $list = ($limit !== null && $limit !== '' && $limit !== 'null') ? json_decode((string) $limit, true) : null;

                if (is_array($list) && $list !== [] && !in_array((string) ($person->{$field} ?? ''), array_map('strval', $list), true)) {
                    $for = false;
                    break;
                }
            }

            if ($for && BranchCalendar::holidayCovers($holiday->branch_id_json ?? null, $userId, $date)) {
                return 'H';
            }
        }

        return null;
    }
}

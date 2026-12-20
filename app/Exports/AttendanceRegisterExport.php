<?php

namespace App\Exports;

use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Attendance in the Arowana format (AttendanceRegisterImport): a block per division, one line per
 * employee, the period's days across, then the CL / SL / LOP / 0.5 / TL counts. The upload reads the
 * employee code and the days only.
 */
class AttendanceRegisterExport implements WithMultipleSheets
{
    public function __construct(protected array $register, protected string $period, protected array $codes, protected ?array $shift = null)
    {
    }

    public function sheets(): array
    {
        return [new AttendanceRegisterTab($this->register, $this->codes), new AttendanceRegisterHelpTab($this->period, $this->codes, $this->shift)];
    }
}

class AttendanceRegisterTab implements FromArray, WithTitle, WithEvents
{
    /** S.No, Employee Code, Name; the days start after them. */
    protected const FIRST_DAY = 4;

    public function __construct(protected array $register, protected array $codes)
    {
    }

    public function title(): string
    {
        return 'Attendance';
    }

    public function array(): array
    {
        return [];   // written cell by cell below
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => fn (AfterSheet $event) => $this->write($event->sheet->getDelegate())];
    }

    protected function write(Worksheet $sheet): void
    {
        $col = fn (int $n) => Coordinate::stringFromColumnIndex($n);
        $dates = $this->register['dates'];
        $first = $col(self::FIRST_DAY);
        $last = $col(self::FIRST_DAY + count($dates) - 1);
        $sum = self::FIRST_DAY + count($dates);   // CL, SL, LOP, 0.5, TL from here
        $end = $col($sum + 4);
        $totals = ['CL' => '7030A0', 'SL' => 'ED7D31', 'LOP' => 'FF0000', '0.5' => 'FF0000', 'TL' => '548235'];
        $line = 1;
        $ranges = [];

        $sheet->getParent()->getDefaultStyle()->getFont()->setName('Calibri')->setSize(9);

        foreach ($this->register['blocks'] as $block) {
            $top = $line;
            $sheet->setCellValueExplicit("A$top", $block['title'], DataType::TYPE_STRING)->mergeCells("A$top:C$top");
            $sheet->fromArray(['S.No', 'Employee Code', 'Name of the Employee'], null, 'A' . ($top + 1));

            foreach ($dates as $i => $date) {
                $c = $col(self::FIRST_DAY + $i);
                $sheet->setCellValue($c . $top, Carbon::parse($date)->format('D'));
                $sheet->setCellValue($c . ($top + 1), ExcelDate::PHPToExcel(Carbon::parse($date)->startOfDay()->format('Y-m-d')));
            }

            foreach (array_keys($totals) as $i => $title) {
                $c = $col($sum + $i);
                $sheet->setCellValueExplicit($c . $top, (string) $title, DataType::TYPE_STRING)->mergeCells($c . $top . ':' . $c . ($top + 1));
                $sheet->getStyle($c . $top)->getFont()->setBold(true)->setSize(11)->getColor()->setRGB($totals[$title]);
            }

            $line += 2;
            $from = $line;

            foreach ($block['rows'] as $n => $row) {
                $sheet->setCellValue("A$line", $n + 1);
                $sheet->setCellValueExplicit("B$line", $row['code'], DataType::TYPE_STRING);
                $sheet->setCellValueExplicit("C$line", $row['name'], DataType::TYPE_STRING);

                foreach ($dates as $i => $date) {
                    $c = $col(self::FIRST_DAY + $i) . $line;

                    if (($row['days'][$date] ?? null) !== null) {
                        $sheet->setCellValue($c, $row['days'][$date]);
                    }

                    if (in_array($date, $row['check'], true)) {
                        $sheet->getStyle($c)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFF2CC');
                    }
                }

                $days = "$first$line:$last$line";
                $count = fn ($code) => 'COUNTIF(' . $days . ',"' . $code . '")';
                $sheet->setCellValue($col($sum) . $line, '=' . $count('CL'));
                $sheet->setCellValue($col($sum + 1) . $line, '=' . $count('SL'));
                $sheet->setCellValue($col($sum + 2) . $line, '=' . $count('LOP'));
                $sheet->setCellValue($col($sum + 3) . $line, '=COUNTIF(' . $days . ',0.5)');
                $sheet->setCellValue($col($sum + 4) . $line, '=' . implode('+', array_map($count, $this->codes)) . ($this->codes ? '+' : '') . 'COUNTIF(' . $days . ',0.5)*0.5');
                $line++;
            }

            $to = max($from, $line - 1);
            $sheet->setCellValue("C$line", 'Total');

            foreach ($dates as $i => $date) {
                $c = $col(self::FIRST_DAY + $i);
                $sheet->setCellValue($c . $line, '=COUNTIF(' . $c . $from . ':' . $c . $to . ',"P")');
            }

            $sheet->getStyle("A$top:$end$line")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('000000');
            $sheet->getStyle("A$top:$end$line")->getAlignment()->setHorizontal('center')->setVertical('center');
            $sheet->getStyle("B$from:C$line")->getAlignment()->setHorizontal('left');
            $sheet->getStyle("$first$top:$end$line")->getFont()->setBold(true);
            $sheet->getStyle("A" . ($top + 1) . ':C' . ($top + 1))->getFont()->setBold(true);
            $sheet->getStyle("C$line")->getFont()->setBold(true);
            $sheet->getStyle("A$top")->getFont()->setBold(true)->setSize(11);
            $sheet->getStyle("A$top:C$top")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFFF00');
            $sheet->getStyle("$first$top:$last$top")->getFont()->getColor()->setRGB('0000FF');
            $sheet->getStyle("$first" . ($top + 1) . ":$last" . ($top + 1))->getFont()->getColor()->setRGB('FF00FF');
            $sheet->getStyle("$first" . ($top + 1) . ":$last" . ($top + 1))->getNumberFormat()->setFormatCode('d-mmm');
            $ranges[] = "$first$from:$last$to";
            $line += 2;   // an empty line between divisions
        }

        if ($ranges) {
            $this->marks($sheet, $ranges);
        }

        $sheet->getColumnDimension('A')->setWidth(6);
        $sheet->getColumnDimension('B')->setWidth(15);
        $sheet->getColumnDimension('C')->setWidth(32);

        for ($i = self::FIRST_DAY; $i <= $sum + 4; $i++) {
            $sheet->getColumnDimension($col($i))->setWidth(7.5);   // wide enough for 10-Dec: no #####
        }

        $sheet->freezePane($first . '3');
        $sheet->setSelectedCell($first . '3');
    }

    /** The colours of the marks, as they are typed, and the list to pick them from. */
    protected function marks(Worksheet $sheet, array $ranges): void
    {
        $colours = ['"CL"' => '7030A0', '"SL"' => 'ED7D31', '"EL"' => '2E75B6', '"LOP"' => 'FF0000', '"L"' => 'FF0000', '"A"' => 'FF0000', '0.5' => 'FF0000',
            '"Sun"' => '0000FF', '"Sat"' => '0000FF', '"H"' => '0000FF'];
        $list = new DataValidation();
        $list->setType(DataValidation::TYPE_LIST)->setErrorStyle(DataValidation::STYLE_WARNING)->setAllowBlank(true)->setShowDropDown(true)
            ->setShowErrorMessage(true)->setErrorTitle('Attendance')
            ->setError('P, 0.5 (half day), A (absent), ' . implode(', ', $this->codes) . ', or Sun / WO / H for a day off.')
            ->setFormula1('"' . implode(',', array_merge(['P', '0.5', 'A'], $this->codes, ['Sun', 'H'])) . '"');

        foreach ($ranges as $range) {
            $rules = [];

            foreach ($colours as $value => $rgb) {
                $rule = new Conditional();
                $rule->setConditionType(Conditional::CONDITION_CELLIS)->setOperatorType(Conditional::OPERATOR_EQUAL)->addCondition((string) $value);
                $rule->getStyle()->getFont()->getColor()->setRGB($rgb);
                $rules[] = $rule;
            }

            $sheet->getStyle($range)->setConditionalStyles($rules);
            $sheet->setDataValidation($range, clone $list);
        }
    }
}

class AttendanceRegisterHelpTab implements FromArray, WithTitle, WithEvents
{
    public function __construct(protected string $period, protected array $codes, protected ?array $shift)
    {
    }

    public function title(): string
    {
        return 'How to fill';
    }

    public function array(): array
    {
        $s = $this->shift ?? ['start' => '09:30', 'end' => '18:30', 'half' => '14:00'];

        return [
            ['Arowana attendance sheet: ' . $this->period],
            [''],
            ['You write', 'What is saved'],
            ['P', 'Present, ' . $s['start'] . ' to ' . $s['end'] . ' (or the employee\'s own shift)'],
            ['0.5', 'Half day, morning: ' . $s['start'] . ' to ' . $s['half']],
            ['A', 'Absent: the day\'s attendance is taken off'],
            [implode(', ', array_diff($this->codes, ['L'])), 'Leave of that type, added to Leave Requests as approved'],
            ['L', 'One more leave in the month: after the upload you choose OT, leave balance or LOP for each of them'],
            ['Sun, WO, H', 'Week off or holiday: the day is left as it is'],
            ['Blank', 'The day is left as it is'],
            [''],
            ['Employee Code is needed: the line is matched on it. The name is only to read.'],
            ['A yellow day has attendance on record that is late, short or without a clock-out. Leave it blank to keep it; P makes it a full day.'],
            ['Leave follows the balance and the monthly limit of the leave type; a day over them is left out and listed.'],
            ['The CL, SL, LOP, 0.5, TL and Total counts are only for you; they are not read.'],
            ['Days with payroll generated, and days that have not happened yet, are not changed.'],
            ['Nothing is saved when you upload: the page shows every change first, and you confirm it.'],
        ];
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $event) {
            $sheet = $event->sheet->getDelegate();
            $sheet->getColumnDimension('A')->setWidth(24);
            $sheet->getColumnDimension('B')->setWidth(90);
            $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
            $sheet->getStyle('A3:B3')->getFont()->setBold(true);
            $sheet->getStyle('A4:A10')->getFont()->setBold(true);
            $sheet->getStyle('A4:A10')->getAlignment()->setHorizontal('left');
        }];
    }
}

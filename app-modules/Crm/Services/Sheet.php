<?php

namespace AppModules\Crm\Services;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Csv;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** A list as an Excel or CSV file (SRS 6.7: both on every list). Text is written as text, so a name starting with "=" is never a formula. */
class Sheet
{
    /** A list page asked for as a file? */
    public static function asked($request): bool
    {
        return in_array($request->query('format'), ['xlsx', 'csv'], true);
    }

    /** A stored amount as a number (empty stays empty). */
    public static function num($v): ?float
    {
        return $v === null || $v === '' ? null : (float) $v;
    }

    /** @param array<int, array> $rows */
    public static function download(string $name, array $head, array $rows, ?string $format = 'xlsx')
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet()->setTitle(mb_substr(ucfirst(str_replace('-', ' ', $name)), 0, 31));

        foreach (array_merge([$head], $rows) as $r => $row) {
            foreach (array_values($row) as $c => $value) {
                if ($value === null || $value === '') {
                    continue;
                }
                $cell = Coordinate::stringFromColumnIndex($c + 1) . ($r + 1);
                // a CSV has no cell types: a text starting with = or @ would run as a formula in Excel
                if ($format === 'csv' && is_string($value) && preg_match('/^[=@]/', $value)) {
                    $value = "'" . $value;
                }
                is_int($value) || is_float($value) ? $sheet->setCellValue($cell, $value) : $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
            }
        }

        $last = Coordinate::stringFromColumnIndex(count($head));
        $sheet->getStyle('A1:' . $last . '1')->getFont()->setBold(true);
        $sheet->freezePane('A2');
        for ($c = 1; $c <= count($head); $c++) {
            $sheet->getColumnDimensionByColumn($c)->setAutoSize(true);
        }

        $csv = $format === 'csv';
        $writer = $csv ? (new Csv($book))->setUseBOM(true) : new Xlsx($book);

        return response()->streamDownload(fn () => $writer->save('php://output'), $name . '-' . now()->format('Y-m-d') . ($csv ? '.csv' : '.xlsx'),
            ['Content-Type' => $csv ? 'text/csv; charset=UTF-8' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** A date for a sheet: DD-MM-YYYY. */
    public static function date($value): string
    {
        return $value ? \Carbon\Carbon::parse($value)->format('d-m-Y') : '';
    }
}

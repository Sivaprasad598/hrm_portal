<?php

namespace AppModules\RecruitPlus\Services;

use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * A job board's export (Naukri, LinkedIn, Indeed ... or our template) read into candidate fields. Every board names
 * its columns differently and some put a title above them, so the header row is looked for and matched by meaning.
 */
class SheetReader
{
    public const MAX_ROWS = 500;

    /** our field => column names it goes by (lower case, only letters and digits compared). The first match wins. */
    private const COLUMNS = [
        'name' => ['candidate name', 'name of the candidate', 'applicant name', 'full name', 'name', 'candidate'],
        'first_name' => ['first name'],
        'last_name' => ['last name', 'surname'],
        'email' => ['email id', 'email address', 'email', 'e-mail', 'candidate email', 'mail id'],
        'mobile' => ['mobile number', 'mobile no', 'mobile', 'phone number', 'phone no', 'phone', 'contact number', 'contact no', 'candidate phone'],
        'position' => ['job title applied', 'applied for', 'applied position', 'job title', 'job name', 'position', 'job', 'job code'],
        'total_experience' => ['total experience', 'work experience', 'experience in years', 'experience', 'years of experience', 'exp'],
        'qualification' => ['highest qualification', 'qualification', 'under graduation degree', 'ug degree', 'education', 'post graduation degree'],
        'current_company' => ['current company name', 'current company', 'curr company name', 'current employer', 'company', 'organization'],
        'current_designation' => ['current company designation', 'curr company designation', 'current designation', 'designation', 'current title', 'current position', 'headline'],
        'current_location' => ['current location', 'candidate location', 'location', 'city', 'current city'],
        'current_ctc' => ['annual salary', 'current salary', 'current ctc', 'ctc', 'salary'],
        'expected_ctc' => ['expected salary', 'expected ctc'],
        'notice_period_days' => ['notice period', 'notice period availability to join', 'availability', 'notice'],
        'skills' => ['key skills', 'skills', 'skill set', 'relevant skills'],
        'message' => ['resume headline', 'summary', 'cover letter', 'cover note', 'notes'],
    ];

    /** @return array<int, array<string, mixed>>|string the rows (with 'line'), or what is wrong with the file */
    public static function read(string $path)
    {
        try {
            $reader = IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(true);
            $data = $reader->load($path)->getSheet(0)->toArray(null, true, false, false);
        } catch (\Throwable $e) {
            return 'The file could not be read as a spreadsheet.';
        }

        [$top, $columns] = self::header($data);

        if ($top === null) {
            return 'No name column with an email or mobile column was found in the sheet. Use the export as the job board gives it, or our template.';
        }

        $rows = [];

        foreach (array_slice($data, $top + 1, null, true) as $i => $row) {
            $get = fn ($f) => isset($columns[$f]) ? trim((string) ($row[$columns[$f]] ?? '')) : '';
            $name = $get('name') ?: trim($get('first_name') . ' ' . $get('last_name'));
            $email = strtolower($get('email'));

            if ($name === '' && $email === '' && $get('mobile') === '') {
                continue;
            }

            if (count($rows) >= self::MAX_ROWS) {
                return 'The sheet has more than ' . self::MAX_ROWS . ' candidates. Split it and import the parts one after the other.';
            }

            $rows[] = [
                'line' => $i + 1, 'name' => mb_substr($name, 0, 191), 'email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null,
                'bad_email' => $email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null,
                'mobile' => self::mobile($get('mobile')), 'position' => $get('position') ?: null,
                'total_experience' => self::years($get('total_experience')), 'qualification' => $get('qualification') ?: null,
                'current_company' => $get('current_company') ?: null, 'current_designation' => $get('current_designation') ?: null,
                'current_location' => $get('current_location') ?: null, 'current_ctc' => self::money($get('current_ctc')),
                'expected_ctc' => self::money($get('expected_ctc')), 'notice_period_days' => self::days($get('notice_period_days')),
                'skills' => $get('skills') ?: null, 'message' => $get('message') ?: null,
            ];
        }

        return $rows ?: 'The sheet has no candidates.';
    }

    /** @return array{0: ?int, 1: array<string, int>} the header's row index and field => column index */
    private static function header(array $data): array
    {
        $plain = fn ($v) => preg_replace('/[^a-z0-9]/', '', strtolower((string) $v));

        foreach (array_slice($data, 0, 15, true) as $i => $row) {
            $cells = array_map($plain, $row);
            $found = [];

            foreach (self::COLUMNS as $field => $names) {
                foreach ($names as $name) {
                    if (($at = array_search($plain($name), $cells, true)) !== false && !in_array($at, $found, true)) {
                        $found[$field] = $at;
                        break;
                    }
                }
            }

            if ((isset($found['name']) || isset($found['first_name'])) && (isset($found['email']) || isset($found['mobile']))) {
                return [$i, $found];
            }
        }

        return [null, []];
    }

    /** "5 Year(s) 3 Month(s)", "5y_3m", "5.5 yrs", "4", "Fresher" -> years */
    public static function years(?string $text): ?float
    {
        $t = strtolower(trim((string) $text));

        if ($t === '') {
            return null;
        }

        if (str_contains($t, 'fresher')) {
            return 0.0;
        }

        $years = preg_match('/(\d+(?:\.\d+)?)\s*\+?\s*y/', $t, $y) ? (float) $y[1] : null;
        $months = preg_match('/(\d+)\s*m/', $t, $m) ? (int) $m[1] : null;

        if ($years === null && $months === null) {
            return preg_match('/^(\d+(?:\.\d+)?)\+?$/', $t, $n) && (float) $n[1] <= 60 ? round((float) $n[1], 1) : null;
        }

        $total = round(($years ?? 0) + ($months ?? 0) / 12, 1);

        return $total <= 60 ? $total : null;
    }

    /** "6.5 Lacs", "Rs 6,50,000", "1.2 Cr", "6.5" (a bare small number is lakhs, as the boards write it) -> rupees a year */
    public static function money(?string $text): ?float
    {
        $t = strtolower(str_replace(',', '', (string) $text));

        if (!preg_match('/(\d+(?:\.\d+)?)\s*(crores?|cr|lacs?|lakhs?|lpa|l\b|k\b|thousand)?/', $t, $m) || (float) $m[1] <= 0) {
            return null;
        }

        $n = (float) $m[1];
        $unit = $m[2] ?? '';

        // "5 Lacs 50 Thousand"
        $extra = preg_match('/l(?:acs?|akhs?)\s+(\d+)\s*(?:thousand|k\b)/', $t, $x) ? (int) $x[1] * 1000 : 0;

        $value = match (true) {
            str_starts_with($unit, 'cr') => $n * 10000000,
            $unit !== '' && $unit[0] === 'l' => $n * 100000 + $extra,
            $unit === 'k', $unit === 'thousand' => $n * 1000,
            $n < 200 => $n * 100000,
            default => $n,
        };

        return $value < 1000000000 ? round($value) : null;
    }

    /** "Immediate", "15 Days or less", "2 Months", "30" -> days; "Serving notice period" says no number */
    public static function days(?string $text): ?int
    {
        $t = strtolower(trim((string) $text));

        if ($t === '') {
            return null;
        }

        if (preg_match('/(\d+)\s*(d|w|m)/', $t, $m)) {
            return min(365, (int) $m[1] * ['d' => 1, 'w' => 7, 'm' => 30][$m[2]]);
        }

        if (str_contains($t, 'immediate')) {
            return 0;
        }

        return ctype_digit($t) && (int) $t <= 365 ? (int) $t : null;
    }

    /** A number as the portal keeps it: Indian ones as 10 digits, others with the +. A sheet may hold it as 9.19848E+11. */
    public static function mobile(?string $text): ?string
    {
        $t = trim((string) $text);

        if (preg_match('/^\d(\.\d+)?e\+?\d+$/i', $t)) {
            $t = number_format((float) $t, 0, '', '');
        }

        $plus = str_starts_with($t, '+');
        $digits = preg_replace('/\D/', '', $t);

        if (preg_match('/^(?:91|0)?([6-9]\d{9})$/', $digits, $m)) {
            return $m[1];
        }

        return strlen($digits) >= 8 && strlen($digits) <= 15 ? ($plus ? '+' : '') . $digits : null;
    }
}

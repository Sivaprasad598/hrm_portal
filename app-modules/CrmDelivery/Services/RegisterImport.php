<?php

namespace AppModules\CrmDelivery\Services;

use AppModules\Crm\Services\Audit;
use AppModules\Crm\Services\Numbering;
use AppModules\Crm\Support\Options;
use AppModules\Finance\Services\GstInvoice;
use AppModules\Finance\Services\InvoiceKinds;
use AppModules\Finance\Services\Receivables;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * The old project register (the Tekla sheet, ARO-TK26-413 to 486) into the CRM (SRS 6.6). Columns are found by their
 * heading, in any order. A row becomes a project with its delivery record; its change orders come as approved; each invoice
 * number becomes one invoice with a line per project, once its amount and date are known. What the sheet does not have is
 * written on the project ("still to fill in"). Running it again with a fuller sheet fills the gaps and makes nothing twice.
 */
class RegisterImport
{
    /** What Finance and BD fill: heading => field. The first heading of a field is the one in the template. */
    public const HEADINGS = [
        'number' => ['Project number', 'Project no', 'Project No.', 'Arowana project no', 'Project ID', 'Project code'],
        'line' => ['DEPT', 'Department', 'Service line', 'Division'],
        'name' => ['Project name', 'Project'],
        'code' => ['Client code', 'Client'],
        'client' => ['Client name', 'Account', 'Company'],
        'cpm' => ['Client PM', 'Client project manager', 'Client coordinator'],
        'quote' => ['Quote NO', 'Quote number', 'Quotation no'],
        'po' => ['PO Number', 'PO No.', 'PO'],
        'pe' => ['PE', 'Project engineer', 'Engineer'],
        'office' => ['Office location', 'Office'],
        'outsource' => ['Outsource', 'Outsourced', 'Outsourcing'],
        'location' => ['Project location', 'Location', 'Site'],
        'version' => ['Tekla version', 'Software version', 'Version', 'Revit version'],
        'environment' => ['Tekla Environment', 'Environment', 'Standard'],
        'start' => ['Start date', 'Project start date'],
        'scheduled' => ['Scheduled date', 'Scheduled date (approx.)', 'Due date', 'Target date'],
        'delivery' => ['Delivery date', 'Delivered date'],
        'completion' => ['Actual completion', 'Completion date'],
        'status' => ['Status', 'Project status'],
        'progress' => ['Progress %', 'Progress', '% complete'],
        'awarded' => ['Awarded amt', 'Awarded price', 'Awarded amount', 'Amount', 'Project value'],
        'currency' => ['Currency'],
        'invoice' => ['Invoice no', 'Invoice number', 'Invoice', 'Invoices', 'Invoice no.'],
        'invoice_date' => ['Invoice date', 'Invoiced date'],
        'invoice_amount' => ['Invoice amount', 'Invoiced amount', 'Invoice value'],
        'received' => ['Amount received', 'Received amount', 'Payment received', 'Payment status'],
        'received_on' => ['Payment date', 'Received date', 'Amount received date'],
        'utr' => ['UTR', 'Transaction ID', 'Transaction ID / UTR', 'Payment reference'],
        'inr' => ['Received in bank (INR)', 'Amount received to bank (INR)', 'INR received'],
        'remarks' => ['Remarks', 'Remark', 'Notes'],
    ];

    public const STATUS = ['inprogress' => 'in progress', 'in progress' => 'in progress', 'ongoing' => 'in progress', 'completed' => 'finished', 'complete' => 'finished', 'done' => 'finished',
        'hold' => 'on hold', 'on hold' => 'on hold', 'cancel' => 'canceled', 'cancelled' => 'canceled', 'canceled' => 'canceled', 'not started' => 'not started', 'yet to start' => 'not started'];

    // ------------------------------------------------------------------ reading the sheet

    /** @return array{rows: array, skipped: int, problem: ?string, unknown: array} */
    public static function read(string $path): array
    {
        $reader = IOFactory::createReaderForFile($path);
        if (method_exists($reader, 'setReadDataOnly')) {
            $reader->setReadDataOnly(false);   // dates are known by their format
        }
        $book = $reader->load($path);

        foreach ($book->getAllSheets() as $sheet) {
            [$head, $columns, $unknown] = self::headings($sheet);
            if (!$head) {
                continue;
            }

            $rows = [];
            $skipped = 0;
            for ($r = $head + 1; $r <= min($sheet->getHighestDataRow(), $head + 5000); $r++) {
                $cells = [];
                foreach ($columns as $c => $column) {
                    $cell = $sheet->getCell(Coordinate::stringFromColumnIndex($c) . $r);
                    $value = $cell->getCalculatedValue();
                    $isDate = is_numeric($value) && ExcelDate::isDateTime($cell);
                    $cells[$c] = $isDate ? ExcelDate::excelToDateTimeObject($value)->format('Y-m-d') : trim((string) $value);
                }
                $row = self::row($cells, $columns);
                // rows with only a serial number and the division are placeholders (59 - 64)
                if ($row['number'] === '' && $row['name'] === '') {
                    $skipped += array_filter($cells, fn ($v) => $v !== '') ? 1 : 0;

                    continue;
                }
                $rows[] = ['row' => $r] + $row;
            }

            return ['rows' => $rows, 'skipped' => $skipped, 'problem' => $rows ? null : 'The sheet "' . $sheet->getTitle() . '" has headings but no projects.', 'unknown' => $unknown];
        }

        return ['rows' => [], 'skipped' => 0, 'unknown' => [], 'problem' => 'No heading row found. The sheet needs at least the columns "Project number", "Project name" and "Client code".'];
    }

    private static function plain(string $text): string
    {
        return trim((string) preg_replace('/[^a-z0-9%]+/', ' ', mb_strtolower($text)));
    }

    /** @return array{0: int, 1: array, 2: array} the heading row, column => field, headings not used */
    private static function headings($sheet): array
    {
        $known = [];
        foreach (self::HEADINGS as $field => $names) {
            foreach ($names as $n) {
                $known[self::plain($n)] = $field;
            }
        }
        $last = min(Coordinate::columnIndexFromString($sheet->getHighestDataColumn()), 80);

        for ($r = 1; $r <= min(15, $sheet->getHighestDataRow()); $r++) {
            $columns = $unknown = [];
            for ($c = 1; $c <= $last; $c++) {
                $text = trim((string) $sheet->getCell(Coordinate::stringFromColumnIndex($c) . $r)->getCalculatedValue());
                if ($text === '') {
                    continue;
                }
                // the amount columns name their currency: "Awarded Amt (NZD)"
                $currency = preg_match('/\b(INR|USD|EUR|GBP|NZD|AUD)\b/i', $text, $m) ? strtoupper($m[1]) : null;
                $plain = self::plain((string) preg_replace('/\(?\b(INR|USD|EUR|GBP|NZD|AUD)\b\)?/i', ' ', $text));
                $exact = $known[self::plain($text)] ?? null;
                $field = $exact ?: ($known[$plain] ?? (preg_match('/^cor\b.*?(\d+)/', $plain, $m) ? 'cor' . (int) $m[1] : null));
                $field ? $columns[$c] = [$field, $exact ? null : $currency] : $unknown[] = $text;
            }
            $fields = array_column($columns, 0);
            if (in_array('number', $fields, true) && in_array('name', $fields, true) && count(array_unique($fields)) >= 4) {
                return [$r, $columns, array_values(array_diff($unknown, ['SL No', 'SL NO', 'S.No', 'Sl No', 'SNo', 'S No']))];
            }
        }

        return [0, [], []];
    }

    private static function row(array $cells, array $columns): array
    {
        $v = array_fill_keys(array_keys(self::HEADINGS), '');
        $currency = $invoiceCurrency = null;
        $cors = [];
        foreach ($columns as $c => [$field, $label]) {
            $text = $cells[$c];
            if ($text === '') {
                continue;
            }
            if (str_starts_with($field, 'cor') && isset($field[3])) {
                $cors[(int) substr($field, 3)] = self::amount($text)[0];
            } elseif (!isset($v[$field]) || $v[$field] === '') {
                $v[$field] = $text;
                $found = $label ?: (in_array($field, ['awarded', 'invoice_amount'], true) ? self::amount($text)[1] : null);
                $field === 'awarded' && $found ? $currency = $found : null;
                $field === 'invoice_amount' && $found ? $invoiceCurrency = $found : null;
            }
        }

        $perClient = (bool) preg_match('/per\s*client/i', $v['scheduled']);
        $currency = preg_match('/^[A-Z]{3}$/', strtoupper($v['currency'])) ? strtoupper($v['currency']) : ($currency ?? $invoiceCurrency);
        $out = [
            'number' => strtoupper((string) preg_replace('/\s+/', '', $v['number'])), 'name' => mb_substr((string) preg_replace('/\s+/', ' ', $v['name']), 0, 190), 'line' => self::line($v['line'], $v['number']),
            'code' => strtoupper(mb_substr($v['code'], 0, 60)), 'client' => $v['client'], 'cpm' => $v['cpm'], 'quote' => mb_substr($v['quote'], 0, 120), 'po' => mb_substr($v['po'], 0, 120), 'pe' => $v['pe'],
            'office' => $v['office'], 'vendor' => in_array(mb_strtolower($v['outsource']), ['', 'no', 'n', 'na', 'n/a', '-', 'nil'], true) ? null : (in_array(mb_strtolower($v['outsource']), ['yes', 'y'], true) ? 'Vendor not named' : mb_substr($v['outsource'], 0, 191)),
            'location' => mb_substr($v['location'], 0, 191), 'version' => $v['version'], 'environment' => $v['environment'], 'per_client' => $perClient,
            'start' => self::date($v['start']), 'scheduled' => $perClient ? null : self::date($v['scheduled']), 'delivery' => self::date($v['delivery']), 'completion' => self::date($v['completion']),
            'status' => self::STATUS[self::plain($v['status'])] ?? null, 'status_text' => $v['status'], 'progress' => is_numeric(rtrim($v['progress'], '% ')) ? (float) rtrim($v['progress'], '% ') : null,
            'awarded' => self::amount($v['awarded'])[0], 'currency' => $currency, 'cors' => array_filter($cors, fn ($a) => $a !== null && $a != 0), 'remarks' => mb_substr($v['remarks'], 0, 2000), 'invoices' => [],
        ];
        if ($out['progress'] !== null && $out['progress'] <= 1 && str_contains((string) $v['progress'], '.')) {
            $out['progress'] *= 100;   // a percentage cell reads 0.65
        }

        // "ACPL-SUK26-0089 and ACPL-SUK26-0178" in one cell: each its own invoice
        $numbers = array_values(array_filter(array_map('trim', preg_split('/[\r\n,;&]+|\s+and\s+/i', $v['invoice']) ?: [])));
        $split = fn ($text) => array_values(array_filter(array_map('trim', preg_split('/[\r\n;]+|\s+and\s+|\s&\s/i', (string) $text) ?: []), fn ($x) => $x !== ''));
        $parts = [];
        foreach (['invoice_date', 'invoice_amount', 'received', 'received_on', 'utr', 'inr'] as $f) {
            $parts[$f] = $split($v[$f]);
        }
        foreach ($numbers as $i => $n) {
            // one value for several invoices says nothing about each (except the date)
            $one = fn ($f, $shared = false) => count($parts[$f]) === count($numbers) ? $parts[$f][$i] : ($shared && count($parts[$f]) === 1 ? $parts[$f][0] : '');
            $received = $one('received');
            $out['invoices'][] = ['number' => strtoupper((string) preg_replace('/\s+/', '', $n)), 'date' => self::date($one('invoice_date', true)), 'amount' => self::amount($one('invoice_amount'))[0],
                'currency' => $invoiceCurrency ?? $currency, 'received' => self::amount($received)[0], 'paid' => (bool) preg_match('/^(paid|received|full|yes)/i', $received), 'received_on' => self::date($one('received_on', true)),
                'utr' => mb_substr($one('utr'), 0, 100), 'inr' => self::amount($one('inr'))[0]];
        }

        return $out;
    }

    private static function line(string $text, string $number): ?string
    {
        $t = mb_strtolower($text . ' ' . $number);

        return match (true) {
            str_contains($t, 'tekla') || str_contains($t, '-tk') => 'tekla', str_contains($t, 'revit') || str_contains($t, 'bim') || str_contains($t, '-rv') => 'revit',
            str_contains($t, 'gis') || str_contains($t, '-gs') => 'gis', default => null,
        };
    }

    /** "NZD 1,250.50" -> [1250.5, 'NZD'] */
    private static function amount(string $text): array
    {
        $currency = preg_match('/\b(INR|USD|EUR|GBP|NZD|AUD)\b/i', $text, $m) ? strtoupper($m[1]) : (str_contains($text, '€') ? 'EUR' : (str_contains($text, '£') ? 'GBP' : (str_contains($text, '₹') ? 'INR' : null)));
        $n = preg_replace('/[^0-9.\-]/', '', str_replace(',', '', $text));

        return [is_numeric($n) ? round((float) $n, 2) : null, $currency];
    }

    /** 14.05.2026, 14-05-2026, 14/05/26, 2026-05-14 */
    public static function date(string $text): ?string
    {
        $text = trim($text);
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $text, $m)) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]) : null;
        }
        if (preg_match('#^(\d{1,2})[./\-\s](\d{1,2})[./\-\s](\d{2,4})#', $text, $m)) {
            $y = (int) $m[3] < 100 ? 2000 + (int) $m[3] : (int) $m[3];

            return checkdate((int) $m[2], (int) $m[1], $y) ? sprintf('%04d-%02d-%02d', $y, $m[2], $m[1]) : null;
        }

        return null;
    }

    // ------------------------------------------------------------------ what it would do

    /** Adds to each row: the account, engineer and project found, and what is missing. */
    public static function check(array $rows): array
    {
        $accounts = DB::table('client_details')->where('company_id', company()->id)->get(['user_id', 'client_code', 'company_name']);
        $codes = $accounts->filter(fn ($a) => $a->client_code)->keyBy(fn ($a) => strtoupper((string) $a->client_code));
        $names = $accounts->filter(fn ($a) => $a->company_name)->keyBy(fn ($a) => self::plain((string) $a->company_name));
        $staff = DB::table('users as u')->join('employee_details as e', 'e.user_id', '=', 'u.id')->where('u.company_id', company()->id)->get(['u.id', 'u.name'])->keyBy(fn ($u) => self::plain($u->name));
        $existing = DB::table('projects')->where('company_id', company()->id)->whereNull('deleted_at')->whereIn('project_short_code', array_filter(array_column($rows, 'number')) ?: ['-'])->pluck('id', 'project_short_code');
        $seen = [];

        foreach ($rows as &$r) {
            $a = $codes[$r['code']] ?? $names[self::plain($r['client'] ?: $r['code'])] ?? null;
            $r['client_id'] = $a ? (int) $a->user_id : null;
            $r['client_found'] = $a ? $a->company_name : null;
            $pe = self::plain($r['pe']);
            $r['pe_id'] = $pe === '' ? null : ((int) ($staff[$pe]->id ?? $staff->first(fn ($u, $n) => str_starts_with($n, $pe . ' ') || str_ends_with($n, ' ' . $pe))->id ?? 0) ?: null);
            $r['project_id'] = isset($existing[$r['number']]) ? (int) $existing[$r['number']] : null;
            $r['errors'] = array_values(array_filter([
                $r['number'] === '' ? 'no project number' : (isset($seen[$r['number']]) ? 'the number is on row ' . $seen[$r['number']] . ' too' : null),
                $r['name'] === '' ? 'no project name' : null,
                $r['code'] === '' && $r['client'] === '' ? 'no client' : null,
                $r['status_text'] !== '' && !$r['status'] ? 'status "' . $r['status_text'] . '" is not known' : null,
            ]));
            $seen[$r['number']] ??= $r['row'];
            $r['missing'] = self::missing($r);
        }

        return $rows;
    }

    private static function missing(array $r): array
    {
        $done = ($r['status'] ?? null) === 'finished';
        $m = array_filter([
            $r['quote'] === '' ? 'quote no.' : null, $r['po'] === '' ? 'PO number' : null, $r['awarded'] === null ? 'awarded amount' : null,
            !$r['pe_id'] ? 'project engineer' : null, !$r['start'] ? 'start date' : null, !$r['scheduled'] && !$r['per_client'] ? 'scheduled date' : null,
            $done && !$r['delivery'] ? 'delivery date' : null, $done && !$r['completion'] ? 'completion date' : null,
        ]);
        foreach ($r['invoices'] as $i) {
            $left = array_filter([$i['amount'] === null ? 'amount' : null, !$i['date'] ? 'date' : null, ($i['paid'] || $i['received']) && $i['utr'] === '' ? 'UTR' : null]);
            if ($left) {
                $m[] = 'invoice ' . $i['number'] . ' (' . implode(', ', $left) . ')';
            }
        }

        return array_values($m);
    }

    // ------------------------------------------------------------------ doing it

    /** @return array the reconciliation report */
    public static function run(array $rows, bool $makeAccounts): array
    {
        $rows = self::check($rows);
        $new = $filled = 0;
        $left = $accountsMade = [];

        DB::transaction(function () use (&$rows, $makeAccounts, &$new, &$filled, &$left, &$accountsMade) {
            foreach ($rows as &$r) {
                if ($r['errors']) {
                    $left[] = ['row' => $r['row'], 'project' => $r['number'] ?: $r['name'], 'why' => implode(', ', $r['errors'])];

                    continue;
                }
                $key = $r['code'] ?: strtoupper($r['client']);
                if (!$r['client_id'] && isset($accountsMade[$key])) {
                    $r['client_id'] = $accountsMade[$key];
                }
                if (!$r['client_id'] && $makeAccounts) {
                    $r['client_id'] = $accountsMade[$key] = self::account($r);
                }
                if (!$r['client_id']) {
                    $left[] = ['row' => $r['row'], 'project' => $r['number'], 'why' => 'no account for client ' . $key];

                    continue;
                }
                $r['project_id'] ? $filled++ : $new++;
                $r['project_id'] = self::project($r);
                self::changeOrders($r);
            }
            unset($r);
            self::series($rows);
        });

        $waiting = self::invoices(array_filter($rows, fn ($r) => !empty($r['project_id']) && !$r['errors'] && $r['client_id']));

        return self::report($rows) + ['new' => $new, 'filled' => $filled, 'left' => $left, 'accounts' => count($accountsMade), 'waiting' => $waiting, 'at' => now()->toDateTimeString()];
    }

    /** An account for a client code that is not there yet. */
    private static function account(array $r): int
    {
        $overseas = $r['currency'] && $r['currency'] !== 'INR';
        $name = $r['client'] ?: $r['code'];
        $user = \App\Models\User::create(['name' => $name, 'email' => null, 'password' => bcrypt(Str::random(32)), 'locale' => 'en', 'email_notifications' => 0, 'login' => 'disable']);
        $user->clientDetails()->create(['company_name' => $name]);
        DB::table('client_details')->where('user_id', $user->id)->update(['client_code' => mb_substr((string) preg_replace('/[^A-Z0-9]/', '', strtoupper($r['code'] ?: $name)), 0, 12), 'account_owner_id' => user()->id,
            'default_currency' => $r['currency'] ?: 'INR', 'lifecycle_status' => 'active', 'customer_since' => $r['start'] ?: now()->toDateString()] + ($overseas ? ['gst_registration_type' => 'overseas'] : []));
        $role = \App\Models\Role::where('name', 'client')->first(['id']);
        $user->attachRole($role->id);
        if (method_exists($user, 'assignUserRolePermission')) {
            $user->assignUserRolePermission($role->id);
        }
        Audit::event('account', (int) $user->id, 'created', 'From the old project register');

        return (int) $user->id;
    }

    private static function project(array $r): int
    {
        $currency = $r['currency'] ?: 'INR';
        $currencyId = DB::table('currencies')->where('company_id', company()->id)->where('currency_code', $currency)->value('id');
        $status = $r['status'] ?? 'in progress';
        $option = fn ($list, $text) => $text === '' ? null : (collect(Options::pairs($list))->search(fn ($label) => self::plain($label) === self::plain($text) || str_ends_with(self::plain($label), ' ' . self::plain($text))) ?: mb_substr($text, 0, 60));
        $details = [
            'service_line' => $r['line'], 'pe_id' => $r['pe_id'], 'location' => $r['location'] ?: null, 'awarded_amount' => $r['awarded'], 'currency' => $currency,
            'exchange_rate' => $currency === 'INR' ? null : (self::rate($currency) ?: null), 'software_version' => $option('software_version', $r['version']), 'environment' => $option('environment_standard', $r['environment']),
            'office' => $option('office_location', $r['office']), 'vendor' => $r['vendor'], 'quote_ref' => $r['quote'] ?: null, 'po_ref' => $r['po'] ?: null,
            'delivery_date' => $r['delivery'], 'completion_date' => $r['completion'], 'remarks' => $r['remarks'] ?: null,
        ];
        $details = array_filter($details, fn ($v) => $v !== null && $v !== '');   // an empty cell never clears what is there
        $toComplete = mb_substr(implode(', ', $r['missing']), 0, 255) ?: null;

        if ($id = $r['project_id']) {
            $now = DB::table('crm_project_details')->where('project_id', $id)->first();
            if ($now && ($now->po_id || $now->opportunity_id)) {
                return $id;   // made in the CRM: the old sheet changes nothing on it
            }
            $set = $details + ['to_complete' => $toComplete, 'updated_at' => now()] + ($r['vendor'] ? ['outsourced' => 1] : []);
            $now ? DB::table('crm_project_details')->where('project_id', $id)->update($set)
                : DB::table('crm_project_details')->insert($set + ['company_id' => company()->id, 'project_id' => $id, 'priority' => 'medium', 'handoff_status' => 'accepted', 'per_client' => (int) $r['per_client'], 'created_at' => now()]);
            DB::table('projects')->where('id', $id)->update(array_filter(['start_date' => $r['start'], 'deadline' => $r['scheduled'], 'project_budget' => $r['awarded'],
                'project_admin' => $r['pe_id'], 'client_id' => $r['client_id']], fn ($v) => $v !== null) + ['updated_at' => now()]);
            Audit::event('project', $id, 'Updated from the old register', 'Row ' . $r['row']);

            return $id;
        }

        $progress = $r['progress'] ?? ($status === 'finished' ? 100 : 0);
        $id = (int) DB::table('projects')->insertGetId([
            'company_id' => company()->id, 'project_name' => $r['name'], 'project_short_code' => $r['number'], 'project_admin' => $r['pe_id'], 'start_date' => $r['start'] ?: now()->toDateString(), 'deadline' => $r['scheduled'],
            'client_id' => $r['client_id'], 'completion_percent' => (int) max(0, min(100, $progress)), 'calculate_task_progress' => 'manual', 'project_budget' => $r['awarded'], 'currency_id' => $currencyId ?: company()->currency_id,
            'status' => $status, 'public' => 0, 'added_by' => user()->id, 'last_updated_by' => user()->id, 'hash' => md5(microtime() . $r['number']), 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($r['pe_id']) {
            DB::table('project_members')->insert(['user_id' => $r['pe_id'], 'project_id' => $id, 'hourly_rate' => 0, 'added_by' => user()->id, 'last_updated_by' => user()->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('crm_project_details')->insert($details + ['company_id' => company()->id, 'project_id' => $id, 'priority' => 'medium', 'handoff_status' => 'accepted', 'per_client' => (int) $r['per_client'],
            'outsourced' => $r['vendor'] ? 1 : 0, 'actual_start' => $status === 'not started' ? null : $r['start'], 'sub_status' => $status === 'finished' ? 'ifc_final' : null,
            'hold_reason' => $status === 'on hold' ? 'On hold in the old register' : null, 'cancel_reason' => $status === 'canceled' ? 'Cancelled in the old register' : null,
            'to_complete' => $toComplete, 'created_at' => now(), 'updated_at' => now()]);
        Audit::event('project', $id, 'From the old register', $r['number'] . ' · row ' . $r['row']);

        return $id;
    }

    private static function changeOrders(array $r): void
    {
        foreach ($r['cors'] as $seq => $amount) {
            DB::table('crm_change_orders')->insertOrIgnore(['company_id' => company()->id, 'project_id' => $r['project_id'], 'seq' => $seq, 'number' => $r['number'] . '-COR-' . str_pad((string) $seq, 2, '0', STR_PAD_LEFT),
                'change_type' => 'cost', 'description' => 'From the old project register', 'requested_date' => $r['start'] ?: now()->toDateString(), 'amount' => $amount, 'currency' => $r['currency'] ?: 'INR',
                'status' => 'approved', 'created_by' => user()->id, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** The next project number carries on after the highest one in the sheet. */
    private static function series(array $rows): void
    {
        $top = [];
        foreach ($rows as $r) {
            if (preg_match('/^ARO-([A-Z]{2})(\d{2})-(\d+)$/', $r['number'], $m)) {
                $top[$m[1] . '|' . $m[2]] = max($top[$m[1] . '|' . $m[2]] ?? 0, (int) $m[3]);
            }
        }
        foreach ($top as $key => $n) {
            [$line, $yy] = explode('|', $key);
            try {
                Numbering::startAt('project', $n + 1, Carbon::create(2000 + (int) $yy, 6, 1), $line);
            } catch (\InvalidArgumentException) {
                // the series is further on already
            }
        }
    }

    private static function rate(string $currency): float
    {
        return $currency === 'INR' ? 1.0 : (class_exists(\AppModules\CrmEngage\Services\Targets::class) ? (float) \AppModules\CrmEngage\Services\Targets::rate($currency) : 0.0);
    }

    /** One invoice per number, a line per project. @return array<int, array> the ones that wait, and for what */
    private static function invoices(array $rows): array
    {
        $by = [];
        foreach ($rows as $r) {
            foreach ($r['invoices'] as $i) {
                $by[$i['number']][] = ['project' => $r] + $i;
            }
        }
        $waiting = [];

        foreach ($by as $number => $lines) {
            if (DB::table('invoices')->where('company_id', company()->id)->where(fn ($q) => $q->where('invoice_number', $number)->orWhere('custom_invoice_number', $number))->exists()) {
                continue;
            }
            $currency = $lines[0]['currency'] ?: 'INR';
            $date = collect($lines)->pluck('date')->filter()->first();
            $clients = collect($lines)->pluck('project.client_id')->unique();
            $rate = self::rate($currency);
            $why = array_filter([
                collect($lines)->contains(fn ($l) => $l['amount'] === null || $l['amount'] <= 0) ? 'the amount for ' . collect($lines)->filter(fn ($l) => !$l['amount'])->pluck('project.number')->implode(', ') : null,
                !$date ? 'the invoice date' : null, $clients->count() > 1 ? 'one client (its projects have ' . $clients->count() . ')' : null,
                collect($lines)->pluck('currency')->unique()->count() > 1 ? 'one currency' : null, $rate <= 0 ? 'the rate of ' . $currency . ' (Sales → Dashboard → Targets)' : null,
            ]);
            if ($why) {
                $waiting[] = ['number' => $number, 'projects' => collect($lines)->pluck('project.number')->implode(', '), 'why' => implode('; ', $why)];

                continue;
            }
            DB::transaction(fn () => self::invoice($number, $lines, $currency, $rate, $date, (int) $clients->first()));
        }

        return $waiting;
    }

    private static function invoice(string $number, array $lines, string $currency, float $rate, string $date, int $clientId): void
    {
        $s = GstInvoice::settings();
        $client = DB::table('users as u')->leftJoin('client_details as cd', 'cd.user_id', '=', 'u.id')->where('u.id', $clientId)->first(['u.name', 'u.email', 'cd.company_name', 'cd.address', 'cd.gst_number', 'cd.state_code', 'cd.gst_registration_type']);
        $export = $currency !== 'INR' || $client->gst_registration_type === 'overseas';
        $due = Carbon::parse($date)->addDays($s->due_after)->toDateString();
        $c = GstInvoice::compute(['v' => 2, 'title' => 'Tax Invoice', 'invoice_kind' => $export ? 'export_lut' : 'domestic', 'currency' => $currency, 'exchange_rate' => $rate, 'lut' => $s->lut,
            'place_of_supply' => $export ? '96' : ($client->state_code ?: $s->state_code), 'client_name' => $client->company_name ?: $client->name, 'client_address' => (string) $client->address,
            'client_gstin' => $export ? '' : (string) $client->gst_number, 'client_email' => (string) $client->email, 'bank' => $export && $s->bank_foreign ? $s->bank_foreign : $s->bank, 'signatory' => $s->signatory,
            'terms' => $s->terms, 'notes' => 'From the old project register', 'issue_date' => $date, 'due_date' => $due,
            'lines' => array_map(fn ($l) => ['name' => $l['project']['name'], 'description' => $l['project']['number'], 'hsn' => \AppModules\Crm\Support\TaxCodes::sacOfProject((int) $l['project']['project_id']), 'unit' => 'Job', 'qty' => 1, 'rate' => $l['amount'], 'gst' => 18,
                'project_id' => $l['project']['project_id']], $lines)], $s);
        $first = (int) $lines[0]['project']['project_id'];
        InvoiceKinds::tidy($c, (int) company()->id, $first);
        $seq = preg_match('#^' . preg_quote($s->prefix, '#') . '/' . GstInvoice::financialYear(Carbon::parse($date)) . '/0*(\d+)$#', $number, $m) ? $m[1] : null;

        $id = DB::table('invoices')->insertGetId([
            'company_id' => company()->id, 'project_id' => $first, 'client_id' => $clientId, 'issue_date' => $date, 'due_date' => $due, 'sub_total' => $c['sub_total'], 'total' => $c['total'], 'due_amount' => $c['total'],
            'calculate_tax' => 'after_discount', 'note' => $c['notes'], 'send_status' => 0, 'place_of_supply' => $c['place_of_supply'], 'supply_type' => $c['supply_type'],
            'cgst' => $c['cgst'], 'sgst' => $c['sgst'], 'igst' => $c['igst'], 'details' => json_encode(array_diff_key($c, array_flip(['lines', 'summary'])), JSON_UNESCAPED_UNICODE),
            'status' => 'unpaid', 'invoice_number' => $number, 'custom_invoice_number' => $number, 'original_invoice_number' => $seq, 'financial_year' => GstInvoice::financialYear(Carbon::parse($date)), 'issued_at' => now(),
            'hash' => md5(microtime() . $number), 'added_by' => user()->id, 'created_by' => user()->id, 'last_updated_by' => user()->id, 'created_at' => now(), 'updated_at' => now(),
        ] + InvoiceKinds::columns($c, (int) company()->id));

        foreach ($c['lines'] as $n => $l) {
            DB::table('invoice_items')->insert(['invoice_id' => $id, 'item_name' => $l['name'], 'item_summary' => $l['description'] ?: null, 'type' => 'item', 'quantity' => $l['qty'], 'unit_price' => $l['rate'],
                'amount' => $l['taxable'], 'hsn_sac_code' => $l['hsn'], 'gst_rate' => $l['gst'], 'tax_amount' => $l['tax'], 'unit_label' => $l['unit'], 'field_order' => $n + 1, 'created_at' => now(), 'updated_at' => now()]
                + InvoiceKinds::lineColumns($l));
        }

        // a receipt only with its UTR: one for each reference in the sheet
        $receipts = collect($lines)->filter(fn ($l) => $l['utr'] !== '' && ($l['received'] || $l['paid']) && $l['received_on'])->groupBy('utr');
        foreach ($receipts as $utr => $group) {
            if (DB::table('payments')->where('company_id', company()->id)->where('reference', $utr)->exists()) {
                continue;
            }
            $amount = round($group->sum(fn ($l) => $l['received'] ?: $l['amount'] * ($c['sub_total'] > 0 ? $c['total'] / $c['sub_total'] : 1)), 2);
            $inr = round((float) $group->sum('inr'), 2) ?: ($currency === 'INR' ? null : round($amount * $rate, 2));
            [$receipt, $seqNo, $fy] = Receivables::nextNumber('receipt', Carbon::parse($group[0]['received_on']));
            DB::table('payments')->insert(['company_id' => company()->id, 'project_id' => $first, 'invoice_id' => $id, 'client_id' => $clientId, 'amount' => $amount, 'tds_amount' => 0, 'bank_charges' => 0,
                'currency_id' => DB::table('invoices')->where('id', $id)->value('currency_id') ?: company()->currency_id, 'default_currency_id' => company()->currency_id,
                'exchange_rate' => $currency === 'INR' ? 1 : round($inr / max(0.01, $amount), 6), 'inr_received' => $currency === 'INR' ? null : $inr, 'gateway' => 'Offline', 'status' => 'complete',
                'paid_on' => $group[0]['received_on'] . ' 12:00:00', 'mode' => $currency === 'INR' ? 'bank' : 'swift', 'reference' => $utr, 'transaction_id' => $utr, 'remarks' => 'From the old project register',
                'receipt_number' => $receipt, 'receipt_seq' => $seqNo, 'financial_year' => $fy, 'added_by' => user()->id, 'last_updated_by' => user()->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        \AppModules\Finance\Services\InvoiceTrail::changed((int) $id, null, 'invoice_imported');
        Receivables::settle((int) $id);
    }

    /** Sheet against system, per client: projects, invoices, awarded totals (SRS 6.6 step 6). */
    private static function report(array $rows): array
    {
        $projects = DB::table('projects as p')->join('crm_project_details as d', 'd.project_id', '=', 'p.id')->where('p.company_id', company()->id)->whereNull('p.deleted_at')
            ->whereIn('p.project_short_code', array_column($rows, 'number') ?: ['-'])->get(['p.project_short_code', 'd.awarded_amount'])->keyBy('project_short_code');
        $numbers = collect($rows)->flatMap(fn ($r) => array_column($r['invoices'], 'number'))->unique()->values();
        $there = DB::table('invoices')->where('company_id', company()->id)->whereIn('invoice_number', $numbers->all() ?: ['-'])->pluck('sub_total', 'invoice_number');
        $out = [];

        foreach (collect($rows)->groupBy(fn ($r) => ($r['code'] ?: $r['client'] ?: '--') . '|' . ($r['currency'] ?: 'INR')) as $key => $g) {
            [$client, $currency] = explode('|', $key);
            $own = $g->flatMap(fn ($r) => array_column($r['invoices'], 'number'))->unique();
            $out[] = ['client' => $client, 'currency' => $currency, 'projects' => $g->count(), 'projects_in' => $g->filter(fn ($r) => isset($projects[$r['number']]))->count(),
                'invoices' => $own->count(), 'invoices_in' => $own->filter(fn ($n) => isset($there[$n]))->count(),
                'awarded' => round((float) $g->sum('awarded'), 2), 'awarded_in' => round((float) $g->sum(fn ($r) => (float) ($projects[$r['number']]->awarded_amount ?? 0)), 2),
                'invoiced' => round((float) $g->flatMap(fn ($r) => array_column($r['invoices'], 'amount'))->sum(), 2), 'invoiced_in' => round((float) $own->sum(fn ($n) => (float) ($there[$n] ?? 0)), 2)];
        }

        return ['clients' => $out, 'totals' => ['projects' => count($rows), 'projects_in' => $projects->count(), 'invoices' => $numbers->count(), 'invoices_in' => $there->count()]];
    }
}

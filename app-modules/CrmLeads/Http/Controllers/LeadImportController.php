<?php

namespace AppModules\CrmLeads\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Http\Controllers\CrmBaseController;
use AppModules\Crm\Support\Options;
use AppModules\CrmLeads\Services\Duplicates;
use AppModules\CrmLeads\Services\LeadAccess;
use AppModules\CrmLeads\Services\Leads;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Sales -> Leads -> Import: the template, a preview (each row checked like the form, duplicates shown), then import
 * of the good rows. A row whose email is already on file is skipped; a lookalike company / phone is imported flagged.
 */
class LeadImportController extends CrmBaseController
{
    public const COLUMNS = ['Company*', 'First name', 'Last name*', 'Title', 'Email', 'Phone', 'Service line*', 'Source*', 'Owner email',
        'Estimated value', 'Currency', 'Budget status', 'Next action', 'Next action date', 'Notes'];

    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'Import leads';

        $this->middleware(function ($request, $next) {
            abort_403(!LeadAccess::canAdd());

            return $next($request);
        });
    }

    public function form()
    {
        return $this->panel('crmleads::leads.import', 'Import leads');
    }

    public function template()
    {
        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $s = $book->getActiveSheet()->setTitle('Leads');
        $s->fromArray(self::COLUMNS, null, 'A1');
        $s->getStyle('A1:O1')->getFont()->setBold(true);
        $s->fromArray(['Ironline Engineering Ltd', 'Rahul', 'Sharma', 'Project Manager', 'rahul@example.com', '+91 98480 00000', 'Tekla', 'Referral (client)',
            user()->email, 250000, 'INR', 'Estimated', 'Intro call', now()->addDays(2)->format('d-m-Y'), 'Bus duct supports, 40 t'], null, 'A2');

        $help = $book->createSheet()->setTitle('How to fill');
        $help->fromArray([
            ['Column', 'What to put'],
            ['Company*, Last name*, Service line*, Source*', 'Required.'],
            ['Email / Phone', 'At least one. An email already on a lead, client or contact is skipped.'],
            ['Service line', implode(', ', array_merge(array_values(Options::pairs('service_line')), ['Multiple']))],
            ['Source', implode(', ', array_values(Options::pairs('lead_source')))],
            ['Owner email', 'The owner\'s login email. Empty = you.'],
            ['Currency', implode(', ', array_keys(Options::pairs('currency')))],
            ['Budget status', implode(', ', array_values(Options::pairs('budget_status')))],
            ['Next action date', 'DD-MM-YYYY, today or later. Empty = tomorrow with "Review imported lead".'],
        ], null, 'A1');
        $help->getColumnDimension('A')->setWidth(42);
        $help->getColumnDimension('B')->setWidth(110);

        foreach (range('A', 'O') as $c) {
            $s->getColumnDimension($c)->setAutoSize(true);
        }

        return response()->streamDownload(fn () => (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save('php://output'),
            'Leads import template.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function preview(Request $request)
    {
        $file = $request->file('sheet');

        if (!$file || !in_array(strtolower($file->getClientOriginalExtension()), ['xlsx', 'xls', 'csv'], true) || $file->getSize() > 5 * 1048576) {
            return $this->fieldErrors(['sheet' => 'Choose the filled template (.xlsx, .xls or .csv, up to 5 MB).']);
        }

        $token = Str::random(32);
        \AppModules\Crm\Services\Files::disk()->putFileAs('crm/imports', $file, $token . '.' . strtolower($file->getClientOriginalExtension()));   // private (storage/app)
        $rows = $this->rows($token);

        if (is_string($rows)) {
            return $this->fieldErrors(['sheet' => $rows]);
        }

        return Reply::dataOnly(['status' => 'success', 'token' => $token,
            'html' => view('crmleads::leads.import-preview', ['rows' => $rows])->render(),
            'good' => count(array_filter($rows, fn ($r) => !$r['errors']))]);
    }

    public function run(Request $request)
    {
        $token = preg_replace('/[^A-Za-z0-9]/', '', (string) $request->token);
        $rows = $this->rows($token);

        if (is_string($rows)) {
            return Reply::error($rows);
        }

        $made = 0;
        $flagged = 0;

        foreach ($rows as $r) {
            if ($r['errors']) {
                continue;
            }

            $note = $r['warnings'] ? 'Imported: ' . implode(' ', $r['warnings']) : null;
            Leads::save(null, $r['values'], [], $r['account'], $note);
            $made++;
            $flagged += $note ? 1 : 0;
        }

        foreach (\AppModules\Crm\Services\Files::disk()->files('crm/imports') as $f) {
            if (str_starts_with(basename($f), $token . '.')) {
                \AppModules\Crm\Services\Files::disk()->delete($f);
            }
        }

        return Reply::successWithData($made . ' lead(s) imported' . ($flagged ? ", $flagged flagged as possible duplicates" : '') . '.',
            ['redirectUrl' => route('crm.leads.index')]);
    }

    /** Read and check the stored sheet. @return array|string rows, or what is wrong with the file */
    protected function rows(string $token)
    {
        $path = collect(\AppModules\Crm\Services\Files::disk()->files('crm/imports'))->first(fn ($f) => $token !== '' && str_starts_with(basename($f), $token . '.'));

        if (!$path) {
            return 'The uploaded sheet was not found; upload it again.';
        }

        try {
            $data = \PhpOffice\PhpSpreadsheet\IOFactory::load(\AppModules\Crm\Services\Files::disk()->path($path))->getSheet(0)->toArray(null, true, false, false);
        } catch (\Throwable $e) {
            return 'The file could not be read as a spreadsheet.';
        }

        $head = array_map(fn ($h) => mb_strtolower(trim(str_replace('*', '', (string) $h))), array_shift($data) ?: []);
        $col = fn ($name) => array_search(mb_strtolower($name), $head, true);

        if ($col('company') === false || $col('last name') === false || $col('service line') === false || $col('source') === false) {
            return 'This is not the leads template: Company, Last name, Service line and Source columns are needed. Download the template.';
        }

        $lines = array_change_key_case(array_flip(array_map('mb_strtolower', Leads::lines())), CASE_LOWER);
        $sources = array_flip(array_map('mb_strtolower', Options::pairs('lead_source')));
        $budgets = array_flip(array_map('mb_strtolower', Options::pairs('budget_status')));
        $users = DB::table('users')->where('company_id', company()->id)->where('status', 'active')->pluck('id', 'email')->mapWithKeys(fn ($id, $e) => [mb_strtolower((string) $e) => $id]);
        $out = [];
        $seen = [];

        foreach ($data as $i => $row) {
            $get = fn ($name) => ($c = $col($name)) === false ? null : trim((string) ($row[$c] ?? ''));

            if (!array_filter($row, fn ($x) => trim((string) $x) !== '')) {
                continue;
            }

            $date = $get('next action date');
            $parsed = null;

            if ($date !== '' && $date !== null) {
                $parsed = is_numeric($date) ? \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $date)->format('Y-m-d')
                    : (preg_match('/^\d{1,2}[-\/.]\d{1,2}[-\/.]\d{4}$/', $date) ? \Carbon\Carbon::createFromFormat('d-m-Y', str_replace(['/', '.'], '-', $date))->toDateString() : $date);
            }

            $in = [
                'company_name' => $get('company'), 'first_name' => $get('first name'), 'last_name' => $get('last name'), 'title' => $get('title'),
                'email' => $get('email'), 'mobile' => $get('phone'),
                'service_line' => $lines[mb_strtolower((string) $get('service line'))] ?? '__bad',
                'source' => $sources[mb_strtolower((string) $get('source'))] ?? ($get('source') ? '__bad' : ''),
                'owner_id' => $get('owner email') ? ($users[mb_strtolower($get('owner email'))] ?? -1) : user()->id,
                'estimated_value' => $get('estimated value'), 'currency' => strtoupper((string) $get('currency')),
                'budget_status' => $budgets[mb_strtolower((string) $get('budget status'))] ?? null,
                'next_action' => $get('next action') ?: 'Review imported lead',
                'next_action_date' => $parsed ?: now(company()->timezone)->addDay()->toDateString(),
                'description' => $get('notes'),
            ];
            [$v, $errors] = Leads::validate($in);

            if ($in['service_line'] === '__bad') { $errors['service_line'] = 'Service line not in the list'; }
            if ($in['source'] === '__bad') { $errors['source'] = 'Source not in the list'; }
            if ($in['owner_id'] === -1) { $errors['owner_id'] = 'Owner email is not an active user'; }

            $key = mb_strtolower((string) $v['email']);

            if ($key !== '' && isset($seen[$key])) {
                $errors['email'] = 'Same email as row ' . $seen[$key];
            }

            $seen[$key] = $i + 2;
            $dup = $errors ? ['block' => null, 'warnings' => [], 'account' => null] : Duplicates::check($v);

            if ($dup['block']) {
                $errors['email'] = $dup['block'];
            }

            $out[] = ['line' => $i + 2, 'values' => $v, 'errors' => array_values($errors), 'warnings' => $dup['warnings'],
                'account' => $dup['account']->user_id ?? null, 'account_name' => $dup['account']->company_name ?? null];
        }

        return $out ?: 'The sheet has no lead rows.';
    }
}

<?php

namespace AppModules\CrmTenders\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Http\Controllers\CrmBaseController;
use AppModules\Crm\Support\Options;
use AppModules\CrmTenders\Services\TenderAccess;
use AppModules\CrmTenders\Services\Tenders;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sales -> Tenders -> Import (SRS 3.11 bulk load): the template, a preview (each row checked like the form, duplicates
 * shown: same reference number or same title and authority, in the sheet or on file), then import of the good rows.
 * The uploaded sheet is kept in storage/app/crm-imports (not public) until imported.
 */
class TenderImportController extends CrmBaseController
{
    public const COLUMNS = ['Title*', 'Type', 'Account (Client Code)', 'Tendering authority', 'Reference no.', 'Portal URL', 'Service line',
        'Publication date', 'Submission deadline*', 'Estimated value', 'Currency', 'Tender fee', 'EMD amount', 'EMD exempt (Y/N)', 'EMD exemption details',
        'Bid owner email', 'Next action', 'Next action date', 'Notes'];

    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'Import tenders';

        $this->middleware(function ($request, $next) {
            abort_403(!TenderAccess::canAdd());

            return $next($request);
        });
    }

    public function form()
    {
        return $this->panel('crmtenders::tenders.import', 'Import tenders');
    }

    public function template()
    {
        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $s = $book->getActiveSheet()->setTitle('Tenders');
        $s->fromArray(self::COLUMNS, null, 'A1');
        $s->getStyle('A1:S1')->getFont()->setBold(true);
        $s->fromArray(['GIS mapping of water supply network, Phase II', 'Government', '', 'Greater Visakhapatnam Municipal Corporation', 'GVMC/ENG/2026/118',
            'https://tender.apeprocurement.gov.in', 'GIS', now()->format('d-m-Y'), now()->addDays(14)->format('d-m-Y') . ' 15:00', 4500000, 'INR', 5900, 90000, 'N', '',
            user()->email, 'Download the tender documents', now()->addDays(1)->format('d-m-Y'), 'Pre-bid on the portal'], null, 'A2');

        $help = $book->createSheet()->setTitle('How to fill');
        $help->fromArray([
            ['Column', 'What to put'],
            ['Title*, Submission deadline*', 'Required. Deadline as DD-MM-YYYY HH:MM (time optional, 17:00 if left out); it must still be ahead.'],
            ['Account (Client Code) / Tendering authority', 'At least one. The Client Code links an existing account.'],
            ['Type', 'Government or Private (empty = Government).'],
            ['Service line', implode(', ', array_values(Options::pairs('service_line')))],
            ['Currency', implode(', ', array_keys(Options::pairs('currency')))],
            ['EMD exempt (Y/N)', 'Y needs the exemption details.'],
            ['Bid owner email', 'The bid owner\'s login email. Empty = you.'],
            ['Duplicates', 'A row with a reference number already on file, or the same title for the same authority, is left out.'],
        ], null, 'A1');
        $help->getColumnDimension('A')->setWidth(42);
        $help->getColumnDimension('B')->setWidth(110);

        foreach (range('A', 'S') as $c) {
            $s->getColumnDimension($c)->setAutoSize(true);
        }

        return response()->streamDownload(fn () => (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save('php://output'),
            'Tenders import template.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function preview(Request $request)
    {
        $file = $request->file('sheet');

        if (!$file || !in_array(strtolower($file->getClientOriginalExtension()), ['xlsx', 'xls', 'csv'], true) || $file->getSize() > 5 * 1048576) {
            return $this->fieldErrors(['sheet' => 'Choose the filled template (.xlsx, .xls or .csv, up to 5 MB).']);
        }

        $token = Str::random(32);
        $dir = storage_path('app/crm-imports');
        @mkdir($dir, 0775, true);
        copy($file->getRealPath(), $dir . '/' . $token . '.' . strtolower($file->getClientOriginalExtension()));
        $rows = $this->rows($token);

        if (is_string($rows)) {
            return $this->fieldErrors(['sheet' => $rows]);
        }

        return Reply::dataOnly(['status' => 'success', 'token' => $token,
            'html' => view('crmtenders::tenders.import-preview', ['rows' => $rows])->render(),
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

        foreach ($rows as $r) {
            if (!$r['errors']) {
                Tenders::save(null, $r['values']);
                $made++;
            }
        }

        foreach (glob(storage_path('app/crm-imports/' . $token . '.*')) ?: [] as $f) {
            @unlink($f);
        }

        return Reply::successWithData($made . ' tender(s) imported.', ['redirectUrl' => route('crm.tenders.index')]);
    }

    /** @return array|string rows, or what is wrong with the file */
    protected function rows(string $token)
    {
        $path = $token !== '' ? (glob(storage_path('app/crm-imports/' . $token . '.*')) ?: [])[0] ?? null : null;

        if (!$path) {
            return 'The uploaded sheet was not found; upload it again.';
        }

        try {
            $data = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getSheet(0)->toArray(null, true, false, false);
        } catch (\Throwable $e) {
            return 'The file could not be read as a spreadsheet.';
        }

        $head = array_map(fn ($h) => mb_strtolower(trim(str_replace('*', '', (string) $h))), array_shift($data) ?: []);
        $col = fn ($name) => array_search(mb_strtolower($name), $head, true);

        if ($col('title') === false || $col('submission deadline') === false) {
            return 'This is not the tenders template: Title and Submission deadline columns are needed. Download the template.';
        }

        $codes = DB::table('client_details')->where('company_id', company()->id)->whereNotNull('client_code')->pluck('user_id', 'client_code')
            ->mapWithKeys(fn ($id, $code) => [mb_strtoupper((string) $code) => $id]);
        $lines = array_flip(array_map('mb_strtolower', Options::pairs('service_line')));
        $users = DB::table('users')->where('company_id', company()->id)->where('status', 'active')->pluck('id', 'email')->mapWithKeys(fn ($id, $e) => [mb_strtolower((string) $e) => $id]);
        $date = function ($raw, bool $withTime = false) {
            $raw = trim((string) $raw);

            if ($raw === '') {
                return null;
            }

            if (is_numeric($raw)) {
                return Carbon::instance(\PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $raw))->format($withTime ? 'Y-m-d H:i' : 'Y-m-d');
            }

            if (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})(?:\s+(\d{1,2}):(\d{2}))?$/', $raw, $m)) {
                return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]) . ($withTime ? ' ' . (isset($m[4]) ? sprintf('%02d:%02d', $m[4], $m[5]) : '17:00') : '');
            }

            return $raw;
        };
        $out = [];
        $seen = [];

        foreach ($data as $i => $row) {
            $get = fn ($name) => ($c = $col($name)) === false ? null : trim((string) ($row[$c] ?? ''));

            if (!array_filter($row, fn ($x) => trim((string) $x) !== '')) {
                continue;
            }

            $code = mb_strtoupper((string) $get('account (client code)'));
            $line = mb_strtolower((string) $get('service line'));
            $ownerEmail = mb_strtolower((string) $get('bid owner email'));
            $in = [
                'title' => $get('title'), 'type' => mb_strtolower((string) $get('type')) === 'private' ? 'private' : 'government',
                'client_id' => $code !== '' ? ($codes[$code] ?? -1) : null, 'authority' => $get('tendering authority'),
                'reference_no' => $get('reference no.'), 'portal_url' => $get('portal url'),
                'service_line' => $line !== '' ? ($lines[$line] ?? '__bad') : null,
                'publication_date' => $date($get('publication date')), 'deadline_at' => $date($get('submission deadline'), true),
                'estimated_value' => $get('estimated value'), 'currency' => strtoupper((string) $get('currency')) ?: 'INR',
                'tender_fee' => $get('tender fee'), 'emd_amount' => $get('emd amount'),
                'emd_exempt' => in_array(mb_strtolower((string) $get('emd exempt (y/n)')), ['y', 'yes'], true) ? 1 : 0,
                'emd_exempt_details' => $get('emd exemption details'),
                'bid_owner_id' => $ownerEmail !== '' ? ($users[$ownerEmail] ?? -1) : user()->id,
                'next_action' => $get('next action'), 'next_action_date' => $date($get('next action date')), 'description' => $get('notes'),
            ];
            [$v, $errors] = Tenders::validate(array_merge($in, ['client_id' => $in['client_id'] === -1 ? null : $in['client_id'],
                'service_line' => $in['service_line'] === '__bad' ? null : $in['service_line'], 'bid_owner_id' => $in['bid_owner_id'] === -1 ? null : $in['bid_owner_id']]));

            if ($in['client_id'] === -1) { $errors['client_id'] = 'No account with Client Code ' . $code; }
            if ($in['service_line'] === '__bad') { $errors['service_line'] = 'Service line not in the list'; }
            if ($in['bid_owner_id'] === -1) { $errors['bid_owner_id'] = 'Bid owner email is not an active user'; }

            $key = mb_strtolower((string) ($v['reference_no'] ?: $v['title'] . '|' . ($v['client_id'] ?: $v['authority'])));

            if (isset($seen[$key])) {
                $errors['title'] = 'Same tender as row ' . $seen[$key];
            }

            $seen[$key] = $i + 2;

            if (!$errors && ($dup = Tenders::duplicate($v))) {
                $errors['title'] = 'Already on file: ' . $dup->number . ' (' . $dup->title . ')';
            }

            $out[] = ['line' => $i + 2, 'values' => $v, 'errors' => array_values($errors)];
        }

        return $out ?: 'The sheet has no tender rows.';
    }
}

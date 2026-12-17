<?php

namespace AppModules\CrmDelivery\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Http\Controllers\CrmBaseController;
use AppModules\Crm\Services\Files;
use AppModules\Crm\Services\Sheet;
use AppModules\CrmDelivery\Services\DeliveryAccess;
use AppModules\CrmDelivery\Services\RegisterImport;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Project Delivery -> Import register: the old project sheet, checked first, then brought in, with the reconciliation report. */
class RegisterImportController extends CrmBaseController
{
    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'Import register';

        $this->middleware(function ($request, $next) {
            abort_403(!DeliveryAccess::isManager());

            return $next($request);
        });
    }

    public function show(Request $request)
    {
        if ($request->boolean('template')) {
            return Sheet::download('project-register-template', array_merge(array_map(fn ($names) => $names[0], array_values(RegisterImport::HEADINGS)), ['COR #01', 'COR #02']),
                [['ARO-TK26-413', 'Tekla', 'Warehouse steel detailing', 'IRONLINE', 'Ironline Ltd', '', 'QT-12', 'PO-5567', 'Project engineer name', 'Vizag', 'No', 'Auckland, NZ', 'Tekla Structures 2024', 'Australasia',
                    '14.05.2026', '30.06.2026', '28.06.2026', '05.07.2026', 'completed', 100, 12500, 'NZD', 'ACPL-SUK26-0089', '01.07.2026', 12500, 12500, '20.07.2026', 'SWIFT-REF-1', 640000, '', 750, '']]);
        }

        $this->token = null;
        $this->report = $this->kept($request->report, 'report');
        $this->sheet = $this->report ? null : $this->kept($request->check, 'sheet');
        if ($this->sheet) {
            $this->token = $request->check;
            $this->rows = RegisterImport::check($this->sheet['rows']);
        }

        return view('crmdelivery::delivery.import', $this->data);
    }

    /** Read the file and show what would happen; nothing is saved to the register yet. */
    public function check(Request $request)
    {
        $file = $request->file('file');
        if (!$file || !$file->isValid() || !in_array(strtolower($file->getClientOriginalExtension()), ['xlsx', 'xls', 'csv'], true) || $file->getSize() > Files::maxMb() * 1048576) {
            return $this->fieldErrors(['file' => 'Choose the register as an Excel or CSV file (up to ' . Files::maxMb() . ' MB).']);
        }

        try {
            $sheet = RegisterImport::read($file->getRealPath());
        } catch (\Throwable $e) {
            report($e);

            return $this->fieldErrors(['file' => 'The file could not be read. Save it again as XLSX and try once more.']);
        }
        if ($sheet['problem']) {
            return $this->fieldErrors(['file' => $sheet['problem']]);
        }

        return Reply::dataOnly(['status' => 'success', 'url' => route('crm.delivery.import', ['check' => $this->keep($sheet, 'sheet')])]);
    }

    public function store(Request $request)
    {
        $sheet = $this->kept($request->token, 'sheet');
        if (!$sheet) {
            return Reply::error('Upload the file again.');
        }
        $report = RegisterImport::run($sheet['rows'], $request->boolean('make_accounts')) + ['skipped' => $sheet['skipped']];
        Files::disk()->delete($this->path($request->token, 'sheet'));

        return Reply::dataOnly(['status' => 'success', 'message' => $report['new'] . ' projects added, ' . $report['filled'] . ' updated.', 'url' => route('crm.delivery.import', ['report' => $this->keep($report, 'report')])]);
    }

    private function path(string $token, string $what): string
    {
        return 'crm/imports/' . company()->id . '-' . user()->id . '-' . $what . '-' . $token . '.json';
    }

    private function keep(array $data, string $what): string
    {
        $token = Str::random(24);
        Files::disk()->put($this->path($token, $what), json_encode($data, JSON_UNESCAPED_UNICODE));

        return $token;
    }

    private function kept($token, string $what): ?array
    {
        if (!is_string($token) || !preg_match('/^[A-Za-z0-9]{24}$/', $token)) {
            return null;
        }
        $path = $this->path($token, $what);

        return Files::disk()->exists($path) ? json_decode((string) Files::disk()->get($path), true) : null;
    }
}

<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\IncomeTaxController;
use App\Services\Payroll\TaxCalculator;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Form 16 in the app (2026-12-31): the financial years this employee has issued payslips in, and
 * the certificate for one of them - the same PDF as My Payslips -> Form 16 on the website
 * (IncomeTaxController::formSixteen through MyPayslipsController's rule: only a year with an issued
 * payslip, so nobody downloads an empty certificate). Own data only.
 */
class FormSixteenController extends MobileController
{
    public function index()
    {
        $years = $this->mine()->pluck('p.period_start')
            ->map(fn ($d) => TaxCalculator::financialYear(Carbon::parse($d)))
            ->countBy()->sortKeysDesc();

        return $this->ok([
            'current_year' => TaxCalculator::financialYear(),
            'years' => $years->map(fn ($count, $year) => [
                'financial_year' => $year,
                'label' => 'April ' . substr($year, 0, 4) . ' – March ' . ((int) substr($year, 0, 4) + 1),
                'payslips' => $count,
                'in_progress' => $year === TaxCalculator::financialYear(),
                'download' => 'GET /form-16/download?financial_year=' . $year,
            ])->values(),
        ]);
    }

    public function download(Request $request, TaxCalculator $tax)
    {
        $request->validate(['financial_year' => ['nullable', 'string', 'regex:/^\d{4}-\d{2}$/']]);
        $year = $request->financial_year ?: TaxCalculator::financialYear();
        $start = TaxCalculator::yearStart($year);

        $issued = $this->mine()
            ->whereDate('p.period_start', '>=', $start->toDateString())
            ->whereDate('p.period_start', '<=', $start->copy()->addYear()->subDay()->toDateString())
            ->count();

        if ($issued < 1) {
            return $this->fail('No payslip has been issued to you for ' . $year . ' yet, so there is no Form 16.', 404);
        }

        // The website's certificate, for the signed-in employee only (never a user_id from the app)
        $web = new Request(['user_id' => $this->me()->id, 'financial_year' => $year]);

        return app(IncomeTaxController::class)->formSixteen($web, $tax);
    }

    /** This employee's issued payslips, as My Payslips scopes them. */
    private function mine()
    {
        return DB::table('payslips as p')
            ->where('p.user_id', $this->me()->id)
            ->where('p.status', 'active')
            ->whereIn('p.approval_status', ['approved', 'paid'])
            ->whereNull('p.deleted_at');
    }
}

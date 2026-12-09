<?php

namespace App\Http\Controllers;

use App\Helper\Reply;
use App\Services\Employee\OfferLetter;
use App\Services\Employee\RelievingLetter;
use App\Services\Payroll\SalaryRevisionLetter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The Letter Generator: an offer letter (a candidate, or anyone) or a
 * relieving letter (someone who left before the system) typed into a form,
 * with the letter drawn live beside it and the salary worked out from the CTC
 * as payroll does. The same letterhead and wording as the letters made from an
 * employee; each letter keeps what it printed.
 */
class LetterGeneratorController extends AccountBaseController
{

    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'Letter Generator';

        $this->middleware(function ($request, $next) {
            abort_403(!OfferLetterController::canUse() && !RelievingLetterController::canUse() && !self::canPayslip());

            return $next($request);
        });
    }

    /** Payslips carry salaries: whoever prepares payroll, and the administrators. */
    public static function canPayslip(): bool
    {
        return (bool) array_intersect(['admin', 'manager_admin'], user_roles())
            || \App\Services\Access\PayrollAccess::can('prepare');
    }

    protected function type(Request $request): string
    {
        $type = in_array($request->type, ['relieving', 'experience', 'payslip'], true) ? $request->type : 'offer';
        abort_403(match ($type) {
            'offer' => !OfferLetterController::canUse(),
            'relieving', 'experience' => !RelievingLetterController::canUse(),
            'payslip' => !self::canPayslip(),
        });

        return $type;
    }

    public function create(Request $request)
    {
        $this->type = $this->type($request);
        $this->settings = OfferLetter::settings();
        $this->suggested = OfferLetter::suggestReference();
        $this->details = [];

        // Duplicate: start from a letter already issued.
        if ($request->duplicate && $this->type !== 'payslip') {
            $table = $this->type === 'offer' ? 'offer_letters' : 'relieving_letters';
            $from = DB::table($table)->where('id', $request->duplicate)->where('company_id', company()->id)->first();
            $this->details = $from && $from->details ? json_decode($from->details, true) : [];
        }

        // Who can be picked to fill the form: active staff for an offer, anyone for a relieving letter.
        $this->people = DB::table('users as u')->join('employee_details as ed', 'ed.user_id', '=', 'u.id')
            ->where('u.company_id', company()->id)
            ->when($this->type === 'offer', fn ($q) => $q->where('u.status', 'active'))
            ->whereNotIn('u.id', \App\Services\Access\SystemAccounts::hidden())   // not the Super Admin or the test sign-ins
            ->orderBy('u.name')->get(['u.id', 'u.name', 'ed.employee_id as code', 'ed.last_date']);
        $this->designations = DB::table('designations')->where('company_id', company()->id)->orderBy('name')->pluck('name');
        $this->branches = DB::table('branches')->orderBy('branch_name')->pluck('branch_name');
        $this->departments = DB::table('teams')->where('company_id', company()->id)->orderBy('team_name')->pluck('team_name');
        $this->noticeOptions = DB::table('notice_period_settings')->where('company_id', company()->id)->orderByDesc('months')->get(['name', 'months']);
        $this->basicDefault = (float) ((new \App\Services\Payroll\SalaryCalculator())->settings()->basic_pct ?? 40);

        if ($this->type === 'payslip') {
            // Anyone, those who have left included: these are mostly for former staff.
            $this->people = DB::table('users as u')->join('employee_details as ed', 'ed.user_id', '=', 'u.id')
                ->where('u.company_id', company()->id)
                ->whereNotIn('u.id', \App\Services\Access\SystemAccounts::hidden())   // not the Super Admin or the test sign-ins
                ->orderBy('u.name')
                ->get(['u.id', 'u.name', 'ed.employee_id as code', 'ed.last_date']);
            $this->branchList = DB::table('branches')->orderBy('branch_name')->get(['id', 'branch_name']);
            $this->payElements = DB::table('pay_element_types')->where('company_id', company()->id)->where('is_active', 1)
                ->orderBy('sort_order')->get(['name', 'kind']);

            return view('letter-generator.payslip', $this->data);
        }

        return view('letter-generator.form', $this->data);
    }

    /** A payslip generated before (Issued Letters): drawn again from the details it was made with. */
    public function generatedPayslip(Request $request, $id)
    {
        abort_403(!self::canPayslip());
        $row = DB::table('generated_payslips')->where('id', $id)->where('company_id', company()->id)->first();
        abort_if(!$row, 404);
        $details = json_decode($row->details, true) ?: [];

        return response(\App\Services\Payroll\ManualPayslip::pdf($details)->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('inline') ? 'inline' : 'attachment') . '; filename="'
                . \App\Services\Payroll\ManualPayslip::fileName($details) . '"',
        ]);
    }

    /** The payslips of the form's month range, as one PDF; kept for reference, not payroll. */
    public function payslipPdf(Request $request)
    {
        abort_403(!self::canPayslip());
        $details = (array) $request->input('d', []);

        if ($problems = \App\Services\Payroll\ManualPayslip::problems($details)) {
            return response(implode(' ', $problems), 422);
        }

        $binary = \App\Services\Payroll\ManualPayslip::pdf($details)->output();
        $disposition = $request->boolean('inline') ? 'inline' : 'attachment';

        // Listed under Issued Letters, for reference (not payroll).
        $userId = $request->user_id && DB::table('users')->where('id', $request->user_id)->where('company_id', company()->id)->exists()
            ? (int) $request->user_id : null;
        \App\Services\Payroll\ManualPayslip::remember($details, $userId);

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition . '; filename="' . \App\Services\Payroll\ManualPayslip::fileName($details) . '"',
        ]);
    }

    /** An employee's details, to fill the form (everything stays editable). */
    public function prefill(Request $request, $userId)
    {
        $type = $this->type($request);
        abort_if(!DB::table('users')->where('id', $userId)->where('company_id', company()->id)->exists(), 404);

        return Reply::dataOnly(['status' => 'success', 'details' => match ($type) {
            'offer' => OfferLetter::detailsFor((int) $userId),
            'relieving', 'experience' => RelievingLetter::detailsFor((int) $userId),
            'payslip' => \App\Services\Payroll\ManualPayslip::detailsFor((int) $userId),
        }]);
    }

    /** The letter as it stands on the form, and (offer) the salary worked out from the CTC. */
    public function preview(Request $request)
    {
        $type = $this->type($request);
        $details = (array) $request->input('d', []);

        if ($type === 'payslip') {
            return Reply::dataOnly(['status' => 'success', 'html' => \App\Services\Payroll\ManualPayslip::html($details),
                'summary' => \App\Services\Payroll\ManualPayslip::summary($details),
                'problems' => \App\Services\Payroll\ManualPayslip::problems($details)]);
        }

        if ($type === 'relieving' || $type === 'experience') {
            return Reply::dataOnly(['status' => 'success', 'html' => RelievingLetter::html(null, false, null, $details, $type),
                'tenure' => RelievingLetter::tenure($details['joining_date'] ?? null, $details['relieving_date'] ?? null)]);
        }

        $ctc = (float) ($details['ctc'] ?? 0);
        $pay = $ctc > 0 ? OfferLetter::pay($ctc, ($details['basic_pct'] ?? '') !== '' ? (float) $details['basic_pct'] : null) : null;

        // The reference and date typed on the form (an edited letter shows its own number, not the next one)
        $asTyped = trim((string) $request->reference) !== '' ? (object) ['company_id' => company()->id, 'user_id' => null, 'details' => null,
            'generated_by' => user()->id, 'reference_no' => trim((string) $request->reference), 'letter_date' => $request->letter_date ?: now()->toDateString()] : null;

        return Reply::dataOnly(['status' => 'success', 'html' => OfferLetter::html($asTyped, false, null, null, $details),
            'pay' => $pay ? [
                'rows' => collect($pay['earnings'])->map(fn ($v, $k) => [$k, SalaryRevisionLetter::inr($v)])->values(),
                'gross' => SalaryRevisionLetter::inr($pay['gross']),
                'deductions' => SalaryRevisionLetter::inr($pay['deductions_total']),
                'net' => SalaryRevisionLetter::inr($pay['net']),
                'words' => SalaryRevisionLetter::words($ctc) . ' Rupees Only',
            ] : null]);
    }

    public function store(Request $request)
    {
        $type = $this->type($request);
        $details = (array) $request->input('d', []);
        $userId = $request->user_id && DB::table('users')->where('id', $request->user_id)->where('company_id', company()->id)->exists()
            ? (int) $request->user_id : null;

        if ($type === 'relieving' || $type === 'experience') {
            if ($problems = RelievingLetter::formProblems($details)) {
                return Reply::error(implode(' ', $problems));
            }
            // "Also the experience / relieving letter": the two made together, as from Exited Employees.
            $both = $request->boolean('with_pair');
            $letter = RelievingLetter::issueManual($details, $request->letter_date, $userId, $type, $both);

            return Reply::successWithData($both ? 'Relieving and experience letters generated.' : RelievingLetter::KINDS[$type] . ' generated.',
                ['redirect_url' => route('relieving-letters.show', $letter->id)]);
        }

        if ($problems = OfferLetter::formProblems($details)) {
            return Reply::error(implode(' ', $problems));
        }

        [$letter, $error] = OfferLetter::issueManual($details, (string) $request->reference, $request->letter_date, $userId);

        if (!$letter) {
            return Reply::error($error);
        }

        return Reply::successWithData('Offer letter ' . $letter->reference_no . ' generated.', ['redirect_url' => route('offer-letters.show', $letter->id)]);
    }

}

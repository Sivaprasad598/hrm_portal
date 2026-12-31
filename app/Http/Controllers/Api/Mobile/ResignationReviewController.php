<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\ResignationManagementController;
use App\Models\Resignation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Resignations for HR in the app (2026-12-31): the list, one request with its messages, and the
 * decision. Approve, reject and reply go through the website's own ResignationManagementController,
 * so the exit record, checklist, notice period, employee status, history and e-mails are exactly
 * the website's. Only people who may decide on the website (edit_employees = all).
 */
class ResignationReviewController extends MobileController
{
    public function index(Request $request)
    {
        if ($no = $this->refusal()) {
            return $no;
        }

        $request->validate([
            'status' => 'nullable|in:pending,notice_period,rejected,completed,all',
            'search' => 'nullable|string|max:100',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $company = (int) $this->me()->company_id;
        $sql = Resignation::effectiveStatusSql();
        $status = $request->status ?: 'pending';

        $counts = Resignation::where('company_id', $company)
            ->selectRaw("{$sql} as s, count(*) as n")->groupBy('s')->pluck('n', 's');

        $page = Resignation::where('company_id', $company)
            ->with('employee.employeeDetail.designation', 'employee.employeeDetail.department', 'reviewedBy')
            ->when($status !== 'all', fn ($q) => $q->whereRaw("{$sql} = ?", [$status]))
            ->when($request->search, fn ($q, $s) => $q->whereHas('employee', fn ($u) => $u->withoutGlobalScopes()
                ->where(fn ($w) => $w->where('name', 'like', "%{$s}%")
                    ->orWhereHas('employeeDetail', fn ($d) => $d->where('employee_id', 'like', "%{$s}%")))))
            ->orderByRaw("status = 'pending' desc")->orderByDesc('created_at')
            ->paginate((int) ($request->per_page ?: 20));

        return $this->ok([
            'status' => $status,
            'counts' => [
                'pending' => (int) ($counts['pending'] ?? 0),
                'notice_period' => (int) ($counts['notice_period'] ?? 0),
                'rejected' => (int) ($counts['rejected'] ?? 0),
                'completed' => (int) ($counts['completed'] ?? 0),
            ],
            'resignations' => collect($page->items())->map(fn ($r) => $this->employee($r) + ResignationController::row($r))->values(),
            'pagination' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show($id)
    {
        if ($no = $this->refusal()) {
            return $no;
        }

        $r = $this->find($id, true);

        return $r ? $this->ok($this->employee($r) + ResignationController::row($r) + [
            'can_decide' => $r->status === 'pending',
            'notice_periods' => $r->status === 'pending' ? $this->periods() : [],
        ]) : $this->fail('Resignation not found.', 404);
    }

    /** The company's Notice Period Settings, to choose one when approving. */
    public function noticePeriods()
    {
        return ($no = $this->refusal()) ? $no : $this->ok(['notice_periods' => $this->periods()]);
    }

    /** notice_period_id from GET notice-periods; the notice runs from today. */
    public function approve(Request $request, $id)
    {
        return $this->web('approve', $request, $id);
    }

    /** reason required; the employee goes back to confirmed. */
    public function reject(Request $request, $id)
    {
        return $this->web('reject', $request, $id);
    }

    public function reply(Request $request, $id)
    {
        return $this->web('reply', $request, $id);
    }

    /** Run the website's step and turn its answer into the app's. */
    private function web(string $step, Request $request, $id)
    {
        if ($no = $this->refusal()) {
            return $no;
        }

        if (!$this->find($id)) {
            return $this->fail('Resignation not found.', 404);
        }

        $answer = app(ResignationManagementController::class)->{$step}($request, $id);
        $answer = is_array($answer) ? $answer : (array) json_decode(method_exists($answer, 'getContent') ? $answer->getContent() : '[]', true);
        $message = (string) ($answer['message'] ?? '');

        if (($answer['status'] ?? '') !== 'success') {
            return $this->fail($message ?: 'This could not be saved.', str_contains($message, 'already') ? 409 : 422);
        }

        $r = $this->find($id, true);

        return $this->ok($this->employee($r) + ResignationController::row($r) + ['can_decide' => $r->status === 'pending'], $message);
    }

    private function refusal()
    {
        return user()->permission('edit_employees') === 'all' ? null : $this->fail('Resignations are for HR.', 403);
    }

    private function find($id, bool $full = false): ?Resignation
    {
        return Resignation::where('company_id', $this->me()->company_id)
            ->when($full, fn ($q) => $q->with('employee.employeeDetail.designation', 'employee.employeeDetail.department', 'replies.sender', 'reviewedBy'))
            ->find($id);
    }

    private function employee(Resignation $r): array
    {
        $u = $r->employee;

        return ['employee' => [
            'id' => (int) $r->user_id,
            'name' => $u?->name,
            'employee_id' => $u?->employeeDetail?->employee_id,
            'designation' => $u?->employeeDetail?->designation?->name,
            'division' => $u?->employeeDetail?->department?->team_name,
            'photo_url' => $u?->image_url,
            'joining_date' => $u?->employeeDetail?->joining_date ? \Carbon\Carbon::parse($u->employeeDetail->joining_date)->toDateString() : null,
        ]];
    }

    private function periods(): array
    {
        return DB::table('notice_period_settings')->where('company_id', $this->me()->company_id)->orderBy('name')->get()
            ->map(fn ($s) => [
                'id' => (int) $s->id,
                'months' => (int) $s->months,
                'label' => Resignation::noticePeriodLabel((int) $s->id, (int) $s->months * 30),
            ])->values()->all();
    }
}

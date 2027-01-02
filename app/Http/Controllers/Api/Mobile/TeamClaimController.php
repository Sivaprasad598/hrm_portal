<?php

namespace App\Http\Controllers\Api\Mobile;

use AppModules\Finance\Http\Controllers\ExpenseController;
use AppModules\Finance\Services\Expenses;
use Illuminate\Http\Request;

/**
 * My team's expense claims in the app (2027-01-02): the claims of the people who report to me
 * (everyone's, for those who may approve any claim on the website: Admin, CFO, CEO ...), one claim
 * with its bill, and the decision. Approve and reject go through the website's Finance -> Expenses
 * steps, so who may decide is the website's rule (never one's own claim).
 */
class TeamClaimController extends MobileController
{
    use RunsWebStep;

    public function index(Request $request)
    {
        $request->validate([
            'status' => 'nullable|in:pending,approved,rejected,all',
            'search' => 'nullable|string|max:100',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        [$anyone, $reports] = $this->scope();

        if (!$anyone && !$reports) {
            return $this->fail('Nobody reports to you, so there are no claims for you to approve.', 403);
        }

        $status = $request->status ?: 'pending';
        $base = fn () => ExpenseClaimController::query((int) $this->me()->company_id)->where('e.user_id', '!=', $this->me()->id)
            ->when(!$anyone, fn ($q) => $q->whereIn('e.user_id', $reports));

        $page = $base()
            ->when($status !== 'all', fn ($q) => $q->where('e.status', $status))
            ->when($request->search, fn ($q, $s) => $q->where(fn ($w) => $w->where('u.name', 'like', "%{$s}%")->orWhere('e.item_name', 'like', "%{$s}%")))
            ->when($status === 'pending', fn ($q) => $q->orderBy('e.created_at'), fn ($q) => $q->orderByDesc('e.updated_at'))
            ->paginate((int) ($request->per_page ?: 25));

        $counts = $base()->reorder()->selectRaw('e.status, count(*) as n, sum(e.price) as amount')->groupBy('e.status')->get()->keyBy('status');

        return $this->ok([
            'status' => $status,
            'scope' => $anyone ? 'everyone' : 'my_reports',
            'counts' => collect(['pending', 'approved', 'rejected'])->mapWithKeys(fn ($s) => [$s => (int) ($counts[$s]->n ?? 0)]),
            'pending_amount' => (float) ($counts['pending']->amount ?? 0),
            'claims' => collect($page->items())->map(fn ($e) => $this->employee($e) + ExpenseClaimController::claimRow($e, fn ($v) => $this->time($v)))->values(),
            'pagination' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show($id)
    {
        $e = $this->find($id);

        return $e ? $this->ok($this->detail($e)) : $this->fail('Claim not found.', 404);
    }

    /** Optional note. */
    public function approve(Request $request, $id)
    {
        $request->validate(['note' => 'nullable|string|max:500']);

        return $this->decide('approve', $request, $id);
    }

    /** reason (or note) required. */
    public function reject(Request $request, $id)
    {
        $request->merge(['note' => trim((string) ($request->reason ?? $request->note))]);
        $request->validate(['note' => 'required|string|max:500'], ['note.required' => 'Give the reason for rejecting it.']);

        return $this->decide('reject', $request, $id);
    }

    private function decide(string $step, Request $request, $id)
    {
        $e = $this->find($id);

        if (!$e) {
            return $this->fail('Claim not found.', 404);
        }

        if ($e->status !== 'pending') {
            return $this->fail('This claim was already ' . $e->status . '.', 409);
        }

        [$ok, $message, $status] = $this->runWeb(fn () => app(ExpenseController::class)->{$step}($request, (int) $e->id));

        return $ok ? $this->ok($this->detail($this->find($id)), $message) : $this->fail($message ?: 'This could not be saved.', $status);
    }

    /** @return array{0: bool, 1: int[]} may decide anyone's, my reports */
    private function scope(): array
    {
        return [
            Expenses::canPay() || \App\Services\Access\Permit::has('approve_any_expense_claim', ['ceo', 'vice_president']),
            Expenses::myReports(),
        ];
    }

    /** A claim I may decide (pending) or could have decided (already decided). */
    private function find($id): ?object
    {
        $e = ExpenseClaimController::query((int) $this->me()->company_id)->where('e.id', (int) $id)->first();

        return $e && Expenses::canApprove($e) ? $e : null;
    }

    private function detail(object $e): array
    {
        return $this->employee($e) + ExpenseClaimController::claimDetail($e, fn ($v) => $this->time($v)) + [
            'bill_url' => $e->bill ? url('api/mobile/v1/team/claims/' . $e->id . '/bill/download') : null,
            'can_decide' => $e->status === 'pending',
        ];
    }

    public function bill($id)
    {
        $e = $this->find($id);
        abort_if(!$e || !$e->bill || !Expenses::disk()->exists($e->bill), 404);

        return Expenses::disk()->download($e->bill, $e->bill_name ?: basename($e->bill));
    }

    private function employee(object $e): array
    {
        $d = \Illuminate\Support\Facades\DB::table('employee_details as d')->leftJoin('designations as g', 'g.id', '=', 'd.designation_id')
            ->where('d.user_id', $e->user_id)->first(['d.employee_id', 'g.name as designation']);

        return ['employee' => ['id' => (int) $e->user_id, 'name' => $e->user_name, 'employee_id' => $d?->employee_id, 'designation' => $d?->designation]];
    }
}

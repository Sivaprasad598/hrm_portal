<?php

namespace App\Http\Controllers\Api\Mobile;

use AppModules\Finance\Http\Controllers\ExpenseController;
use AppModules\Finance\Services\Expenses;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * My Expense Claims in the app (2027-01-02): my own spend to be paid back. The list with totals,
 * the form's choices, a new claim (with the bill photo), a change or withdrawal while it waits,
 * and the bill. Saves go through the website's Finance -> Expenses steps (ExpenseController), so
 * the checks (bill needed above Rs 500, GST, GSTIN ...) are the website's. The reporting manager
 * approves it (TeamClaimController); Finance marks it reimbursed on the website.
 */
class ExpenseClaimController extends MobileController
{
    use RunsWebStep;

    public function index(Request $request)
    {
        $request->validate([
            'status' => 'nullable|in:pending,approved,rejected,all',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $status = $request->status ?: 'all';
        $mine = DB::table('expenses')->where('company_id', $this->me()->company_id)->where('kind', 'claim')->where('user_id', $this->me()->id);

        $page = self::query((int) $this->me()->company_id)->where('e.user_id', $this->me()->id)
            ->when($status !== 'all', fn ($q) => $q->where('e.status', $status))
            ->orderByDesc('e.purchase_date')->orderByDesc('e.id')
            ->paginate((int) ($request->per_page ?: 25));

        return $this->ok([
            'status' => $status,
            'totals' => [
                'waiting_approval' => (float) (clone $mine)->where('status', 'pending')->sum('price'),
                'to_receive' => (float) (clone $mine)->where('status', 'approved')->whereNull('paid_at')->sum('price'),
                'received_this_year' => (float) (clone $mine)->where('status', 'approved')->whereNotNull('paid_at')
                    ->where('paid_at', '>=', now()->startOfYear()->toDateString())->sum('price'),
            ],
            'counts' => [
                'pending' => (clone $mine)->where('status', 'pending')->count(),
                'approved' => (clone $mine)->where('status', 'approved')->count(),
                'rejected' => (clone $mine)->where('status', 'rejected')->count(),
            ],
            'claims' => collect($page->items())->map(fn ($e) => $this->row($e))->values(),
            'pagination' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    /** What the form offers: categories, projects, and the bill rules. */
    public function options()
    {
        $manager = Expenses::managerOf((int) $this->me()->id);

        return $this->ok([
            'categories' => Expenses::categories()->map(fn ($c) => ['id' => (int) $c->id, 'name' => $c->category_name])->values(),
            'projects' => Expenses::projects()->map(fn ($p) => ['id' => (int) $p->id, 'name' => $p->project_name])->values(),
            'bill' => ['required_above' => 500, 'file_types' => Expenses::EXTENSIONS, 'max_mb' => Expenses::MAX_MB],
            'approver' => $manager ? DB::table('users')->where('id', $manager)->value('name') : null,
        ]);
    }

    /**
     * Multipart: item_name, purchase_date (Y-m-d, not in the future), price (with GST), category_id,
     * optional gst_amount, purchase_from, vendor_gstin, bill_no, project_id, description, bill (file).
     */
    public function store(Request $request)
    {
        $before = (int) DB::table('expenses')->where('user_id', $this->me()->id)->max('id');
        $request->merge(['kind' => 'claim']);

        [$ok, $message, $status] = $this->runWeb(fn () => app(ExpenseController::class)->store($request));

        if (!$ok) {
            return $this->fail($message ?: 'The claim could not be saved.', $status);
        }

        $id = (int) DB::table('expenses')->where('user_id', $this->me()->id)->where('kind', 'claim')->where('id', '>', $before)->max('id');

        return $this->ok($this->detail($id), $message ?: 'Claim sent for approval.', 201);
    }

    public function show($id)
    {
        $e = $this->own($id);

        return $e ? $this->ok($this->detail((int) $e->id)) : $this->fail('Claim not found.', 404);
    }

    /** Change it while it waits for approval: the same fields as a new claim (send them all). */
    public function update(Request $request, $id)
    {
        $e = $this->own($id);

        if (!$e) {
            return $this->fail('Claim not found.', 404);
        }

        if ($e->status !== 'pending') {
            return $this->fail('This claim is already ' . $e->status . '; it cannot be changed.', 409);
        }

        [$ok, $message, $status] = $this->runWeb(fn () => app(ExpenseController::class)->update($request, (int) $e->id));

        return $ok ? $this->ok($this->detail((int) $e->id), $message ?: 'Saved.') : $this->fail($message ?: 'The claim could not be saved.', $status);
    }

    /** Withdraw a claim that is still waiting (it is deleted, with its bill). */
    public function destroy($id)
    {
        $e = $this->own($id);

        if (!$e) {
            return $this->fail('Claim not found.', 404);
        }

        if ($e->status !== 'pending') {
            return $this->fail('Only a claim waiting for approval can be withdrawn; this one is ' . $e->status . '.', 409);
        }

        [$ok, $message, $status] = $this->runWeb(fn () => app(ExpenseController::class)->destroy((int) $e->id));

        return $ok ? $this->ok(null, 'Claim withdrawn.') : $this->fail($message ?: 'The claim could not be withdrawn.', $status);
    }

    public function bill($id)
    {
        $e = $this->own($id);
        abort_if(!$e || !$e->bill || !Expenses::disk()->exists($e->bill), 404);

        return Expenses::disk()->download($e->bill, $e->bill_name ?: basename($e->bill));
    }

    // ------------------------------------------------------------------ shared with TeamClaimController

    public static function query(int $companyId)
    {
        return DB::table('expenses as e')->leftJoin('expenses_category as c', 'c.id', '=', 'e.category_id')->leftJoin('projects as p', 'p.id', '=', 'e.project_id')
            ->leftJoin('users as u', 'u.id', '=', 'e.user_id')->leftJoin('users as a', 'a.id', '=', 'e.approver_id')
            ->where('e.company_id', $companyId)->where('e.kind', 'claim')
            ->select('e.*', 'c.category_name', 'p.project_name', 'u.name as user_name', 'a.name as approver_name');
    }

    public static function claimRow(object $e, callable $time): array
    {
        [$label] = Expenses::state($e);

        return [
            'id' => (int) $e->id,
            'item_name' => $e->item_name,
            'date' => $e->purchase_date ? \Carbon\Carbon::parse($e->purchase_date)->toDateString() : null,
            'amount' => (float) $e->price,
            'gst_amount' => (float) $e->gst_amount,
            'category' => $e->category_id ? ['id' => (int) $e->category_id, 'name' => $e->category_name] : null,
            'project' => $e->project_id ? ['id' => (int) $e->project_id, 'name' => $e->project_name] : null,
            'status' => $e->status,
            'status_label' => $label,
            'reimbursed' => (bool) $e->paid_at,
            'has_bill' => (bool) $e->bill,
            'submitted_at' => $time($e->created_at),
        ];
    }

    public static function claimDetail(object $e, callable $time): array
    {
        return self::claimRow($e, $time) + [
            'taxable' => (float) $e->taxable,
            'purchase_from' => $e->purchase_from,
            'vendor_gstin' => $e->vendor_gstin,
            'bill_no' => $e->bill_no,
            'description' => $e->description,
            'bill_name' => $e->bill_name,
            'decided_by' => $e->status !== 'pending' ? $e->approver_name : null,
            'decided_at' => $e->status !== 'pending' ? $time($e->approved_at) : null,
            'decision_note' => $e->decision_note,
            'reimbursed_on' => $e->paid_at ? \Carbon\Carbon::parse($e->paid_at)->toDateString() : null,
            'reimbursed_by' => $e->paid_mode ? (Expenses::MODES[$e->paid_mode] ?? $e->paid_mode) : null,
            'reimbursement_ref' => $e->paid_ref,
        ];
    }

    // ------------------------------------------------------------------ helpers

    private function own($id): ?object
    {
        return DB::table('expenses')->where('company_id', $this->me()->company_id)->where('kind', 'claim')
            ->where('user_id', $this->me()->id)->where('id', (int) $id)->first();
    }

    private function row(object $e): array
    {
        return self::claimRow($e, fn ($v) => $this->time($v));
    }

    private function detail(int $id): array
    {
        $e = self::query((int) $this->me()->company_id)->where('e.id', $id)->first();

        return self::claimDetail($e, fn ($v) => $this->time($v)) + [
            'bill_url' => $e->bill ? url('api/mobile/v1/claims/' . $e->id . '/bill/download') : null,
            'approver' => ($m = Expenses::managerOf((int) $e->user_id)) ? DB::table('users')->where('id', $m)->value('name') : null,
            'can_edit' => $e->status === 'pending',
            'can_withdraw' => $e->status === 'pending',
        ];
    }
}

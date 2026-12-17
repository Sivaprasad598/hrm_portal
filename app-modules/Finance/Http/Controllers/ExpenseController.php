<?php

namespace AppModules\Finance\Http\Controllers;

use App\Helper\Reply;
use App\Http\Controllers\AccountBaseController;
use AppModules\Finance\Services\Expenses;
use AppModules\Finance\Services\GstInvoice;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Finance -> Expenses (company bills and employee claims) and My Space -> My Expense Claims.
 *   Finance (the Invoices roles): every expense, add company expenses, categories, recurring expenses.
 *   Employees: their own claims; the people they manage: approve / reject their claims.
 *   Admin, Manager Admin, CFO: mark claims and unpaid bills paid.
 * Add / edit / view / pay open in the side panel; a save reloads the page under it.
 */
class ExpenseController extends AccountBaseController
{
    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'Expenses';
    }

    // ------------------------------------------------------------------ the lists

    public function index(Request $request)
    {
        abort_403(!Expenses::isFinance());
        Expenses::catchUp();

        [$from, $to] = $this->period($request);
        $base = DB::table('expenses as e')->where('e.company_id', company()->id);
        $show = in_array($request->show, ['approve', 'pay', 'paid', 'rejected', 'all'], true) ? $request->show : 'all';

        $query = (clone $base)->leftJoin('expenses_category as c', 'c.id', '=', 'e.category_id')->leftJoin('projects as p', 'p.id', '=', 'e.project_id')
            ->leftJoin('users as u', 'u.id', '=', 'e.user_id')
            ->when($show !== 'approve' && $show !== 'pay', fn ($q) => $q->whereBetween('e.purchase_date', [$from, $to]))
            ->when($show === 'approve', fn ($q) => $q->where('e.kind', 'claim')->where('e.status', 'pending'))
            ->when($show === 'pay', fn ($q) => $q->where('e.status', 'approved')->whereNull('e.paid_at'))
            ->when($show === 'paid', fn ($q) => $q->where('e.status', 'approved')->whereNotNull('e.paid_at'))
            ->when($show === 'rejected', fn ($q) => $q->where('e.status', 'rejected'))
            ->when(in_array($request->kind, ['company', 'claim'], true), fn ($q) => $q->where('e.kind', $request->kind))
            ->when($request->category, fn ($q, $c) => $q->where('e.category_id', $c))
            ->when($request->project, fn ($q, $p) => $q->where('e.project_id', $p))
            ->when($request->person, fn ($q, $p) => $q->where('e.user_id', $p))
            ->when($request->search, fn ($q, $s) => $q->where(fn ($w) => $w->where('e.item_name', 'like', "%$s%")->orWhere('e.purchase_from', 'like', "%$s%")
                ->orWhere('e.bill_no', 'like', "%$s%")->orWhere('u.name', 'like', "%$s%")))
            ->orderByDesc('e.purchase_date')->orderByDesc('e.id')
            ->select('e.*', 'c.category_name', 'c.cost_type', 'p.project_name', 'u.name as user_name');

        $perPage = in_array((int) $request->per_page, [25, 50, 100], true) ? (int) $request->per_page : 25;
        $this->expenses = $query->paginate($perPage)->withQueryString();

        $inPeriod = (clone $base)->whereBetween('e.purchase_date', [$from, $to])->where('e.status', 'approved');
        $this->summary = [
            'spent' => (float) (clone $inPeriod)->sum('e.price'),
            'gst' => (float) (clone $inPeriod)->sum('e.gst_amount'),
            'count' => (clone $inPeriod)->count(),
            'toPay' => (float) (clone $base)->where('e.status', 'approved')->whereNull('e.paid_at')->sum('e.price'),
            'toPayCount' => (clone $base)->where('e.status', 'approved')->whereNull('e.paid_at')->count(),
            'waiting' => (clone $base)->where('e.kind', 'claim')->where('e.status', 'pending')->count(),
            'waitingValue' => (float) (clone $base)->where('e.kind', 'claim')->where('e.status', 'pending')->sum('e.price'),
        ];
        $this->byCategory = (clone $inPeriod)->leftJoin('expenses_category as c', 'c.id', '=', 'e.category_id')
            ->selectRaw("COALESCE(c.category_name, 'No category') as name, sum(e.price) as total")->groupBy('name')->orderByDesc('total')->limit(6)->get();

        $this->show = $show;
        $this->range = [$from, $to];
        $this->periodKey = $this->periodKey($request);
        $this->months = $this->monthOptions();
        $this->categories = Expenses::categories();
        $this->projects = Expenses::projects();
        $this->people = DB::table('users as u')->join('expenses as e', 'e.user_id', '=', 'u.id')->where('e.company_id', company()->id)
            ->distinct()->orderBy('u.name')->get(['u.id', 'u.name']);
        $this->canPay = Expenses::canPay();

        return view('finance-expenses.index', $this->data);
    }

    /** My Space -> My Expense Claims: my own, and those of the people who report to me that wait for me. */
    public function mine(Request $request)
    {
        $this->pageTitle = 'My Expense Claims';
        $this->claims = DB::table('expenses as e')->leftJoin('expenses_category as c', 'c.id', '=', 'e.category_id')->leftJoin('projects as p', 'p.id', '=', 'e.project_id')
            ->where('e.company_id', company()->id)->where('e.kind', 'claim')->where('e.user_id', user()->id)
            ->when(in_array($request->show, ['pending', 'approved', 'rejected'], true), fn ($q) => $q->where('e.status', $request->show))
            ->orderByDesc('e.purchase_date')->orderByDesc('e.id')
            ->select('e.*', 'c.category_name', 'p.project_name')->paginate(25)->withQueryString();

        $mine = DB::table('expenses')->where('company_id', company()->id)->where('kind', 'claim')->where('user_id', user()->id);
        $this->totals = [
            'waiting' => (float) (clone $mine)->where('status', 'pending')->sum('price'),
            'toReceive' => (float) (clone $mine)->where('status', 'approved')->whereNull('paid_at')->sum('price'),
            'received' => (float) (clone $mine)->where('status', 'approved')->whereNotNull('paid_at')->where('paid_at', '>=', now()->startOfYear()->toDateString())->sum('price'),
        ];

        // waiting for my decision: my reports' claims (or everyone's, for those who approve any claim)
        $anyone = Expenses::canPay() || \App\Services\Access\Permit::has('approve_any_expense_claim', ['ceo', 'vice_president']);
        $reports = Expenses::myReports();
        $this->toApprove = ($anyone || $reports) ? DB::table('expenses as e')->leftJoin('users as u', 'u.id', '=', 'e.user_id')->leftJoin('expenses_category as c', 'c.id', '=', 'e.category_id')
            ->where('e.company_id', company()->id)->where('e.kind', 'claim')->where('e.status', 'pending')->where('e.user_id', '!=', user()->id)
            ->when(!$anyone, fn ($q) => $q->whereIn('e.user_id', $reports ?: [0]))
            ->orderBy('e.created_at')->limit(50)->get(['e.*', 'u.name as user_name', 'c.category_name']) : collect();
        $this->show = $request->show;

        return view('finance-expenses.mine', $this->data);
    }

    // ------------------------------------------------------------------ one expense

    public function create(Request $request)
    {
        $kind = $request->kind === 'claim' || !Expenses::isFinance() ? 'claim' : 'company';
        $this->expense = (object) ['id' => null, 'kind' => $kind, 'item_name' => '', 'purchase_date' => now()->toDateString(), 'purchase_from' => '',
            'price' => null, 'gst_amount' => 0, 'vendor_gstin' => '', 'bill_no' => '', 'category_id' => null, 'project_id' => $request->project,
            'description' => '', 'paid_at' => null, 'paid_mode' => null, 'bill' => null, 'bill_name' => null, 'status' => $kind === 'claim' ? 'pending' : 'approved'];

        return $this->panel('finance-expenses.form', $kind === 'claim' ? 'New expense claim' : 'Add expense');
    }

    public function store(Request $request)
    {
        return $this->save($request, null);
    }

    public function edit(int $id)
    {
        $this->expense = $this->expenseOr404($id);
        abort_403(!Expenses::canEdit($this->expense));

        return $this->panel('finance-expenses.form', $this->expense->kind === 'claim' ? __('Edit claim') : __('Edit expense'));
    }

    public function update(Request $request, int $id)
    {
        $e = $this->expenseOr404($id);
        abort_403(!Expenses::canEdit($e));

        return $this->save($request, $e);
    }

    public function show(int $id)
    {
        $this->expense = $this->expenseOr404($id);
        abort_403(!Expenses::canSee($this->expense));
        $this->canEdit = Expenses::canEdit($this->expense);
        $this->canApprove = $this->expense->status === 'pending' && Expenses::canApprove($this->expense);
        $this->canPay = $this->expense->status === 'approved' && !$this->expense->paid_at && Expenses::canPay();
        $this->recurring = $this->expense->expenses_recurring_id ? DB::table('expenses_recurring')->where('id', $this->expense->expenses_recurring_id)->value('item_name') : null;

        return $this->panel('finance-expenses.show', $this->expense->item_name);
    }

    public function approve(Request $request, int $id)
    {
        $e = $this->expenseOr404($id);
        abort_403(!Expenses::canApprove($e));
        if ($e->status !== 'pending') {
            $this->fail('This claim was already decided.');
        }

        DB::table('expenses')->where('id', $e->id)->update(['status' => 'approved', 'approver_id' => user()->id, 'approved_at' => now(),
            'decision_note' => trim((string) $request->note) ?: null, 'last_updated_by' => user()->id, 'updated_at' => now()]);

        return Reply::success('Claim approved. Finance will pay it back.');
    }

    public function reject(Request $request, int $id)
    {
        $e = $this->expenseOr404($id);
        abort_403(!Expenses::canApprove($e));
        if ($e->status !== 'pending') {
            $this->fail('This claim was already decided.');
        }
        $note = trim((string) $request->note);
        if ($note === '') {
            $this->fail('Say why the claim is rejected.');
        }

        DB::table('expenses')->where('id', $e->id)->update(['status' => 'rejected', 'approver_id' => user()->id, 'approved_at' => now(),
            'decision_note' => mb_substr($note, 0, 500), 'last_updated_by' => user()->id, 'updated_at' => now()]);

        return Reply::success('Claim rejected.');
    }

    /** Mark a claim reimbursed, or an unpaid bill paid. */
    public function pay(Request $request, int $id)
    {
        $e = $this->expenseOr404($id);
        abort_403(!Expenses::canPay());
        if ($e->status !== 'approved' || $e->paid_at) {
            $this->fail($e->paid_at ? 'This is already paid.' : 'Only an approved expense can be paid.');
        }
        if (!isset(Expenses::MODES[$request->mode])) {
            $this->fail('Choose how it was paid.');
        }
        $date = $this->date($request->paid_on) ?? now()->toDateString();

        DB::table('expenses')->where('id', $e->id)->update(['paid_at' => $date, 'paid_mode' => $request->mode, 'paid_by' => user()->id,
            'paid_ref' => mb_substr(trim((string) $request->reference), 0, 100) ?: null, 'last_updated_by' => user()->id, 'updated_at' => now()]);

        return Reply::success($e->kind === 'claim' ? 'Marked reimbursed.' : 'Marked paid.');
    }

    public function destroy(int $id)
    {
        $e = $this->expenseOr404($id);
        $own = $e->kind === 'claim' && $e->status === 'pending' && (int) $e->user_id === (int) user()->id;
        abort_403(!($own || Expenses::canPay() || (Expenses::isFinance() && !$e->paid_at)));
        if ($e->kind === 'claim' && $e->paid_at) {
            $this->fail('A reimbursed claim stays on record.');
        }

        DB::table('expenses')->where('id', $e->id)->delete();
        if ($e->bill && str_starts_with($e->bill, 'finance/')) {
            Expenses::disk()->delete($e->bill);
        }

        return Reply::success('Deleted.');
    }

    public function bill(int $id)
    {
        $e = $this->expenseOr404($id);
        abort_403(!Expenses::canSee($e));
        abort_if(!$e->bill || !Expenses::disk()->exists($e->bill), 404);

        return Expenses::disk()->response($e->bill, $e->bill_name ?: basename($e->bill));
    }

    // ------------------------------------------------------------------ categories

    public function categories()
    {
        abort_403(!Expenses::isFinance());
        $this->catRows = DB::table('expenses_category as c')->where('c.company_id', company()->id)
            ->selectSub(fn ($q) => $q->from('expenses as e')->whereColumn('e.category_id', 'c.id')->selectRaw('count(*)'), 'used')
            ->addSelect('c.id', 'c.category_name', 'c.cost_type')->orderBy('c.category_name')->get();
        $this->canPay = Expenses::canPay();

        return $this->panel('finance-expenses.categories', 'Expense categories');
    }

    public function saveCategory(Request $request)
    {
        abort_403(!Expenses::canPay());
        $name = trim((string) $request->name);
        if ($name === '') {
            $this->fail('Give the category a name.');
        }
        $type = isset(Expenses::COST_TYPES[$request->cost_type]) ? $request->cost_type : 'direct';
        $clash = DB::table('expenses_category')->where('company_id', company()->id)->where('category_name', $name)
            ->when($request->id, fn ($q, $id) => $q->where('id', '!=', $id))->exists();
        if ($clash) {
            $this->fail('There is a category with that name already.');
        }

        if ($request->id) {
            DB::table('expenses_category')->where('company_id', company()->id)->where('id', $request->id)
                ->update(['category_name' => mb_substr($name, 0, 191), 'cost_type' => $type, 'last_updated_by' => user()->id, 'updated_at' => now()]);
        } else {
            $newId = DB::table('expenses_category')->insertGetId(['company_id' => company()->id, 'category_name' => mb_substr($name, 0, 191), 'cost_type' => $type,
                'added_by' => user()->id, 'last_updated_by' => user()->id, 'created_at' => now(), 'updated_at' => now()]);
        }

        // the expense form adds one in place and picks it (2026-12-17)
        return Reply::successWithData('Category saved.', ['id' => (int) ($request->id ?: $newId ?? 0), 'name' => mb_substr($name, 0, 191), 'shared' => $type === 'shared']);
    }

    public function deleteCategory(int $id)
    {
        abort_403(!Expenses::canPay());
        if (DB::table('expenses')->where('category_id', $id)->exists() || DB::table('expenses_recurring')->where('category_id', $id)->exists()) {
            $this->fail('Expenses use this category; rename it instead.');
        }
        DB::table('expenses_category')->where('company_id', company()->id)->where('id', $id)->delete();

        return Reply::success('Category deleted.');
    }

    // ------------------------------------------------------------------ recurring

    public function recurring()
    {
        abort_403(!Expenses::isFinance());
        Expenses::catchUp();
        $this->pageTitle = 'Recurring expenses';
        $this->rows = DB::table('expenses_recurring as r')->leftJoin('expenses_category as c', 'c.id', '=', 'r.category_id')->leftJoin('projects as p', 'p.id', '=', 'r.project_id')
            ->where('r.company_id', company()->id)
            ->selectSub(fn ($q) => $q->from('expenses as e')->whereColumn('e.expenses_recurring_id', 'r.id')->selectRaw('count(*)'), 'made')
            ->addSelect('r.*', 'c.category_name', 'p.project_name')->orderByRaw("r.status = 'active' desc")->orderBy('r.next_expense_date')->get();
        $this->monthly = (float) $this->rows->where('status', 'active')->sum(fn ($r) => (float) $r->price * (['monthly' => 1, 'quarterly' => 1 / 3, 'half-yearly' => 1 / 6,
            'annually' => 1 / 12, 'weekly' => 52 / 12, 'bi-weekly' => 26 / 12, 'daily' => 365 / 12][$r->rotation] ?? 1));

        return view('finance-expenses.recurring', $this->data);
    }

    public function createRecurring()
    {
        abort_403(!Expenses::isFinance());
        $this->row = (object) ['id' => null, 'item_name' => '', 'category_id' => null, 'project_id' => null, 'purchase_from' => '', 'price' => null, 'gst_amount' => 0,
            'vendor_gstin' => '', 'rotation' => 'monthly', 'day_of_month' => 1, 'issue_date' => now()->toDateString(), 'billing_cycle' => null,
            'unlimited_recurring' => 1, 'payment_method' => 'bank', 'description' => '', 'status' => 'active'];

        return $this->panel('finance-expenses.recurring-form', 'Add recurring expense');
    }

    public function editRecurring(int $id)
    {
        abort_403(!Expenses::isFinance());
        $this->row = DB::table('expenses_recurring')->where('company_id', company()->id)->where('id', $id)->first();
        abort_if(!$this->row, 404);

        return $this->panel('finance-expenses.recurring-form', 'Edit recurring expense');
    }

    public function saveRecurring(Request $request, ?int $id = null)
    {
        abort_403(!Expenses::isFinance());
        $row = $id ? DB::table('expenses_recurring')->where('company_id', company()->id)->where('id', $id)->first() : null;
        abort_if($id && !$row, 404);

        $name = trim((string) $request->item_name);
        $price = round((float) $request->price, 2);
        $gst = round(max(0, (float) $request->gst_amount), 2);
        $start = $this->date($request->issue_date);
        $problems = array_filter([
            $name === '' ? 'Say what the expense is.' : null,
            $price <= 0 ? 'Give the amount.' : null,
            $gst >= $price && $price > 0 ? 'The GST must be less than the amount.' : null,
            !$start ? 'Give the first date.' : null,
            !isset(Expenses::ROTATIONS[$request->rotation]) ? 'Choose how often it repeats.' : null,
            !$request->category_id ? 'Choose the category.' : null,
            $this->gstinProblem($request->vendor_gstin),
        ]);
        if ($problems) {
            $this->fail(implode(' ', $problems));
        }

        $unlimited = !$request->filled('billing_cycle') || (int) $request->billing_cycle <= 0;
        $data = [
            'item_name' => mb_substr($name, 0, 191), 'category_id' => (int) $request->category_id, 'project_id' => $request->project_id ?: null,
            'purchase_from' => mb_substr(trim((string) $request->purchase_from), 0, 191) ?: null, 'price' => $price, 'gst_amount' => $gst,
            'vendor_gstin' => strtoupper(trim((string) $request->vendor_gstin)) ?: null, 'rotation' => $request->rotation,
            'day_of_month' => Carbon::parse($start)->day, 'issue_date' => $start, 'billing_cycle' => $unlimited ? null : (int) $request->billing_cycle,
            'unlimited_recurring' => $unlimited ? 1 : 0, 'payment_method' => isset(Expenses::MODES[$request->payment_method]) ? $request->payment_method : null,
            'description' => trim((string) $request->description) ?: null, 'last_updated_by' => user()->id, 'updated_at' => now(),
        ];

        if ($row) {
            // a new first date restarts the schedule from there; otherwise the next date stays
            if ($start !== $row->issue_date) {
                $data['next_expense_date'] = $start;
            }
            DB::table('expenses_recurring')->where('id', $row->id)->update($data);
        } else {
            DB::table('expenses_recurring')->insert($data + ['company_id' => company()->id, 'currency_id' => Expenses::inrCurrency(), 'user_id' => user()->id,
                'created_by' => user()->id, 'added_by' => user()->id, 'next_expense_date' => $start, 'status' => 'active', 'created_at' => now()]);
        }

        $made = Expenses::catchUp();

        return Reply::success('Recurring expense saved.' . ($made ? ' ' . $made . ' ' . ($made === 1 ? 'entry' : 'entries') . ' made for dates already passed.' : ''));
    }

    public function toggleRecurring(int $id)
    {
        abort_403(!Expenses::isFinance());
        $row = DB::table('expenses_recurring')->where('company_id', company()->id)->where('id', $id)->first();
        abort_if(!$row, 404);
        $on = $row->status !== 'active';
        $update = ['status' => $on ? 'active' : 'inactive', 'updated_at' => now()];
        if ($on && (!$row->next_expense_date || $row->next_expense_date < now()->toDateString())) {
            // starting again: from the next date to come, not the ones missed while stopped
            $next = Carbon::parse($row->next_expense_date ?: $row->issue_date);
            while ($next->toDateString() < now()->toDateString()) {
                $next = Expenses::nextDate($next, $row->rotation, (int) ($row->day_of_month ?: 1));
            }
            $update['next_expense_date'] = $next->toDateString();
        }
        DB::table('expenses_recurring')->where('id', $row->id)->update($update);

        return Reply::success($on ? 'Started again.' : 'Stopped. Entries already made stay.');
    }

    public function deleteRecurring(int $id)
    {
        abort_403(!Expenses::canPay());
        DB::table('expenses_recurring')->where('company_id', company()->id)->where('id', $id)->delete();

        return Reply::success('Recurring expense deleted. Entries already made stay.');
    }

    // ------------------------------------------------------------------ saving

    private function save(Request $request, ?object $e)
    {
        $kind = $e ? $e->kind : ($request->kind === 'claim' || !Expenses::isFinance() ? 'claim' : 'company');
        $name = trim((string) $request->item_name);
        $price = round((float) $request->price, 2);
        $gst = round(max(0, (float) $request->gst_amount), 2);
        $date = $this->date($request->purchase_date);
        $file = $request->file('bill');
        $paidMode = $kind === 'company' ? (string) $request->paid_mode : null;

        $problems = array_filter([
            $name === '' ? 'Say what the expense is for.' : null,
            $price <= 0 ? 'Give the amount.' : null,
            $gst >= $price && $price > 0 ? 'The GST must be less than the amount.' : null,
            !$date ? 'Give the date.' : null,
            $date && $date > now()->toDateString() ? 'The date cannot be in the future.' : null,
            !$request->category_id ? 'Choose the category.' : null,
            $this->gstinProblem($request->vendor_gstin),
            Expenses::fileProblem($file),
            $kind === 'claim' && !$file && !($e->bill ?? null) && $price > 500 ? 'Attach the bill (claims above ₹500 need one).' : null,
            $kind === 'company' && $paidMode !== 'unpaid' && !isset(Expenses::MODES[$paidMode]) ? 'Say how it was paid, or "Not paid yet".' : null,
        ]);
        if ($problems) {
            $this->fail(implode(' ', $problems));
        }

        $category = DB::table('expenses_category')->where('company_id', company()->id)->where('id', $request->category_id)->exists() ? (int) $request->category_id : null;
        $project = $request->project_id && DB::table('projects')->where('company_id', company()->id)->where('id', $request->project_id)->exists() ? (int) $request->project_id : null;

        $row = [
            'item_name' => mb_substr($name, 0, 191), 'purchase_date' => $date, 'purchase_from' => mb_substr(trim((string) $request->purchase_from), 0, 191) ?: null,
            'price' => $price, 'taxable' => round($price - $gst, 2), 'gst_amount' => $gst, 'vendor_gstin' => strtoupper(trim((string) $request->vendor_gstin)) ?: null,
            'bill_no' => mb_substr(trim((string) $request->bill_no), 0, 60) ?: null, 'category_id' => $category, 'project_id' => $project,
            'description' => trim((string) $request->description), 'last_updated_by' => user()->id, 'updated_at' => now(),
        ];

        if ($kind === 'company') {
            $row['paid_at'] = $paidMode === 'unpaid' ? null : ($e && $e->paid_at ? $e->paid_at : $date);
            $row['paid_mode'] = $paidMode === 'unpaid' ? null : $paidMode;
            if ($paidMode !== 'unpaid' && !($e && $e->paid_by)) {
                $row['paid_by'] = user()->id;
            }
        }

        if ($e) {
            DB::table('expenses')->where('id', $e->id)->update($row);
            $id = (int) $e->id;
        } else {
            $currency = Expenses::inrCurrency();
            $id = (int) DB::table('expenses')->insertGetId($row + [
                'company_id' => company()->id, 'kind' => $kind, 'user_id' => user()->id, 'currency_id' => $currency, 'default_currency_id' => $currency,
                'exchange_rate' => 1, 'status' => $kind === 'claim' ? 'pending' : 'approved', 'approved_at' => $kind === 'claim' ? null : now(),
                'approver_id' => $kind === 'claim' ? null : user()->id, 'can_claim' => $kind === 'claim' ? 1 : 0,
                'created_by' => user()->id, 'added_by' => user()->id, 'created_at' => now(),
            ]);
        }

        if ($file) {
            [$path, $original] = Expenses::storeBill('expenses', $id, $file);
            if ($e && $e->bill && str_starts_with($e->bill, 'finance/')) {
                Expenses::disk()->delete($e->bill);
            }
            DB::table('expenses')->where('id', $id)->update(['bill' => $path, 'bill_name' => $original]);
        }

        return Reply::success($e ? 'Saved.' : ($kind === 'claim' ? 'Claim sent for approval.' : 'Expense added.'));
    }

    // ------------------------------------------------------------------ helpers

    private function panel(string $view, string $title)
    {
        $this->pageTitle = $title;
        $this->view = $view;
        $this->categories = Expenses::categories();
        $this->projects = Expenses::projects();
        $this->isFinance = Expenses::isFinance();

        if (request()->ajax()) {
            return Reply::dataOnly(['status' => 'success', 'html' => view($view, $this->data)->render(), 'title' => $title]);
        }

        return view('recruitment.page', $this->data);
    }

    private function expenseOr404(int $id): object
    {
        $e = Expenses::find($id);
        abort_if(!$e, 404);

        return $e;
    }

    private function gstinProblem($gstin): ?string
    {
        $gstin = strtoupper(trim((string) $gstin));

        return $gstin !== '' && !preg_match(GstInvoice::GSTIN, $gstin) ? 'The vendor GSTIN is not valid (15 characters, e.g. 37AAACA1234A1Z5).' : null;
    }

    /** A date typed in the company format (or Y-m-d), as Y-m-d. */
    private function date($value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        foreach ([company()->date_format, 'Y-m-d'] as $fmt) {
            try {
                $d = Carbon::createFromFormat($fmt, $value);
                if ($d && $d->format($fmt) === $value) {
                    return $d->toDateString();
                }
            } catch (\Throwable) {
            }
        }

        return null;
    }

    private function periodKey(Request $request): string
    {
        $p = (string) $request->period;

        return preg_match('/^(fy-\d{2}-\d{2}|\d{4}-\d{2}|all)$/', $p) ? $p : 'fy-' . GstInvoice::financialYear(now());
    }

    /** @return array{0: string, 1: string} */
    private function period(Request $request): array
    {
        $key = $this->periodKey($request);

        if ($key === 'all') {
            return ['1900-01-01', '2999-12-31'];
        }

        if (str_starts_with($key, 'fy-')) {
            $start = 2000 + (int) substr($key, 3, 2);

            return [$start . '-04-01', ($start + 1) . '-03-31'];
        }

        $m = Carbon::createFromFormat('Y-m-d', $key . '-01');

        return [$m->toDateString(), $m->copy()->endOfMonth()->toDateString()];
    }

    /** FYs and the last 12 months, for the period filter. */
    private function monthOptions(): array
    {
        $out = [];
        foreach (range(0, 2) as $n) {
            $fy = GstInvoice::financialYear(now()->subYears($n));
            $out['fy-' . $fy] = 'FY 20' . $fy;
        }
        foreach (range(0, 11) as $n) {
            $m = now()->startOfMonth()->subMonths($n);
            $out[$m->format('Y-m')] = $m->translatedFormat('F Y');
        }
        $out['all'] = __('All dates');

        return $out;
    }

    private function fail(string $message): never
    {
        abort(response()->json(['status' => 'fail', 'message' => $message, 'errors' => []], 422));
    }
}

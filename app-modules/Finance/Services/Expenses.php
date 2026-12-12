<?php

namespace AppModules\Finance\Services;

use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Finance -> Expenses, on the app's expenses / expenses_category / expenses_recurring tables (written with the query
 * builder: the Expense model's observers mail people, which this does not want).
 *
 * Two kinds:
 *   company  - entered by Finance: a bill paid (or still to pay) by the company; approved when entered.
 *   claim    - an employee's own spend to be paid back: waiting -> approved (their reporting manager, or Finance)
 *              or rejected -> reimbursed (Finance marks it paid; not through payroll).
 * The amount (price) includes GST; the GST part is kept apart (input credit) with the vendor's GSTIN and bill number.
 * Project profit (App\Services\Tracker\ProjectFinance) reads approved expenses: a "direct" category is the project's
 * cost, a "shared" one (rent, power ...) is spread over the projects.
 *
 * Bills are kept privately under storage/app/finance/expenses/<id>/ and downloaded through the app.
 */
class Expenses
{
    public const MODES = ['bank' => 'Bank transfer', 'upi' => 'UPI', 'card' => 'Card', 'cash' => 'Cash', 'cheque' => 'Cheque'];

    public const ROTATIONS = ['monthly' => 'Every month', 'quarterly' => 'Every 3 months', 'half-yearly' => 'Every 6 months', 'annually' => 'Every year',
        'weekly' => 'Every week', 'bi-weekly' => 'Every 2 weeks'];

    public const COST_TYPES = ['direct' => 'Direct - charged to the project it is entered against', 'shared' => 'Shared - an overhead spread over the projects'];

    public const EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'heic', 'doc', 'docx', 'xls', 'xlsx'];

    public const MAX_MB = 10;

    /** [label, tone] for the list. */
    public static function state(object $e): array
    {
        if ($e->status === 'rejected') {
            return ['Rejected', 'red'];
        }

        if (($e->kind ?? 'company') === 'claim') {
            return match (true) {
                $e->status === 'pending' => ['Waiting approval', 'amber'],
                !$e->paid_at => ['To reimburse', 'blue'],
                default => ['Reimbursed', 'green'],
            };
        }

        return $e->paid_at ? ['Paid', 'green'] : ['To pay', 'blue'];
    }

    // ------------------------------------------------------------------ who may do what

    /** Finance: sees and enters every expense (the people who use Invoices). */
    public static function isFinance(): bool
    {
        return GstInvoice::canUse();
    }

    /** Pays claims and bills, approves any claim, keeps the categories: Admin, Manager Admin, CFO. */
    public static function canPay(): bool
    {
        return \App\Services\Access\Permit::has('finance_manage', ['admin', 'manager_admin', 'cfo']) || (user() && user()->permission('manage_finance_setting') === 'all');
    }

    /** The person each employee reports to (read-only from the employee record). */
    public static function managerOf(?int $userId): ?int
    {
        if (!$userId) {
            return null;
        }

        $id = DB::table('employee_details')->where('user_id', $userId)->value('reporting_to');

        return $id ? (int) $id : null;
    }

    /** People who report to me. @return int[] */
    public static function myReports(): array
    {
        return DB::table('employee_details')->where('reporting_to', user()->id)->pluck('user_id')->map(fn ($id) => (int) $id)->all();
    }

    public static function canApprove(object $e): bool
    {
        if ($e->kind !== 'claim' || (int) $e->user_id === (int) user()->id) {
            return false;   // never one's own claim
        }

        return self::canPay() || \App\Services\Access\Permit::has('approve_any_expense_claim', ['ceo', 'vice_president']) || self::managerOf((int) $e->user_id) === (int) user()->id;
    }

    public static function canSee(object $e): bool
    {
        return self::isFinance() || (int) $e->user_id === (int) user()->id || (int) $e->created_by === (int) user()->id || self::canApprove($e);
    }

    /** Change it: Finance any time until it is paid; the claimant while it waits. */
    public static function canEdit(object $e): bool
    {
        if ($e->paid_at && $e->kind === 'claim') {
            return false;
        }

        return self::isFinance() || ($e->kind === 'claim' && $e->status === 'pending' && (int) $e->user_id === (int) user()->id);
    }

    // ------------------------------------------------------------------ reading

    public static function find(int $id): ?object
    {
        return DB::table('expenses as e')->leftJoin('expenses_category as c', 'c.id', '=', 'e.category_id')->leftJoin('projects as p', 'p.id', '=', 'e.project_id')
            ->leftJoin('users as u', 'u.id', '=', 'e.user_id')->leftJoin('users as a', 'a.id', '=', 'e.approver_id')->leftJoin('users as pb', 'pb.id', '=', 'e.paid_by')
            ->where('e.company_id', company()->id)->where('e.id', $id)
            ->first(['e.*', 'c.category_name', 'c.cost_type', 'p.project_name', 'u.name as user_name', 'a.name as approver_name', 'pb.name as paid_by_name']);
    }

    public static function categories()
    {
        return DB::table('expenses_category')->where('company_id', company()->id)->orderBy('category_name')->get(['id', 'category_name', 'cost_type']);
    }

    public static function projects()
    {
        return DB::table('projects')->where('company_id', company()->id)->whereNull('deleted_at')->whereNotIn('status', ['canceled'])
            ->orderBy('project_name')->get(['id', 'project_name']);
    }

    public static function inrCurrency(): int
    {
        return (int) (DB::table('currencies')->where('company_id', company()->id)->where('currency_code', 'INR')->value('id') ?? company()->currency_id);
    }

    public static function money($v): string
    {
        return '₹' . GstInvoice::money($v);
    }

    // ------------------------------------------------------------------ bills (private files)

    public static function disk(): \Illuminate\Filesystem\FilesystemAdapter
    {
        static $disk = null;

        return $disk ??= Storage::build(['driver' => 'local', 'root' => storage_path('app')]);
    }

    public static function fileProblem(?UploadedFile $file): ?string
    {
        if (!$file) {
            return null;
        }

        if (!$file->isValid()) {
            return 'The bill could not be uploaded; try again.';
        }

        if (!in_array(strtolower($file->getClientOriginalExtension()), self::EXTENSIONS, true)) {
            return 'Upload the bill as ' . implode(', ', self::EXTENSIONS) . '.';
        }

        return $file->getSize() > self::MAX_MB * 1024 * 1024 ? 'The bill is larger than ' . self::MAX_MB . ' MB.' : null;
    }

    /** @return array{0: string, 1: string} path, original name */
    public static function storeBill(string $folder, int $id, UploadedFile $file): array
    {
        $path = self::disk()->putFileAs('finance/' . $folder . '/' . $id, $file, Str::random(24) . '.' . strtolower($file->getClientOriginalExtension()));

        return [$path, mb_substr($file->getClientOriginalName(), 0, 191)];
    }

    // ------------------------------------------------------------------ recurring

    public static function nextDate(Carbon $from, string $rotation, int $dayOfMonth): Carbon
    {
        $months = ['monthly' => 1, 'quarterly' => 3, 'half-yearly' => 6, 'annually' => 12][$rotation] ?? null;

        if ($months) {
            $next = $from->copy()->startOfMonth()->addMonthsNoOverflow($months);

            return $next->day(min(max(1, $dayOfMonth), $next->daysInMonth));
        }

        return $from->copy()->addDays(['weekly' => 7, 'bi-weekly' => 14, 'daily' => 1][$rotation] ?? 30);
    }

    /**
     * Make the entries that have fallen due (today included) for every active recurring expense of the company.
     * Run each morning (finance:recurring-expenses) and whenever the Expenses page opens, so nothing is missed.
     * At most 24 entries per recurring expense in one go. @return int entries made
     */
    public static function catchUp(?int $companyId = null): int
    {
        if (!Schema::hasColumn('expenses', 'kind')) {
            return 0;
        }

        $companyId ??= (int) company()->id;
        $today = now(DB::table('companies')->where('id', $companyId)->value('timezone') ?: config('app.timezone'))->toDateString();
        $made = 0;

        $due = DB::table('expenses_recurring')->where('company_id', $companyId)->where('status', 'active')
            ->whereNotNull('next_expense_date')->where('next_expense_date', '<=', $today)->get();

        foreach ($due as $r) {
            DB::transaction(function () use ($r, $today, &$made, $companyId) {
                $r = DB::table('expenses_recurring')->where('id', $r->id)->lockForUpdate()->first();
                $date = Carbon::parse($r->next_expense_date);
                $count = DB::table('expenses')->where('expenses_recurring_id', $r->id)->count();
                $n = 0;

                while ($date->toDateString() <= $today && $n < 24) {
                    if (!$r->unlimited_recurring && $r->billing_cycle && $count >= (int) $r->billing_cycle) {
                        DB::table('expenses_recurring')->where('id', $r->id)->update(['status' => 'inactive', 'updated_at' => now()]);
                        break;
                    }

                    $gst = (float) ($r->gst_amount ?? 0);
                    $paid = $r->payment_method && isset(self::MODES[$r->payment_method]);
                    DB::table('expenses')->insert([
                        'company_id' => $companyId, 'kind' => 'company', 'item_name' => $r->item_name, 'purchase_date' => $date->toDateString(),
                        'purchase_from' => $r->purchase_from, 'price' => (float) $r->price, 'taxable' => round((float) $r->price - $gst, 2), 'gst_amount' => $gst,
                        'vendor_gstin' => $r->vendor_gstin ?? null, 'currency_id' => $r->currency_id ?: self::currencyFor($companyId), 'default_currency_id' => $r->currency_id ?: self::currencyFor($companyId),
                        'exchange_rate' => 1, 'project_id' => $r->project_id, 'category_id' => $r->category_id, 'user_id' => $r->user_id ?: $r->created_by,
                        'status' => 'approved', 'approved_at' => now(), 'can_claim' => 0, 'expenses_recurring_id' => $r->id,
                        'paid_at' => $paid ? $date->toDateString() : null, 'paid_mode' => $paid ? $r->payment_method : null,
                        'description' => (string) ($r->description ?? ''), 'created_by' => $r->created_by, 'added_by' => $r->created_by,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $made++;
                    $count++;
                    $n++;
                    $date = self::nextDate($date, $r->rotation, (int) ($r->day_of_month ?: 1));
                }

                DB::table('expenses_recurring')->where('id', $r->id)->where('status', 'active')->update(['next_expense_date' => $date->toDateString(), 'updated_at' => now()]);
            });
        }

        return $made;
    }

    private static function currencyFor(int $companyId): ?int
    {
        return DB::table('currencies')->where('company_id', $companyId)->where('currency_code', 'INR')->value('id')
            ?? DB::table('companies')->where('id', $companyId)->value('currency_id');
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Finance -> Expenses (app-modules/Finance, ExpenseController), on the app's expenses / expenses_category /
 * expenses_recurring tables:
 *   - expenses: company expense or employee claim, GST (taxable, GST, vendor GSTIN, bill no.), paid (when, how, by whom),
 *     the decision (when, note) and the bill's file name;
 *   - expenses_recurring: GST and vendor GSTIN for the entries it makes;
 *   - menus: Finance -> Expenses opens the new page (finance.expenses.index) for the roles that hold Invoices; My Space ->
 *     My Expense Claims for everyone who has My Space. The client portal's Payments / Credit Note entries are taken off
 *     the client role (the new pages are for staff).
 * Safe to run more than once; down() takes the columns and menu changes back.
 */
return new class extends Migration
{
    private const FINANCE_ROLES = ['admin', 'manager_admin', 'ceo', 'cfo', 'vice_president', 'hr'];

    public function up(): void
    {
        if (Schema::hasTable('expenses')) {
            $add = function (string $column, callable $define) {
                if (!Schema::hasColumn('expenses', $column)) {
                    Schema::table('expenses', fn (Blueprint $t) => $define($t));
                }
            };
            $add('kind', fn ($t) => $t->string('kind', 10)->default('company')->index());          // company | claim
            $add('taxable', fn ($t) => $t->decimal('taxable', 14, 2)->nullable());
            $add('gst_amount', fn ($t) => $t->decimal('gst_amount', 14, 2)->default(0));
            $add('vendor_gstin', fn ($t) => $t->string('vendor_gstin', 15)->nullable());
            $add('bill_no', fn ($t) => $t->string('bill_no', 60)->nullable());
            $add('bill_name', fn ($t) => $t->string('bill_name', 191)->nullable());
            $add('paid_at', fn ($t) => $t->date('paid_at')->nullable());
            $add('paid_by', fn ($t) => $t->unsignedInteger('paid_by')->nullable());
            $add('paid_mode', fn ($t) => $t->string('paid_mode', 20)->nullable());
            $add('paid_ref', fn ($t) => $t->string('paid_ref', 100)->nullable());
            $add('approved_at', fn ($t) => $t->dateTime('approved_at')->nullable());
            $add('decision_note', fn ($t) => $t->string('decision_note', 500)->nullable());
        }

        if (Schema::hasTable('expenses_recurring')) {
            foreach ([['gst_amount', fn ($t) => $t->decimal('gst_amount', 14, 2)->default(0)], ['vendor_gstin', fn ($t) => $t->string('vendor_gstin', 15)->nullable()]] as [$c, $def]) {
                if (!Schema::hasColumn('expenses_recurring', $c)) {
                    Schema::table('expenses_recurring', fn (Blueprint $t) => $def($t));
                }
            }
        }

        $this->menus();
    }

    private function menus(): void
    {
        if (!Schema::hasTable('sidebar_menus') || !Schema::hasTable('role_menus')) {
            return;
        }

        // Finance -> Expenses: the new page; who holds it is the Assign Menus grant (no permission key)
        foreach (DB::table('sidebar_menus')->whereIn('route', ['expenses.index', 'finance.expenses.index'])->get() as $menu) {
            DB::table('sidebar_menus')->where('id', $menu->id)->update(['route' => 'finance.expenses.index', 'permission_key' => null, 'permission_rule' => null,
                'is_active' => 1, 'updated_at' => now()]);
            $this->grant((int) $menu->id, $menu->company_id, self::FINANCE_ROLES);
        }

        // the client portal's Payments / Credit Note: not for clients any more (the pages coming are for staff)
        $clientRoles = DB::table('roles')->where('name', 'client')->pluck('id');
        $portal = DB::table('sidebar_menus')->whereIn('route', ['payments.index', 'creditnotes.index'])->pluck('id');
        DB::table('role_menus')->whereIn('role_id', $clientRoles)->whereIn('menu_id', $portal)->delete();

        // My Space -> My Expense Claims, for everyone with My Space
        foreach (DB::table('sidebar_menus')->whereNull('parent_id')->where('slug', 'my-space')->get() as $space) {
            if (DB::table('sidebar_menus')->where('company_id', $space->company_id)->where('route', 'finance.claims.mine')->exists()) {
                continue;
            }
            $id = DB::table('sidebar_menus')->insertGetId([
                'company_id' => $space->company_id, 'parent_id' => $space->id, 'name' => 'My Expense Claims', 'slug' => 'my-expense-claims',
                'route' => 'finance.claims.mine', 'icon' => 'bi bi-receipt', 'level' => 1,
                'sort_order' => (int) DB::table('sidebar_menus')->where('parent_id', $space->id)->max('sort_order') + 1,
                'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $roles = DB::table('role_menus')->where('menu_id', $space->id)->pluck('role_id')->all();
            foreach ($roles as $roleId) {
                DB::table('role_menus')->insertOrIgnore(['role_id' => $roleId, 'menu_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        $this->forget();
    }

    private function grant(int $menuId, $companyId, array $roleNames): void
    {
        $roles = DB::table('roles')->whereIn('name', $roleNames)->when($companyId, fn ($q) => $q->where('company_id', $companyId))->pluck('id');
        foreach ($roles as $roleId) {
            if (!DB::table('role_menus')->where('role_id', $roleId)->where('menu_id', $menuId)->exists()) {
                DB::table('role_menus')->insert(['role_id' => $roleId, 'menu_id' => $menuId, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sidebar_menus')) {
            $ids = DB::table('sidebar_menus')->where('route', 'finance.claims.mine')->pluck('id');
            DB::table('role_menus')->whereIn('menu_id', $ids)->delete();
            DB::table('sidebar_menus')->whereIn('id', $ids)->delete();
            DB::table('sidebar_menus')->where('route', 'finance.expenses.index')->update(['route' => 'expenses.index', 'permission_key' => 'view_expenses', 'permission_rule' => 'any']);
        }

        foreach (['expenses' => ['kind', 'taxable', 'gst_amount', 'vendor_gstin', 'bill_no', 'bill_name', 'paid_at', 'paid_by', 'paid_mode', 'paid_ref', 'approved_at', 'decision_note'],
            'expenses_recurring' => ['gst_amount', 'vendor_gstin']] as $table => $columns) {
            $have = array_values(array_filter($columns, fn ($c) => Schema::hasTable($table) && Schema::hasColumn($table, $c)));
            if ($have) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn($have));
            }
        }

        $this->forget();
    }

    private function forget(): void
    {
        if (method_exists(\App\Models\User::class, 'forgetAllMenuCaches')) {
            \App\Models\User::forgetAllMenuCaches();
        }
    }
};

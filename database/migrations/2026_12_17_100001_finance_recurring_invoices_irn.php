<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Finance (app-modules/Finance):
 *   - finance_recurring_invoices: a schedule that makes an invoice every month / quarter / half-year / year from a
 *     template (an invoice's lines and wording), as a draft to check or issued straight away
 *     (AppModules\Finance\Services\RecurringInvoices, finance:recurring-invoices each morning)
 *   - invoices.finance_recurring_id: the schedule an invoice was made by
 *   - invoices.irn, irn_ack_no, irn_ack_date, irn_qr: the e-invoice details from the IRP, entered by hand and printed
 *   - menu Finance -> Recurring Invoices, after Invoices, for the Finance roles
 * Idempotent; down() undoes it.
 */
return new class extends Migration
{
    private const FINANCE_ROLES = ['admin', 'manager_admin', 'ceo', 'cfo', 'vice_president', 'hr'];

    public function up(): void
    {
        if (!Schema::hasTable('finance_recurring_invoices')) {
            Schema::create('finance_recurring_invoices', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->string('name', 150);
                $t->unsignedInteger('client_id')->nullable()->index();
                $t->unsignedInteger('project_id')->nullable()->index();
                $t->unsignedInteger('source_invoice_id')->nullable();
                $t->longText('template');                       // the invoice form (GstInvoice::toForm shape)
                $t->string('frequency', 20);                    // monthly, quarterly, half-yearly, annually
                $t->unsignedTinyInteger('day_of_month')->default(1);
                $t->date('start_date');
                $t->date('next_date')->nullable()->index();
                $t->unsignedSmallInteger('due_after')->default(15);
                $t->string('end_type', 10)->default('never');   // never, count, date
                $t->unsignedSmallInteger('end_count')->nullable();
                $t->date('end_date')->nullable();
                $t->unsignedSmallInteger('made_count')->default(0);
                $t->string('mode', 10)->default('draft');       // draft, issue
                $t->string('status', 10)->default('active');    // active, paused, finished
                $t->unsignedInteger('last_invoice_id')->nullable();
                $t->string('last_note', 500)->nullable();       // why the last one stayed a draft
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
            });
        }

        $add = function (string $column, callable $define) {
            if (Schema::hasTable('invoices') && !Schema::hasColumn('invoices', $column)) {
                Schema::table('invoices', fn (Blueprint $t) => $define($t));
            }
        };
        $add('finance_recurring_id', fn ($t) => $t->unsignedBigInteger('finance_recurring_id')->nullable()->index());
        $add('irn', fn ($t) => $t->string('irn', 64)->nullable());
        $add('irn_ack_no', fn ($t) => $t->string('irn_ack_no', 20)->nullable());
        $add('irn_ack_date', fn ($t) => $t->dateTime('irn_ack_date')->nullable());
        $add('irn_qr', fn ($t) => $t->text('irn_qr')->nullable());

        $this->menus();
    }

    public function down(): void
    {
        if (Schema::hasTable('sidebar_menus')) {
            $ids = DB::table('sidebar_menus')->where('route', 'finance.recurring.index')->pluck('id');
            if (Schema::hasTable('role_menus')) {
                DB::table('role_menus')->whereIn('menu_id', $ids)->delete();
            }
            DB::table('sidebar_menus')->whereIn('id', $ids)->delete();
        }

        if (Schema::hasTable('invoices')) {
            $have = array_values(array_filter(['finance_recurring_id', 'irn', 'irn_ack_no', 'irn_ack_date', 'irn_qr'], fn ($c) => Schema::hasColumn('invoices', $c)));
            if ($have) {
                Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn($have));
            }
        }

        Schema::dropIfExists('finance_recurring_invoices');
        $this->forget();
    }

    /** Recurring Invoices, right after Invoices. */
    private function menus(): void
    {
        if (!Schema::hasTable('sidebar_menus') || !Schema::hasTable('role_menus')) {
            return;
        }

        foreach (DB::table('sidebar_menus')->where('route', 'invoices.index')->get() as $inv) {
            if (DB::table('sidebar_menus')->where('parent_id', $inv->parent_id)->where('route', 'finance.recurring.index')->exists()) {
                continue;
            }
            DB::table('sidebar_menus')->where('parent_id', $inv->parent_id)->where('sort_order', '>', $inv->sort_order)->increment('sort_order');
            $id = DB::table('sidebar_menus')->insertGetId([
                'company_id' => $inv->company_id, 'parent_id' => $inv->parent_id, 'name' => 'Recurring Invoices', 'slug' => 'finance-recurring-invoices',
                'route' => 'finance.recurring.index', 'icon' => $inv->icon, 'level' => $inv->level, 'sort_order' => $inv->sort_order + 1,
                'is_active' => 1, 'module' => 'invoices', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $roles = DB::table('roles')->whereIn('name', self::FINANCE_ROLES)->when($inv->company_id, fn ($q) => $q->where('company_id', $inv->company_id))->pluck('id');
            foreach ($roles as $roleId) {
                DB::table('role_menus')->insert(['role_id' => $roleId, 'menu_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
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

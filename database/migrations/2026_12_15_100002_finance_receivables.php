<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Finance -> money on invoices (app-modules/Finance: PaymentController, NoteController, RefundController):
 *   - payments: a receipt against an invoice - TDS the client kept, how it came (mode, reference), the receipt number
 *     (RCT/26-27/001, per financial year), the client, and a cancelled receipt's reason;
 *   - finance_notes + finance_note_items: GST credit and debit notes against an issued invoice (CN/26-27/001, DN/26-27/001);
 *   - finance_refunds: refund vouchers - money paid back to a client (RV/26-27/001);
 *   - menus: Payments and Credit Note open the new pages (Credit Note becomes "Credit / Debit Notes"), Refunds added after it,
 *     all for the roles that hold Invoices.
 * Safe to run more than once; down() takes it back.
 */
return new class extends Migration
{
    private const FINANCE_ROLES = ['admin', 'manager_admin', 'ceo', 'cfo', 'vice_president', 'hr'];

    public function up(): void
    {
        if (Schema::hasTable('payments')) {
            foreach ([
                ['client_id', fn ($t) => $t->unsignedInteger('client_id')->nullable()->index()],
                ['tds_amount', fn ($t) => $t->decimal('tds_amount', 14, 2)->default(0)],
                ['mode', fn ($t) => $t->string('mode', 20)->nullable()],
                ['reference', fn ($t) => $t->string('reference', 100)->nullable()],
                ['receipt_number', fn ($t) => $t->string('receipt_number', 30)->nullable()],
                ['receipt_seq', fn ($t) => $t->unsignedInteger('receipt_seq')->nullable()],
                ['financial_year', fn ($t) => $t->string('financial_year', 7)->nullable()->index()],
                ['canceled_at', fn ($t) => $t->dateTime('canceled_at')->nullable()],
                ['cancel_reason', fn ($t) => $t->string('cancel_reason', 500)->nullable()],
            ] as [$column, $define]) {
                if (!Schema::hasColumn('payments', $column)) {
                    Schema::table('payments', fn (Blueprint $t) => $define($t));
                }
            }
        }

        if (!Schema::hasTable('finance_notes')) {
            Schema::create('finance_notes', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->string('type', 6);                                   // credit | debit
                $t->string('number', 30);
                $t->unsignedInteger('seq');
                $t->string('financial_year', 7);
                $t->unsignedInteger('invoice_id')->index();
                $t->unsignedInteger('client_id')->nullable()->index();
                $t->unsignedInteger('project_id')->nullable();
                $t->date('issue_date');
                $t->string('reason', 40);
                $t->string('place_of_supply', 2)->nullable();
                $t->string('supply_type', 10)->nullable();
                $t->decimal('sub_total', 14, 2)->default(0);
                $t->decimal('cgst', 14, 2)->default(0);
                $t->decimal('sgst', 14, 2)->default(0);
                $t->decimal('igst', 14, 2)->default(0);
                $t->decimal('total', 14, 2)->default(0);
                $t->string('status', 10)->default('issued');            // issued | canceled
                $t->string('cancel_reason', 500)->nullable();
                $t->longText('details')->nullable();                    // bill-to, notes, round-off - as printed
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['company_id', 'type', 'financial_year']);
            });
        }

        if (!Schema::hasTable('finance_note_items')) {
            Schema::create('finance_note_items', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('note_id')->index();
                $t->string('item_name', 191);
                $t->text('description')->nullable();
                $t->string('hsn', 20)->nullable();
                $t->string('unit', 20)->nullable();
                $t->decimal('quantity', 14, 3)->default(1);
                $t->decimal('rate', 14, 2)->default(0);
                $t->decimal('gst_rate', 5, 2)->default(0);
                $t->decimal('taxable', 14, 2)->default(0);
                $t->decimal('tax', 14, 2)->default(0);
                $t->unsignedInteger('field_order')->default(1);
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('finance_refunds')) {
            Schema::create('finance_refunds', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->string('number', 30);
                $t->unsignedInteger('seq');
                $t->string('financial_year', 7);
                $t->unsignedInteger('invoice_id')->index();
                $t->unsignedInteger('client_id')->nullable()->index();
                $t->unsignedInteger('project_id')->nullable();
                $t->date('refund_date');
                $t->decimal('amount', 14, 2);
                $t->string('mode', 20);
                $t->string('reference', 100)->nullable();
                $t->string('reason', 500)->nullable();
                $t->string('status', 10)->default('issued');            // issued | canceled
                $t->string('cancel_reason', 500)->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
            });
        }

        $this->menus();
    }

    private function menus(): void
    {
        if (!Schema::hasTable('sidebar_menus') || !Schema::hasTable('role_menus')) {
            return;
        }

        foreach ([['payments.index', 'finance.payments.index', 'Payments'], ['creditnotes.index', 'finance.notes.index', 'Credit / Debit Notes']] as [$old, $new, $name]) {
            foreach (DB::table('sidebar_menus')->whereIn('route', [$old, $new])->get() as $menu) {
                DB::table('sidebar_menus')->where('id', $menu->id)->update(['route' => $new, 'name' => $name, 'permission_key' => null, 'permission_rule' => null,
                    'role_rule' => null, 'module' => 'invoices', 'is_active' => 1, 'updated_at' => now()]);
                $this->grant((int) $menu->id, $menu->company_id, self::FINANCE_ROLES);
            }
        }

        // Refunds, right after the notes
        foreach (DB::table('sidebar_menus')->where('route', 'finance.notes.index')->get() as $notes) {
            if (DB::table('sidebar_menus')->where('parent_id', $notes->parent_id)->where('route', 'finance.refunds.index')->exists()) {
                continue;
            }
            DB::table('sidebar_menus')->where('parent_id', $notes->parent_id)->where('sort_order', '>', $notes->sort_order)->increment('sort_order');
            $id = DB::table('sidebar_menus')->insertGetId([
                'company_id' => $notes->company_id, 'parent_id' => $notes->parent_id, 'name' => 'Refunds', 'slug' => 'finance-refunds',
                'route' => 'finance.refunds.index', 'icon' => $notes->icon, 'level' => $notes->level, 'sort_order' => $notes->sort_order + 1,
                'is_active' => 1, 'module' => 'invoices', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->grant($id, $notes->company_id, self::FINANCE_ROLES);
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
            $ids = DB::table('sidebar_menus')->where('route', 'finance.refunds.index')->pluck('id');
            DB::table('role_menus')->whereIn('menu_id', $ids)->delete();
            DB::table('sidebar_menus')->whereIn('id', $ids)->delete();
            DB::table('sidebar_menus')->where('route', 'finance.payments.index')->update(['route' => 'payments.index', 'name' => 'Payments', 'permission_key' => 'view_payments', 'permission_rule' => 'any', 'module' => 'payments']);
            DB::table('sidebar_menus')->where('route', 'finance.notes.index')->update(['route' => 'creditnotes.index', 'name' => 'Credit Note', 'permission_key' => 'view_invoices', 'permission_rule' => 'any']);
        }

        Schema::dropIfExists('finance_refunds');
        Schema::dropIfExists('finance_note_items');
        Schema::dropIfExists('finance_notes');

        if (Schema::hasTable('payments')) {
            $have = array_values(array_filter(['client_id', 'tds_amount', 'mode', 'reference', 'receipt_number', 'receipt_seq', 'financial_year', 'canceled_at', 'cancel_reason'],
                fn ($c) => Schema::hasColumn('payments', $c)));
            if ($have) {
                Schema::table('payments', fn (Blueprint $t) => $t->dropColumn($have));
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

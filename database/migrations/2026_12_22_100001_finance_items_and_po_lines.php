<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Invoice lines from a list and from the client's PO (2026-12-15):
 *   - finance_items: the saved items / services an invoice or PO line is picked from;
 *   - crm_po_items: what a purchase order orders, line by line (quantity, rate);
 *   - invoices.crm_po_id + invoice_items.po_item_id / item_id: the PO an invoice bills and the PO line each line bills,
 *     so ordered / billed / left can be followed;
 *   - My Space -> My Expense Claims: no icon, like the entries beside it.
 * Safe to run more than once; down() takes it back (the icon stays off).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('finance_items')) {
            Schema::create('finance_items', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->string('name', 190);
                $t->text('description')->nullable();
                $t->string('hsn', 8)->nullable();
                $t->string('unit', 20)->nullable();
                $t->decimal('rate', 15, 2)->default(0);
                $t->decimal('gst', 5, 2)->default(18);
                $t->boolean('is_active')->default(true);
                $t->unsignedInteger('created_by')->nullable();
                $t->unsignedInteger('updated_by')->nullable();
                $t->timestamps();
                $t->index(['company_id', 'name']);
            });
        }

        if (!Schema::hasTable('crm_po_items')) {
            Schema::create('crm_po_items', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('po_id')->index();
                $t->unsignedBigInteger('item_id')->nullable();
                $t->unsignedInteger('sort_order')->default(0);
                $t->string('name', 190);
                $t->text('description')->nullable();
                $t->string('sac', 8)->nullable();
                $t->string('unit', 20)->nullable();
                $t->decimal('qty', 15, 3);
                $t->decimal('rate', 15, 2)->default(0);          // in the PO's currency, before tax
                $t->decimal('gst', 5, 2)->default(18);
                $t->decimal('amount', 15, 2)->default(0);
                $t->timestamps();
            });
        }

        if (Schema::hasTable('invoices') && !Schema::hasColumn('invoices', 'crm_po_id')) {
            Schema::table('invoices', fn (Blueprint $t) => $t->unsignedBigInteger('crm_po_id')->nullable()->index());
        }

        if (Schema::hasTable('invoice_items')) {
            foreach (['item_id', 'po_item_id'] as $column) {
                if (!Schema::hasColumn('invoice_items', $column)) {
                    Schema::table('invoice_items', fn (Blueprint $t) => $t->unsignedBigInteger($column)->nullable()->index());
                }
            }
        }

        if (Schema::hasTable('sidebar_menus')) {
            DB::table('sidebar_menus')->where('route', 'finance.claims.mine')->whereNotNull('icon')->update(['icon' => null, 'updated_at' => now()]);
            if (method_exists(\App\Models\User::class, 'forgetAllMenuCaches')) {
                \App\Models\User::forgetAllMenuCaches();
            }
        }
    }

    public function down(): void
    {
        foreach (['item_id', 'po_item_id'] as $column) {
            if (Schema::hasColumn('invoice_items', $column)) {
                Schema::table('invoice_items', fn (Blueprint $t) => $t->dropColumn($column));
            }
        }
        if (Schema::hasColumn('invoices', 'crm_po_id')) {
            Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn('crm_po_id'));
        }
        Schema::dropIfExists('crm_po_items');
        Schema::dropIfExists('finance_items');
    }
};

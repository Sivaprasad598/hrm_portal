<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * More than one billing company (SRS 4.2, 5.11 B): companies of the group that raise invoices besides the main one
 * (Invoice settings). Each has its own GSTIN, state, number series, banks, LUT and signatory. Accounts and invoices name theirs.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('finance_billing_entities')) {
            Schema::create('finance_billing_entities', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->string('name', 191);
                $t->text('address')->nullable();
                $t->string('phone', 60)->nullable();
                $t->string('email', 191)->nullable();
                $t->string('gstin', 15)->nullable();
                $t->string('state_code', 2);
                $t->string('prefix', 12);
                $t->unsignedTinyInteger('digits')->default(3);
                $t->text('bank')->nullable();
                $t->text('bank_foreign')->nullable();
                $t->string('lut_number', 60)->nullable();
                $t->date('lut_valid_until')->nullable();
                $t->string('signatory', 120)->nullable();
                $t->text('terms')->nullable();
                $t->boolean('active')->default(true);
                $t->timestamps();
            });
        }
        foreach (['invoices', 'client_details', 'finance_recurring_invoices'] as $table) {
            if (Schema::hasTable($table) && !Schema::hasColumn($table, 'billing_entity_id')) {
                Schema::table($table, fn (Blueprint $t) => $t->unsignedBigInteger('billing_entity_id')->nullable()->index());
            }
        }
    }

    public function down(): void
    {
        foreach (['invoices', 'client_details', 'finance_recurring_invoices'] as $table) {
            if (Schema::hasColumn($table, 'billing_entity_id')) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn('billing_entity_id'));
            }
        }
        Schema::dropIfExists('finance_billing_entities');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Invoices for clients abroad and as the CRM document asks (SRS 5.11 / 5.12): invoice type and currency, discount and project
 * per line, other charges, the PO milestone billed; payments with the rupees that reached the bank, bank charges and the split
 * over the projects. What is there already is a domestic invoice in rupees.
 */
return new class extends Migration
{
    private function add(string $table, array $columns): void
    {
        if (!Schema::hasTable($table)) {
            return;
        }
        $missing = array_filter($columns, fn ($c) => !Schema::hasColumn($table, $c), ARRAY_FILTER_USE_KEY);
        if ($missing) {
            Schema::table($table, function (Blueprint $t) use ($missing) {
                foreach ($missing as $name => $make) {
                    $make($t, $name);
                }
            });
        }
    }

    public function up(): void
    {
        $this->add('invoices', [
            'invoice_kind' => fn ($t, $c) => $t->string($c, 20)->default('domestic'),
            'currency_code' => fn ($t, $c) => $t->char($c, 3)->default('INR'),
            'other_charges' => fn ($t, $c) => $t->decimal($c, 16, 2)->default(0),
            'crm_milestone_id' => fn ($t, $c) => $t->unsignedBigInteger($c)->nullable()->index(),
            'payment_terms' => fn ($t, $c) => $t->string($c, 30)->nullable(),
        ]);
        $this->add('invoice_items', [
            'discount_text' => fn ($t, $c) => $t->string($c, 20)->nullable(),          // as typed: 10000 or 10%
            'discount_amount' => fn ($t, $c) => $t->decimal($c, 16, 2)->default(0),
            'project_id' => fn ($t, $c) => $t->unsignedInteger($c)->nullable()->index(),   // empty = the invoice's project
            'cor_id' => fn ($t, $c) => $t->unsignedBigInteger($c)->nullable()->index(),    // the change order it bills
        ]);
        $this->add('payments', [
            'inr_received' => fn ($t, $c) => $t->decimal($c, 18, 2)->nullable(),       // a foreign payment: what reached the bank
            'bank_charges' => fn ($t, $c) => $t->decimal($c, 16, 2)->default(0),       // in the invoice's currency
            'allocation' => fn ($t, $c) => $t->text($c)->nullable(),                   // {"project id": amount}, when split by hand
            'over_paid' => fn ($t, $c) => $t->boolean($c)->default(false),
        ]);
        foreach (['finance_notes', 'finance_refunds'] as $table) {
            $this->add($table, [
                'currency_code' => fn ($t, $c) => $t->char($c, 3)->default('INR'),
                'exchange_rate' => fn ($t, $c) => $t->double($c)->default(1),
            ]);
        }
        $this->add('invoice_settings', [
            'lut_number' => fn ($t, $c) => $t->string($c, 60)->nullable(),
            'lut_valid_until' => fn ($t, $c) => $t->date($c)->nullable(),
            'bank_details_foreign' => fn ($t, $c) => $t->text($c)->nullable(),
        ]);

        // the currencies an invoice can be in
        if (Schema::hasTable('currencies')) {
            $names = ['INR' => ['Rupees', '₹'], 'USD' => ['Dollars', '$'], 'EUR' => ['Euros', '€'], 'GBP' => ['Pounds', '£'], 'NZD' => ['New Zealand Dollars', 'NZ$'], 'AUD' => ['Australian Dollars', 'A$']];
            foreach (DB::table('companies')->pluck('id') as $company) {
                foreach ($names as $code => [$name, $symbol]) {
                    if (!DB::table('currencies')->where('company_id', $company)->where('currency_code', $code)->exists()) {
                        DB::table('currencies')->insert(['company_id' => $company, 'currency_name' => $name, 'currency_symbol' => $symbol, 'currency_code' => $code,
                            'exchange_rate' => 1, 'is_cryptocurrency' => 'no', 'created_at' => now(), 'updated_at' => now()]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        foreach (['invoices' => ['invoice_kind', 'currency_code', 'other_charges', 'crm_milestone_id', 'payment_terms'],
            'invoice_items' => ['discount_text', 'discount_amount', 'project_id', 'cor_id'],
            'payments' => ['inr_received', 'bank_charges', 'allocation', 'over_paid'],
            'finance_notes' => ['currency_code', 'exchange_rate'], 'finance_refunds' => ['currency_code', 'exchange_rate'],
            'invoice_settings' => ['lut_number', 'lut_valid_until', 'bank_details_foreign']] as $table => $columns) {
            $there = array_filter($columns, fn ($c) => Schema::hasColumn($table, $c));
            if ($there) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn(array_values($there)));
            }
        }
    }
};

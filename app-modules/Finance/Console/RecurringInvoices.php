<?php

namespace AppModules\Finance\Console;

use AppModules\Finance\Services\RecurringInvoices as Recurring;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Makes the recurring invoices that fell due, for every company (each morning; the Recurring Invoices page also catches up). */
class RecurringInvoices extends Command
{
    protected $signature = 'finance:recurring-invoices';

    protected $description = 'Make the invoices of recurring invoice schedules that have fallen due';

    public function handle(): int
    {
        if (!Recurring::ready()) {
            return self::SUCCESS;
        }

        $made = 0;
        foreach (DB::table('finance_recurring_invoices')->where('status', 'active')->distinct()->pluck('company_id') as $companyId) {
            $made += Recurring::catchUp((int) $companyId);
        }
        $this->info($made . ' invoices made.');

        return self::SUCCESS;
    }
}

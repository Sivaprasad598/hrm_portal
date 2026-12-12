<?php

namespace AppModules\Finance\Console;

use AppModules\Finance\Services\Expenses;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Makes the recurring expenses that fell due, for every company (each morning; the Expenses page also catches up). */
class RecurringExpenses extends Command
{
    protected $signature = 'finance:recurring-expenses';

    protected $description = 'Create the expense entries of recurring expenses that have fallen due';

    public function handle(): int
    {
        $made = 0;
        foreach (DB::table('expenses_recurring')->where('status', 'active')->distinct()->pluck('company_id') as $companyId) {
            $made += Expenses::catchUp((int) $companyId);
        }
        $this->info($made . ' expense entries made.');

        return self::SUCCESS;
    }
}

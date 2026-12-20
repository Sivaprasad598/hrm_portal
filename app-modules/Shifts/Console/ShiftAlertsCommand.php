<?php

namespace AppModules\Shifts\Console;

use App\Models\Company;
use App\Services\Attendance\ShiftResolver;
use App\Services\Leaves\LeaveApprovals;
use AppModules\Shifts\Services\ShiftAlerts;
use AppModules\Shifts\Services\ShiftRequests;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class ShiftAlertsCommand extends Command
{
    protected $signature = 'shifts:alerts';

    protected $description = 'Early arrivals to HR, not logged in to the employee, and shift requests nobody decided to the next step (bell only)';

    public function handle(): int
    {
        if (!Schema::hasTable('shift_alerts')) {
            $this->warn('shift_alerts is missing: run the migrations.');

            return self::SUCCESS;
        }

        foreach (Company::all() as $company) {
            session(['company' => $company]);
            ShiftResolver::reset();
            LeaveApprovals::reset();

            try {
                $sent = (new ShiftAlerts())->run();
                $moved = ShiftRequests::escalateDue();
                $this->info($company->company_name . ': ' . $sent['early'] . ' early, ' . $sent['late'] . ' not logged in, ' . $moved . ' requests moved on.');
            } catch (\Throwable $e) {
                report($e);
                $this->error($company->company_name . ': ' . $e->getMessage());
            }
        }

        session()->forget('company');

        return self::SUCCESS;
    }
}

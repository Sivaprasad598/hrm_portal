<?php

namespace AppModules\WorkSchedule\Console;

use AppModules\WorkSchedule\Services\WorkAlerts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Schedule & Map alerts to the bell, each morning (where the scheduler runs): every company's running tracked projects,
 * each alert to its people once (WorkAlerts::notify). Never e-mail.
 */
class WorkAlertsCommand extends Command
{
    protected $signature = 'work-schedule:alerts {--company= : only this company id}';

    protected $description = 'Schedule & Map: late projects, overdue work, leave clashes, overbooked people and blockers to the bell';

    public function handle(): int
    {
        if (!WorkAlerts::ready()) {
            $this->warn('tracker_alert_states is missing: run the migrations.');

            return self::SUCCESS;
        }

        $sent = 0;
        $companies = DB::table('companies')->when($this->option('company'), fn ($q, $id) => $q->where('id', (int) $id))->pluck('id');
        foreach ($companies as $cid) {
            $company = \App\Models\Company::find($cid);
            session(['company' => $company]);
            $projects = WorkAlerts::companyProjects((int) $cid);
            if ($projects->isNotEmpty()) {
                $sent += WorkAlerts::notify((int) $cid, WorkAlerts::build($projects));
            }
        }
        session()->forget('company');

        $this->info($sent . ' alerts sent to the bell.');

        return self::SUCCESS;
    }
}

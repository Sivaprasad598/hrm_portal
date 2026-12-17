<?php

namespace AppModules\Crm\Console;

use AppModules\Crm\Services\CalendarSync;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** CRM meetings to Outlook and Outlook meetings to the CRM (CalendarSync), every 5 minutes where switched on. */
class CalendarSyncCommand extends Command
{
    protected $signature = 'crm:calendar-sync';

    protected $description = 'CRM: sync meetings with Microsoft 365 calendars (when switched on)';

    public function handle(): int
    {
        foreach (DB::table('companies')->pluck('id') as $cid) {
            if (!CalendarSync::on((int) $cid, 'push') && !CalendarSync::on((int) $cid, 'pull')) {
                continue;
            }
            $n = (new CalendarSync((int) $cid))->run();
            $this->info("Company $cid: {$n['pushed']} put on calendars, {$n['removed']} removed, {$n['logged']} logged" . ($n['errors'] ? '; ' . implode(' | ', array_slice($n['errors'], 0, 3)) : ''));
            if ($n['errors']) {
                \AppModules\Crm\Support\CrmSettings::put(['cal.last_error' => mb_substr($n['errors'][0], 0, 250)], (int) $cid);
            }
        }

        return self::SUCCESS;
    }
}

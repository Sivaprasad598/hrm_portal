<?php

namespace AppModules\CrmEngage\Console;

use AppModules\Crm\Support\CrmSettings;
use AppModules\CrmEngage\Services\RateFeed;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** The day's currency rates, for the companies that turned it on (Sales -> Dashboard -> Targets). */
class DailyRates extends Command
{
    protected $signature = 'crm:daily-rates';

    protected $description = 'CRM: the day\'s currency rates';

    public function handle(): int
    {
        foreach (DB::table('companies')->pluck('id') as $id) {
            if (CrmSettings::get('fx.auto', '0', (int) $id) !== '1') {
                continue;
            }

            [$saved, $missing] = RateFeed::run((int) $id);
            $this->info('Company ' . $id . ': ' . count($saved) . ' rate(s) saved' . ($missing ? ', none for ' . implode(', ', $missing) : '') . '.');
        }

        return self::SUCCESS;
    }
}

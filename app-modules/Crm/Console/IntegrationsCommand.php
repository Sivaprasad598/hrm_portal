<?php

namespace AppModules\Crm\Console;

use AppModules\Crm\Services\ErpLink;
use AppModules\Crm\Services\ZohoImport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** crm:erp-push (every 5 minutes, when switched on) and crm:zoho-import (by hand: the whole import in one go). */
class IntegrationsCommand extends Command
{
    protected $signature = 'crm:integrations {what : erp-push | books-sync | zoho-import | zoho-projects} {--company=1}';

    protected $description = 'CRM: send changes to the ERP, or import from Zoho CRM';

    public function handle(): int
    {
        if ($this->argument('what') === 'books-sync') {
            foreach (DB::table('companies')->pluck('id') as $cid) {
                if (\AppModules\Crm\Services\ZohoBooks::on((int) $cid)) {
                    $this->info("Company $cid: " . json_encode((new \AppModules\Crm\Services\ZohoBooks((int) $cid))->run()));
                }
            }

            return self::SUCCESS;
        }
        if ($this->argument('what') === 'zoho-import') {
            $cid = (int) $this->option('company');
            $admin = (int) DB::table('role_user as ru')->join('roles as r', 'r.id', '=', 'ru.role_id')->where('r.name', 'admin')->min('ru.user_id');
            $this->info(json_encode((new ZohoImport($cid, $admin))->run(1000)));

            return self::SUCCESS;
        }
        foreach (DB::table('companies')->pluck('id') as $cid) {
            if (ErpLink::on((int) $cid)) {
                $n = ErpLink::push((int) $cid);
                $this->info("Company $cid: {$n['sent']} sent, {$n['failed']} failed");
            }
        }

        return self::SUCCESS;
    }
}

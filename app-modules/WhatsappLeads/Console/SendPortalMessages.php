<?php

namespace AppModules\WhatsappLeads\Console;

use AppModules\WhatsappLeads\Services\CardLeads;
use AppModules\WhatsappLeads\Services\Chat;
use AppModules\WhatsappLeads\Services\PortalMessages;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Every 5 minutes: payslip, leave, interview, invoice ... messages that are due, for companies that switched them on. */
class SendPortalMessages extends Command
{
    protected $signature = 'whatsapp:portal-messages';

    protected $description = 'Portal news on WhatsApp for employees, candidates and clients';

    public function handle(): int
    {
        foreach (DB::table('companies')->pluck('id') as $cid) {
            if (!Chat::on((int) $cid)) {
                continue;
            }

            try {
                $this->info($cid . ': ' . json_encode(CardLeads::asCompany((int) $cid, fn () => PortalMessages::run((int) $cid))));
            } catch (\Throwable $e) {
                report($e);
                $this->error($cid . ': ' . $e->getMessage());
            }
        }

        return self::SUCCESS;
    }
}

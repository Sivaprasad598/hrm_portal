<?php

namespace AppModules\WhatsappLeads\Console;

use AppModules\WhatsappLeads\Services\AutoMessages;
use AppModules\WhatsappLeads\Services\CardLeads;
use AppModules\WhatsappLeads\Services\Chat;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Every 15 minutes: the automatic WhatsApp messages that are due, for companies that switched them on. */
class SendAutoMessages extends Command
{
    protected $signature = 'whatsapp:auto-messages';

    protected $description = 'CRM: automatic WhatsApp messages (welcome, meeting reminder, quote follow-up)';

    public function handle(): int
    {
        foreach (DB::table('companies')->pluck('id') as $cid) {
            if (!Chat::on((int) $cid)) {
                continue;
            }

            try {
                $this->info($cid . ': ' . json_encode(CardLeads::asCompany((int) $cid, fn () => AutoMessages::run((int) $cid))));
            } catch (\Throwable $e) {
                report($e);
                $this->error($cid . ': ' . $e->getMessage());
            }
        }

        return self::SUCCESS;
    }
}

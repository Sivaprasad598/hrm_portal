<?php

namespace AppModules\CrmLeads\Services;

use AppModules\Crm\Support\Options;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Who a qualified lead goes to (ARO-CRM-SRS-001 3.7): the existing account's owner, else the service line's default
 * owner (CRM Settings -> Service lines), else nobody yet (the Sales Manager queue). The SLA counts working days.
 */
class Assignment
{
    public static function salesOwner(object $lead): ?int
    {
        if ($lead->client_id) {
            $owner = DB::table('client_details')->where('user_id', $lead->client_id)->value('account_owner_id');

            if ($owner && self::active((int) $owner)) {
                return (int) $owner;
            }
        }

        foreach (Questionnaire::linesOf($lead) ?: [$lead->service_line] as $line) {
            $owner = (int) (Options::find('service_line', $line)->meta['owner_id'] ?? 0);

            if ($owner && self::active($owner)) {
                return $owner;
            }
        }

        return null;
    }

    /** $days working days (Mon-Fri) after $from. */
    public static function dueAt(Carbon $from, int $days): Carbon
    {
        return $from->copy()->addWeekdays(max(1, $days));
    }

    protected static function active(int $userId): bool
    {
        return DB::table('users')->where('id', $userId)->where('status', 'active')->exists();
    }
}

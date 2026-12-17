<?php

namespace AppModules\CrmLeads\Services;

use AppModules\Crm\Support\Options;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Who a qualified lead goes to (ARO-CRM-SRS-001 3.7): the existing account's owner, else the next person in turn for the
 * service line and region (India / abroad; CRM Settings -> Service lines, added 2026-12-17), else the line's default owner,
 * else nobody yet (the Sales Manager queue). The SLA counts working days.
 */
class Assignment
{
    /** $take = false: only look (a form's suggestion); the turn moves on when the lead is actually handed over. */
    public static function salesOwner(object $lead, bool $take = true): ?int
    {
        if ($lead->client_id) {
            $owner = DB::table('client_details')->where('user_id', $lead->client_id)->value('account_owner_id');

            if ($owner && self::active((int) $owner)) {
                return (int) $owner;
            }
        }

        foreach (Questionnaire::linesOf($lead) ?: [$lead->service_line] as $line) {
            if ($next = self::inTurn((string) $line, isset($lead->country_id) ? (int) $lead->country_id : null, $take)) {
                return $next;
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

    /**
     * The next active person in turn for a line and region (round robin); the turn moves on each time. Null when the line
     * has nobody listed.
     */
    public static function inTurn(string $line, ?int $countryId, bool $take = true): ?int
    {
        $meta = Options::find('service_line', $line)->meta ?? [];
        $india = (int) DB::table('countries')->where('iso', 'IN')->value('id');
        $abroad = $countryId && $india && $countryId !== $india;
        $people = array_values(array_filter(array_map('intval', (array) ($abroad && !empty($meta['round_robin_abroad']) ? $meta['round_robin_abroad'] : ($meta['round_robin'] ?? []))),
            fn ($id) => self::active($id)));
        if (!$people) {
            return null;
        }

        $key = 'rr.' . $line . '.' . ($abroad && !empty($meta['round_robin_abroad']) ? 'abroad' : 'all');

        return DB::transaction(function () use ($key, $people, $take) {
            $row = DB::table('crm_settings')->where('company_id', company()->id)->where('key', $key)->lockForUpdate()->first();
            $last = (int) ($row->value ?? 0);
            $at = array_search($last, $people, true);
            $next = $people[$at === false ? 0 : ($at + 1) % count($people)];
            if (!$take) {
                return $next;
            }
            \AppModules\Crm\Support\CrmSettings::put([$key => (string) $next]);

            return $next;
        });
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

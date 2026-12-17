<?php

namespace AppModules\CrmDelivery\Services;

use AppModules\Crm\Support\Options;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What a project made from a PO knows already: currency, software version, environment, security level, outsourcing and the cost budget (SRS 5.6). */
class Prefill
{
    public static function fromPo(int $projectId, object $po): void
    {
        if (!Schema::hasColumn('crm_project_details', 'currency')) {
            return;
        }
        $d = DB::table('crm_project_details')->where('project_id', $projectId)->first();
        if (!$d) {
            return;
        }

        if ($po->opportunity_id && $d->handoff_status === 'open') {
            Phases::fromAnswers($projectId, (int) $po->opportunity_id, $d->service_line);
        }

        $set = ['currency' => $d->currency ?: $po->currency, 'exchange_rate' => $d->exchange_rate ?: $po->exchange_rate];
        $answers = [];
        if ($po->opportunity_id) {
            $rows = DB::table('crm_opportunity_answers')->where('opportunity_id', $po->opportunity_id)->when($d->service_line, fn ($q) => $q->where('line', $d->service_line))->get(['question', 'value']);
            foreach ($rows as $a) {
                $answers[$a->question] = is_string($v = json_decode((string) $a->value, true) ?? $a->value) || is_int($v) ? trim((string) $v) : '';
            }
        }

        $version = $answers['version'] ?? '';
        $set['software_version'] = self::option('software_version', $d->service_line === 'revit' && $version !== '' ? 'Revit ' . $version : $version);
        $set['environment'] = self::option('environment_standard', $answers['environment'] ?? '');
        $level = strtolower($answers['security'] ?? '');
        $set['security_level'] = isset(Delivery::SECURITY[$level]) ? $level : null;

        $quote = $po->quote_id ? DB::table('crm_quotes')->where('id', $po->quote_id)->first(['cost_internal', 'cost_outsource', 'currency', 'exchange_rate']) : null;
        if ($quote && $quote->cost_internal !== null) {
            $rate = $quote->currency === 'INR' ? 1 : (float) ($quote->exchange_rate ?: $po->exchange_rate ?: 0);
            if ($rate > 0 && (float) $quote->cost_internal + (float) $quote->cost_outsource > 0) {
                $set['budget_cost'] = round(((float) $quote->cost_internal + (float) $quote->cost_outsource) * $rate, 2);
            }
        }

        // only what is still empty
        $set = array_filter($set, fn ($v, $k) => $v !== null && $v !== '' && ($d->$k === null || $d->$k === ''), ARRAY_FILTER_USE_BOTH);
        if ($set) {
            DB::table('crm_project_details')->where('project_id', $projectId)->update($set);
        }
    }

    /** A PO's value in the currency of a project it also pays for. */
    public static function value(object $po, int $projectId): float
    {
        $d = Schema::hasColumn('crm_project_details', 'currency') ? DB::table('crm_project_details')->where('project_id', $projectId)->first(['currency', 'exchange_rate']) : null;
        $to = $d && $d->currency ? $d->currency : $po->currency;
        if ($to === $po->currency) {
            return (float) $po->value;
        }
        $inr = (float) $po->value * ($po->currency === 'INR' ? 1 : (float) ($po->exchange_rate ?: 1));

        return round($to === 'INR' ? $inr : $inr / ((float) $d->exchange_rate ?: 1), 2);
    }

    private static function option(string $list, string $label): ?string
    {
        return $label === '' ? null : (collect(Options::pairs($list))->search(fn ($l) => strcasecmp($l, $label) === 0) ?: null);
    }
}

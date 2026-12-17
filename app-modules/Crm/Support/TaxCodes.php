<?php

namespace AppModules\Crm\Support;

use Illuminate\Support\Facades\DB;

/** GST rates (CRM Settings -> Lists -> GST rates) and the SAC code of a service line (CRM Settings -> Service lines). */
class TaxCodes
{
    public const SAC = '998313';

    /** The rates to offer on a form, lowest first; $also = rates already on the record, kept even when switched off since. */
    public static function rates(...$also): array
    {
        $on = Options::of('gst_rate')->pluck('value')->filter(fn ($v) => is_numeric($v))->all() ?: [0, 5, 12, 18, 28];
        $all = array_unique(array_map('floatval', array_merge($on, array_filter($also, 'is_numeric'))));
        sort($all);

        return array_map(fn ($r) => floor($r) === $r ? (int) $r : $r, $all);
    }

    /** A rate from a form: one of the list (also one switched off, so an old record keeps its rate), else 18. */
    public static function rate($value): float
    {
        $known = Options::of('gst_rate', false)->pluck('value')->filter(fn ($v) => is_numeric($v))->map(fn ($v) => (float) $v)->all();

        return is_numeric($value) && in_array((float) $value, $known ?: [0.0, 5.0, 12.0, 18.0, 28.0], true) ? (float) $value : 18.0;
    }

    public static function sac(?string $serviceLine = null): string
    {
        $own = $serviceLine ? (Options::find('service_line', $serviceLine)->meta['sac'] ?? null) : null;

        return (string) ($own ?: CrmSettings::get('quote.sac', self::SAC));
    }

    /** By the project's Division (project type). */
    public static function sacOfProject(int $projectId): string
    {
        $type = (int) DB::table('projects')->where('id', $projectId)->value('project_type_id');
        $line = $type ? Options::of('service_line', false)->first(fn ($l) => in_array($type, array_map('intval', $l->meta['project_types'] ?? []), true)) : null;

        return self::sac($line->value ?? null);
    }

    /** By the deal the purchase order was won with. */
    public static function sacOfPo(int $poId): string
    {
        return self::sac(DB::table('crm_purchase_orders as p')->join('crm_opportunities as o', 'o.id', '=', 'p.opportunity_id')->where('p.id', $poId)->value('o.service_line'));
    }
}

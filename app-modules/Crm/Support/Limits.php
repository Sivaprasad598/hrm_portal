<?php

namespace AppModules\Crm\Support;

/** The numbers of the sales rules that an admin can change (CRM Settings -> General): setting => [label, min, max, when not set]. */
class Limits
{
    public const STAGES = [
        'stage.discover' => ['Discover', 0, 100, 20],
        'stage.solve' => ['Solve', 0, 100, 40],
        'stage.propose' => ['Propose', 0, 100, 60],
        'stage.negotiate' => ['Negotiate', 0, 100, 80],
    ];

    public const DAYS = [
        'quote.validity_days' => ['A new quote is valid for (days)', 1, 365, 30],
        'quote.reminder_days' => ['Quote validity reminder (days before)', 1, 60, 5],
        'po.expiry_days' => ['PO expiry reminder (days before)', 1, 180, 30],
        'empanelment.reminder_days' => ['Vendor renewal and certificate reminder (days before)', 1, 180, 30],
        'lifecycle.dormant_months' => ['Account is Dormant after (months without a PO or project)', 1, 36, 6],
        'lifecycle.at_risk_overdue_days' => ['Account is At risk when an invoice is overdue by (days)', 1, 365, 60],
    ];

    /** The form's field name: dots are not allowed in one. */
    public static function field(string $key): string
    {
        return str_replace('.', '_', $key);
    }

    /** @return array{0: array, 1: array} values to save, errors by field; a field not posted is left alone */
    public static function read(\Illuminate\Http\Request $request): array
    {
        $values = $errors = [];

        foreach (self::STAGES + self::DAYS as $key => [, $min, $max]) {
            $field = self::field($key);
            $v = $request->input($field);

            if ($v === null && !$request->has($field)) {
                continue;
            }

            if (!is_numeric($v) || $v < $min || $v > $max) {
                $errors[$field] = "Between $min and $max.";
            }

            $values[$key] = (int) $v;
        }

        return [$values, $errors];
    }
}

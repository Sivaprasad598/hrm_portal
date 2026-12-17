<?php

namespace AppModules\Finance\Services;

use AppModules\Crm\Support\TaxCodes;

/** GST rates and SAC codes for invoices: from the CRM settings where that module is installed, else the usual ones. */
class GstRates
{
    public static function all(...$also): array
    {
        return class_exists(TaxCodes::class) ? TaxCodes::rates(...$also) : GstInvoice::RATES;
    }

    public static function pick($value, float $else = 18.0): float
    {
        if (!is_numeric($value)) {
            return $else;
        }
        $rate = class_exists(TaxCodes::class) ? TaxCodes::rate($value) : (in_array((float) $value, array_map('floatval', GstInvoice::RATES), true) ? (float) $value : 18.0);

        return $rate === (float) $value ? $rate : $else;
    }

    public static function sacOfProject(?int $projectId): string
    {
        return $projectId && class_exists(TaxCodes::class) ? TaxCodes::sacOfProject($projectId) : '998313';
    }

    public static function sacOfPo(int $poId): string
    {
        return class_exists(TaxCodes::class) ? TaxCodes::sacOfPo($poId) : '998313';
    }
}

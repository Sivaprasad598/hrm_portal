<?php

namespace AppModules\Crm\Support;

/** Amounts on the sales pages: rupees in lakh grouping (14,13,038), other currencies in thousands. */
class Money
{
    public static function num($value, int $decimals = 0, ?string $currency = 'INR'): string
    {
        $value = (float) $value;
        if (!in_array(strtoupper((string) ($currency ?: 'INR')), ['INR', '₹'], true)) {
            return number_format($value, $decimals);
        }
        $plain = number_format(abs($value), $decimals, '.', '');
        [$whole, $part] = array_pad(explode('.', $plain, 2), 2, null);
        if (strlen($whole) > 3) {
            $whole = preg_replace('/\B(?=(\d{2})+$)/', ',', substr($whole, 0, -3)) . ',' . substr($whole, -3);
        }

        return ($value < 0 && (float) $plain > 0 ? '-' : '') . $whole . ($part !== null ? '.' . $part : '');
    }
}

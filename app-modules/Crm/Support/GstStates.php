<?php

namespace AppModules\Crm\Support;

/** Indian states / UTs with their GST state codes, and the GSTIN check (same list as Finance -> Invoices). */
class GstStates
{
    public const STATES = [
        '01' => 'Jammu & Kashmir', '02' => 'Himachal Pradesh', '03' => 'Punjab', '04' => 'Chandigarh', '05' => 'Uttarakhand',
        '06' => 'Haryana', '07' => 'Delhi', '08' => 'Rajasthan', '09' => 'Uttar Pradesh', '10' => 'Bihar', '11' => 'Sikkim',
        '12' => 'Arunachal Pradesh', '13' => 'Nagaland', '14' => 'Manipur', '15' => 'Mizoram', '16' => 'Tripura', '17' => 'Meghalaya',
        '18' => 'Assam', '19' => 'West Bengal', '20' => 'Jharkhand', '21' => 'Odisha', '22' => 'Chhattisgarh', '23' => 'Madhya Pradesh',
        '24' => 'Gujarat', '26' => 'Dadra & Nagar Haveli and Daman & Diu', '27' => 'Maharashtra', '29' => 'Karnataka', '30' => 'Goa',
        '31' => 'Lakshadweep', '32' => 'Kerala', '33' => 'Tamil Nadu', '34' => 'Puducherry', '35' => 'Andaman & Nicobar Islands',
        '36' => 'Telangana', '37' => 'Andhra Pradesh', '38' => 'Ladakh', '97' => 'Other Territory',
    ];

    /** GST state code -> the two-letter code Zoho Books uses for place of supply (2026-12-17). */
    public const ABBR = ['01' => 'JK', '02' => 'HP', '03' => 'PB', '04' => 'CH', '05' => 'UK', '06' => 'HR', '07' => 'DL', '08' => 'RJ', '09' => 'UP', '10' => 'BR', '11' => 'SK',
        '12' => 'AR', '13' => 'NL', '14' => 'MN', '15' => 'MZ', '16' => 'TR', '17' => 'ML', '18' => 'AS', '19' => 'WB', '20' => 'JH', '21' => 'OD', '22' => 'CG', '23' => 'MP',
        '24' => 'GJ', '26' => 'DN', '27' => 'MH', '29' => 'KA', '30' => 'GA', '31' => 'LD', '32' => 'KL', '33' => 'TN', '34' => 'PY', '35' => 'AN', '36' => 'TS', '37' => 'AP', '38' => 'LA', '97' => 'OT'];

    public const GSTIN = '/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/';

    /** The code for a state written by name ("Andhra Pradesh" -> "37"). */
    public static function codeFor(?string $name): ?string
    {
        $name = mb_strtolower(trim((string) $name));

        if ($name === '') {
            return null;
        }

        foreach (self::STATES as $code => $state) {
            if (mb_strtolower($state) === $name || str_replace('&', 'and', mb_strtolower($state)) === $name) {
                return $code;
            }
        }

        return null;
    }

    public static function validGstin(?string $gstin): bool
    {
        return (bool) preg_match(self::GSTIN, strtoupper(trim((string) $gstin)));
    }
}

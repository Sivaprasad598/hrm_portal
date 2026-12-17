<?php

namespace AppModules\CrmEngage\Services;

use AppModules\Crm\Support\CrmSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * The day's currency rates (SRS 6.5) into the crm settings fx.<CODE> (INR for one unit), from the European Central Bank's
 * reference rates by frankfurter.dev: free, no key, and only the currency code is sent. A currency it does not have
 * (AED ...) keeps the rate typed in. Daily when the setting fx.auto is on, or with the button on the Targets page.
 */
class RateFeed
{
    public const URL = 'https://api.frankfurter.dev/v1/latest';

    /** @return array{0: array<string, float>, 1: string[], 2: ?string} rates saved, codes without a rate, the date of the rates */
    public static function run(int $companyId): array
    {
        $saved = $missing = [];
        $date = null;
        $codes = DB::table('crm_options')->where('company_id', $companyId)->where('list', 'currency')->where('is_active', 1)->where('value', '!=', 'INR')->pluck('value');

        foreach ($codes as $code) {
            try {
                $r = Http::timeout(15)->acceptJson()->get(self::URL, ['base' => $code, 'symbols' => 'INR']);
                $rate = $r->successful() ? (float) $r->json('rates.INR') : 0.0;
            } catch (\Throwable $e) {
                $rate = 0.0;
            }

            if ($rate <= 0) {
                $missing[] = (string) $code;
                continue;
            }

            $saved[$code] = round($rate, 4);
            $date = $r->json('date') ?: $date;
        }

        if ($saved) {
            CrmSettings::put(collect($saved)->mapWithKeys(fn ($v, $k) => ['fx.' . $k => $v])->all() + ['fx.date' => $date], $companyId);
        }

        return [$saved, $missing, $date];
    }
}

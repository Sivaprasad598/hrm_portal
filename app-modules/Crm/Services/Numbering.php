<?php

namespace AppModules\Crm\Services;

use AppModules\Crm\Support\CrmSettings;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Record numbers: LD-26-0001, TN-26-0001, OPP-26-0001, QT-26-0001, PO-26-0001, ARO-TK26-487.
 *
 * The format is a setting ("number.<series>"): {YY} = the financial year it falls in (April to March,
 * "26" for Apr 2026 - Mar 2027), {###} / {####} = the number, padded to that many digits, {LINE} = the
 * service line's prefix (TK, GS, RV). A series resets each financial year unless "number.<series>.reset"
 * is 0. The counter row is locked while the number is taken, so two people saving at once never get the
 * same number; call it inside the transaction that saves the record.
 */
class Numbering
{
    public const SERIES = [
        'lead' => 'Leads',
        'tender' => 'Tenders',
        'opportunity' => 'Opportunities',
        'quote' => 'Quotes',
        'po' => 'Purchase orders',
        'project' => 'Projects (per service line)',
    ];

    /** "26" for any date from 1 Apr 2026 to 31 Mar 2027. */
    public static function financialYear(Carbon $date): string
    {
        return sprintf('%02d', ($date->month >= 4 ? $date->year : $date->year - 1) % 100);
    }

    /** Take the next number. $line = the service line's prefix, for the project series. */
    public static function next(string $series, ?Carbon $date = null, ?string $line = null, ?int $companyId = null): string
    {
        $companyId ??= (int) company()->id;
        $date ??= now();
        [$key, $period] = self::counter($series, $date, $line, $companyId);

        return DB::transaction(function () use ($series, $key, $period, $companyId, $date, $line) {
            DB::table('crm_number_series')->insertOrIgnore(['company_id' => $companyId, 'series' => $key, 'period' => $period,
                'last_number' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $row = DB::table('crm_number_series')->where(['company_id' => $companyId, 'series' => $key, 'period' => $period])->lockForUpdate()->first();
            $number = (int) $row->last_number + 1;
            DB::table('crm_number_series')->where('id', $row->id)->update(['last_number' => $number, 'updated_at' => now()]);

            return self::format($series, $number, $date, $line, $companyId);
        });
    }

    /** What the next number would be, without taking it. */
    public static function peek(string $series, ?Carbon $date = null, ?string $line = null, ?int $companyId = null): string
    {
        $companyId ??= (int) company()->id;
        $date ??= now();
        [$key, $period] = self::counter($series, $date, $line, $companyId);
        $last = (int) DB::table('crm_number_series')->where(['company_id' => $companyId, 'series' => $key, 'period' => $period])->value('last_number');

        return self::format($series, $last + 1, $date, $line, $companyId);
    }

    /** Set where a series carries on from (the next number will be $next). Never moves it back below a number given. */
    public static function startAt(string $series, int $next, ?Carbon $date = null, ?string $line = null): void
    {
        $companyId = (int) company()->id;
        $date ??= now();
        [$key, $period] = self::counter($series, $date, $line, $companyId);
        $current = (int) DB::table('crm_number_series')->where(['company_id' => $companyId, 'series' => $key, 'period' => $period])->value('last_number');

        if ($next - 1 < $current) {
            throw new \InvalidArgumentException('Numbers up to ' . $current . ' are already given; the next one cannot be lower than ' . ($current + 1) . '.');
        }

        DB::table('crm_number_series')->updateOrInsert(['company_id' => $companyId, 'series' => $key, 'period' => $period],
            ['last_number' => $next - 1, 'updated_at' => now()]);
    }

    public static function format(string $series, int $number, Carbon $date, ?string $line = null, ?int $companyId = null): string
    {
        $format = (string) CrmSettings::get('number.' . $series, strtoupper(substr($series, 0, 3)) . '-{YY}-{####}', $companyId);
        $out = str_replace(['{YY}', '{LINE}'], [self::financialYear($date), strtoupper((string) $line)], $format);

        return preg_replace_callback('/\{(#+)\}/', fn ($m) => str_pad((string) $number, strlen($m[1]), '0', STR_PAD_LEFT), $out);
    }

    /** @return array{0: string, 1: string} the counter's series key and period */
    protected static function counter(string $series, Carbon $date, ?string $line, int $companyId): array
    {
        $key = $series === 'project' ? 'project:' . strtoupper((string) $line) : $series;

        if ($series === 'project' && !$line) {
            throw new \InvalidArgumentException('A project number needs the service line prefix.');
        }

        $resets = (string) CrmSettings::get('number.' . $series . '.reset', '1', $companyId) !== '0';

        return [$key, $resets ? self::financialYear($date) : ''];
    }
}

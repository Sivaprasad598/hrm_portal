<?php

namespace AppModules\CrmEngage\Services;

use AppModules\Crm\Support\CrmSettings;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Quarterly sales targets (SRS 5.14): one amount per sales person per financial-year quarter (April-March;
 * Q1 = Apr-Jun ... Q4 = Jan-Mar). Achieved = the purchase orders (before tax) dated in the quarter and credited to the person;
 * a foreign PO counts at its own rate, the one of the PO date. Without the Purchase Orders module: the leads they converted.
 * Targets, leads and other foreign values count at the rate set on the Targets page (crm setting fx.<CODE> = INR for 1 unit).
 */
class Targets
{
    public static function fyOf(Carbon $d): int
    {
        return $d->month >= 4 ? $d->year : $d->year - 1;
    }

    public static function quarterOf(Carbon $d): int
    {
        return [1 => 4, 2 => 4, 3 => 4, 4 => 1, 5 => 1, 6 => 1, 7 => 2, 8 => 2, 9 => 2, 10 => 3, 11 => 3, 12 => 3][$d->month];
    }

    /** @return array{0: Carbon, 1: Carbon} first and last day (company time) */
    public static function range(int $fy, int $quarter): array
    {
        $month = [1 => 4, 2 => 7, 3 => 10, 4 => 1][$quarter];
        $start = Carbon::create($quarter === 4 ? $fy + 1 : $fy, $month, 1, 0, 0, 0, company()->timezone);

        return [$start, $start->copy()->addMonths(3)->subDay()->endOfDay()];
    }

    public static function label(int $fy, int $quarter): string
    {
        [$s, $e] = self::range($fy, $quarter);

        return 'Q' . $quarter . ' FY ' . $fy . '-' . substr((string) ($fy + 1), 2) . ' (' . $s->translatedFormat('M') . '-' . $e->translatedFormat('M Y') . ')';
    }

    public static function current(): array
    {
        $now = now(company()->timezone);

        return [self::fyOf($now), self::quarterOf($now)];
    }

    /** INR for one unit of a currency; null when no rate is set (the value is then left out and counted). */
    public static function rate(?string $currency): ?float
    {
        $currency = strtoupper((string) ($currency ?: 'INR'));

        if ($currency === 'INR') {
            return 1.0;
        }

        $rate = (float) CrmSettings::get('fx.' . $currency, 0);

        return $rate > 0 ? $rate : null;
    }

    public static function inr(?float $amount, ?string $currency): ?float
    {
        $rate = self::rate($currency);

        return $amount === null || $rate === null ? null : $amount * $rate;
    }

    /**
     * Achieved per person in a date range, in INR: their POs by PO date (cancelled ones and ones Finance rejected left out).
     *
     * @return array<int, array{value: float, count: int, unpriced: int}>
     */
    public static function achieved(array $userIds, Carbon $from, Carbon $to): array
    {
        $out = [];

        if (!$userIds) {
            return $out;
        }

        if (self::fromPos()) {
            $pos = DB::table('crm_purchase_orders')->where('company_id', company()->id)->whereNull('deleted_at')->where('status', '!=', 'cancelled')
                ->where('verification', '!=', 'rejected')->whereIn('bd_member_id', $userIds)
                ->whereBetween('po_date', [$from->toDateString(), $to->toDateString()])->get(['bd_member_id', 'value', 'currency', 'exchange_rate']);

            foreach ($pos as $p) {
                $o = &$out[(int) $p->bd_member_id];
                $o ??= ['value' => 0.0, 'count' => 0, 'unpriced' => 0];
                $o['count']++;
                $inr = ($p->currency ?: 'INR') === 'INR' ? (float) $p->value : ((float) $p->exchange_rate > 0 ? round((float) $p->value * (float) $p->exchange_rate, 2)
                    : self::inr((float) $p->value, $p->currency));
                $inr === null ? $o['unpriced']++ : $o['value'] += $inr;
                unset($o);
            }

            return $out;
        }

        $rows = DB::table('crm_leads')->where('company_id', company()->id)->whereNull('deleted_at')->where('status', 'converted')
            ->whereIn('owner_id', $userIds)
            ->whereBetween('converted_at', [$from->copy()->setTimezone(config('app.timezone')), $to->copy()->setTimezone(config('app.timezone'))])
            ->get(['owner_id', 'estimated_value', 'currency']);

        foreach ($rows as $r) {
            $o = &$out[(int) $r->owner_id];
            $o ??= ['value' => 0.0, 'count' => 0, 'unpriced' => 0];
            $o['count']++;
            $inr = self::inr($r->estimated_value !== null ? (float) $r->estimated_value : null, $r->currency);
            $inr === null ? $o['unpriced']++ : $o['value'] += $inr;
            unset($o);
        }

        return $out;
    }

    /** Are purchase orders what counts (the module is there)? */
    public static function fromPos(): bool
    {
        return class_exists(\AppModules\CrmPurchaseOrders\Services\PurchaseOrders::class) && \Illuminate\Support\Facades\Schema::hasTable('crm_purchase_orders');
    }

    /** The targets of a quarter, user id => row. */
    public static function of(int $fy, int $quarter): array
    {
        return DB::table('crm_targets')->where('company_id', company()->id)->where('fy', $fy)->where('quarter', $quarter)
            ->get()->keyBy('user_id')->all();
    }

    /** People a target can be set for: those who can own leads (sales roles), plus anyone who already has a target. */
    public static function people(): \Illuminate\Support\Collection
    {
        $withTargets = DB::table('crm_targets')->where('company_id', company()->id)->pluck('user_id')->all();

        return DB::table('users as u')->join('role_user as ru', 'ru.user_id', '=', 'u.id')->join('roles as r', 'r.id', '=', 'ru.role_id')
            ->where('u.company_id', company()->id)->where('u.status', 'active')
            ->where(fn ($q) => $q->whereIn('r.name', ['bd_sales', 'bd_master', 'bd_sdr'])->orWhereIn('u.id', $withTargets ?: [0]))
            ->select('u.id', 'u.name')->distinct()->orderBy('u.name')->get();
    }
}

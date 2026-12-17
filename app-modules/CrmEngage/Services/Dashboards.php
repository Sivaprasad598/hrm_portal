<?php

namespace AppModules\CrmEngage\Services;

use AppModules\Crm\Support\CrmSettings;
use AppModules\Crm\Support\Options;
use AppModules\CrmLeads\Services\Leads;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Sales dashboards (SRS 6.3): lead source quality, the team, and "my performance". Read-only figures from leads,
 * activities and meetings; the scope is everyone (all) or only one person's own records (owned).
 * A lead counts as "qualified" once it reached Qualified (a hand-off was made) or was converted.
 */
class Dashboards
{
    /** Leads of the period, scoped. */
    protected static function leads(?int $onlyUser, Carbon $from, Carbon $to)
    {
        return DB::table('crm_leads as l')->where('l.company_id', company()->id)->whereNull('l.deleted_at')->whereNull('l.merged_into_id')
            ->whereBetween('l.created_at', [$from->copy()->setTimezone(config('app.timezone')), $to->copy()->setTimezone(config('app.timezone'))])
            ->when($onlyUser, fn ($q) => $q->where(fn ($w) => $w->where('l.owner_id', $onlyUser)->orWhere('l.sdr_id', $onlyUser)));
    }

    protected static function qualifiedSql(): string
    {
        return "(l.handoff_at IS NOT NULL OR l.status IN ('qualified','converted'))";
    }

    /** Source quality: leads, qualified %, converted and their value, by a column (source / procurement_type / service_line). */
    public static function quality(string $by, ?int $onlyUser, Carbon $from, Carbon $to): array
    {
        $column = in_array($by, ['source', 'procurement_type', 'service_line', 'campaign', 'utm_source'], true) ? $by : 'source';
        $rows = self::leads($onlyUser, $from, $to)
            ->groupBy('l.' . $column)
            ->selectRaw('l.' . $column . ' as k, count(*) as leads, SUM(' . self::qualifiedSql() . ') as qualified, '
                . "SUM(l.status = 'converted') as converted, SUM(l.status = 'disqualified') as disqualified, AVG(l.fit_score) as fit")
            ->get();

        $values = self::leads($onlyUser, $from, $to)->where('l.status', 'converted')->get(['l.' . $column . ' as k', 'l.estimated_value', 'l.currency'])
            ->groupBy('k')->map(fn ($g) => $g->sum(fn ($r) => Targets::inr($r->estimated_value !== null ? (float) $r->estimated_value : null, $r->currency) ?? 0));

        $list = $column === 'source' ? 'lead_source' : ($column === 'service_line' ? 'service_line' : ($column === 'procurement_type' ? 'procurement_type' : null));

        return $rows->map(fn ($r) => [
            'key' => (string) $r->k,
            'label' => $list ? (Options::label($list, $r->k) ?: ($r->k ?: 'Not set')) : ($r->k ?: 'Not set'),
            'leads' => (int) $r->leads, 'qualified' => (int) $r->qualified, 'converted' => (int) $r->converted, 'disqualified' => (int) $r->disqualified,
            'rate' => $r->leads ? round($r->qualified / $r->leads * 100) : 0, 'fit' => (int) round((float) $r->fit),
            'value' => (float) ($values[$r->k] ?? 0),
        ])->sortByDesc('leads')->values()->all();
    }

    /** Headline numbers for the period. */
    public static function headline(?int $onlyUser, Carbon $from, Carbon $to): array
    {
        $base = self::leads($onlyUser, $from, $to);
        $leads = (clone $base)->count();
        $qualified = (int) (clone $base)->whereRaw(self::qualifiedSql())->count();
        $converted = (clone $base)->where('l.status', 'converted')->get(['l.estimated_value', 'l.currency']);
        $open = DB::table('crm_leads as l')->where('l.company_id', company()->id)->whereNull('l.deleted_at')->whereIn('l.status', Leads::OPEN)
            ->when($onlyUser, fn ($q) => $q->where('l.owner_id', $onlyUser));
        $today = now(company()->timezone)->toDateString();

        return [
            'leads' => $leads, 'qualified' => $qualified, 'rate' => $leads ? round($qualified / $leads * 100) : 0,
            'converted' => $converted->count(),
            'converted_value' => $converted->sum(fn ($r) => Targets::inr($r->estimated_value !== null ? (float) $r->estimated_value : null, $r->currency) ?? 0),
            'open' => (clone $open)->count(),
            'open_value' => (clone $open)->get(['l.estimated_value', 'l.currency'])->sum(fn ($r) => Targets::inr($r->estimated_value !== null ? (float) $r->estimated_value : null, $r->currency) ?? 0),
            'overdue' => (clone $open)->where('l.next_action_date', '<', $today)->count(),
            'stale' => (clone $open)->where('l.next_action_date', '<', now(company()->timezone)->subDays((int) CrmSettings::get('followup_stale_days', 3))->toDateString())->count(),
        ];
    }

    /** Open leads by status (the funnel as it stands). */
    public static function funnel(?int $onlyUser): array
    {
        $counts = DB::table('crm_leads as l')->where('l.company_id', company()->id)->whereNull('l.deleted_at')->whereIn('l.status', Leads::OPEN)
            ->when($onlyUser, fn ($q) => $q->where('l.owner_id', $onlyUser))
            ->groupBy('l.status')->selectRaw('l.status, count(*) as n')->pluck('n', 'status')->all();

        return collect(Leads::OPEN)->map(fn ($s) => ['status' => $s, 'label' => Leads::STATUSES[$s][0], 'colour' => Leads::STATUSES[$s][1], 'n' => (int) ($counts[$s] ?? 0)])->all();
    }

    /** Leads added per month, the last 6 months. */
    public static function trend(?int $onlyUser): array
    {
        $tz = company()->timezone;
        $start = now($tz)->startOfMonth()->subMonths(5);
        $rows = DB::table('crm_leads as l')->where('l.company_id', company()->id)->whereNull('l.deleted_at')
            ->where('l.created_at', '>=', $start->copy()->setTimezone(config('app.timezone')))
            ->when($onlyUser, fn ($q) => $q->where(fn ($w) => $w->where('l.owner_id', $onlyUser)->orWhere('l.sdr_id', $onlyUser)))
            ->get(['l.created_at', 'l.status', 'l.handoff_at']);
        $out = [];

        for ($m = $start->copy(); $m->lte(now($tz)); $m->addMonth()) {
            $key = $m->format('Y-m');
            $in = $rows->filter(fn ($r) => Carbon::parse($r->created_at)->timezone($tz)->format('Y-m') === $key);
            $out[] = ['label' => $m->translatedFormat('M'), 'leads' => $in->count(),
                'qualified' => $in->filter(fn ($r) => $r->handoff_at || in_array($r->status, ['qualified', 'converted'], true))->count()];
        }

        return $out;
    }

    /** Per sales person: open leads, overdue, activities and meetings (last 30 days), converted this quarter vs target. */
    public static function team(?int $onlyUser = null): array
    {
        [$fy, $q] = Targets::current();
        [$qs, $qe] = Targets::range($fy, $q);
        $people = Targets::people();

        if ($onlyUser) {
            $people = $people->where('id', $onlyUser)->values();

            if ($people->isEmpty()) {
                $people = DB::table('users')->where('id', $onlyUser)->get(['id', 'name']);
            }
        }

        $ids = $people->pluck('id')->map(fn ($id) => (int) $id)->all();
        $today = now(company()->timezone)->toDateString();
        $since = now()->subDays(30);

        $open = DB::table('crm_leads')->where('company_id', company()->id)->whereNull('deleted_at')->whereIn('status', Leads::OPEN)->whereIn('owner_id', $ids ?: [0])
            ->groupBy('owner_id')->selectRaw("owner_id, count(*) as n, SUM(next_action_date < ?) as overdue", [$today])->get()->keyBy('owner_id');
        $acts = DB::table('crm_activities')->where('company_id', company()->id)->whereNull('deleted_at')->whereIn('created_by', $ids ?: [0])
            ->where('happened_at', '>=', $since)->groupBy('created_by')->selectRaw('created_by, count(*) as n')->pluck('n', 'created_by');
        $meet = DB::table('crm_meetings')->where('company_id', company()->id)->where('status', 'done')->whereIn('organiser_id', $ids ?: [0])
            ->where('starts_at', '>=', $since)->groupBy('organiser_id')->selectRaw('organiser_id, count(*) as n')->pluck('n', 'organiser_id');
        $achieved = Targets::achieved($ids, $qs, $qe);
        $targets = Targets::of($fy, $q);

        return $people->map(function ($p) use ($open, $acts, $meet, $achieved, $targets) {
            $target = isset($targets[$p->id]) ? Targets::inr((float) $targets[$p->id]->amount, $targets[$p->id]->currency) : null;
            $got = $achieved[$p->id]['value'] ?? 0.0;

            return ['id' => (int) $p->id, 'name' => $p->name, 'open' => (int) ($open[$p->id]->n ?? 0), 'overdue' => (int) ($open[$p->id]->overdue ?? 0),
                'activities' => (int) ($acts[$p->id] ?? 0), 'meetings' => (int) ($meet[$p->id] ?? 0),
                'converted' => (int) ($achieved[$p->id]['count'] ?? 0), 'achieved' => $got, 'target' => $target,
                'pct' => $target ? (int) round($got / $target * 100) : null];
        })->all();
    }

    public static function money(float $v): string
    {
        if ($v >= 10000000) {
            return '₹' . rtrim(rtrim(number_format($v / 10000000, 2), '0'), '.') . ' Cr';
        }

        if ($v >= 100000) {
            return '₹' . rtrim(rtrim(number_format($v / 100000, 2), '0'), '.') . ' L';
        }

        return '₹' . \AppModules\Crm\Support\Money::num($v);
    }
}

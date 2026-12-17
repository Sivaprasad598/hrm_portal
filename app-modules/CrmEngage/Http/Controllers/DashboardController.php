<?php

namespace AppModules\CrmEngage\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Http\Controllers\CrmBaseController;
use AppModules\Crm\Services\CrmAccess;
use AppModules\Crm\Support\CrmSettings;
use AppModules\Crm\Support\Options;
use AppModules\CrmEngage\Services\Dashboards;
use AppModules\CrmEngage\Services\SalesFigures;
use AppModules\CrmEngage\Services\Targets;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Sales -> Dashboard: overview, lead source quality, team (SRS 6.3), and the quarterly targets (SRS 5.14).
 * view_crm_dashboards: all = the whole team, owned = only my own figures. manage_crm_targets sets the targets.
 */
class DashboardController extends CrmBaseController
{
    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'Sales Dashboard';

        $this->middleware(function ($request, $next) {
            abort_403(self::scope() === 'none');

            return $next($request);
        });
    }

    public static function scope(): string
    {
        $level = CrmAccess::level('view_crm_dashboards');

        return $level === 'all' ? 'all' : (in_array($level, ['owned', 'both', 'added'], true) ? 'owned' : 'none');
    }

    /** @return array{0: Carbon, 1: Carbon, 2: string} */
    protected function period(Request $request): array
    {
        $tz = company()->timezone;
        $now = now($tz);
        [$fy, $q] = Targets::current();

        switch ($request->period) {
            case 'this_month':
                return [$now->copy()->startOfMonth(), $now->copy()->endOfMonth(), 'this_month'];
            case 'last_month':
                return [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth(), 'last_month'];
            case 'last_quarter':
                [$pfy, $pq] = $q === 1 ? [$fy - 1, 4] : [$fy, $q - 1];
                [$s, $e] = Targets::range($pfy, $pq);

                return [$s, $e, 'last_quarter'];
            case 'fy':
                return [Carbon::create($fy, 4, 1, 0, 0, 0, $tz), Carbon::create($fy + 1, 3, 31, 23, 59, 59, $tz), 'fy'];
            case 'custom':
                try {
                    $s = Carbon::parse($request->from, $tz)->startOfDay();
                    $e = Carbon::parse($request->to, $tz)->endOfDay();

                    if ($e->gte($s)) {
                        return [$s, $e, 'custom'];
                    }
                } catch (\Throwable $x) {
                }
                // fall through to the quarter
            default:
                [$s, $e] = Targets::range($fy, $q);

                return [$s, $e, 'this_quarter'];
        }
    }

    public function index(Request $request)
    {
        $scope = self::scope();
        $only = $scope === 'all' ? ($request->filled('person') ? (int) $request->person : null) : (int) user()->id;
        [$from, $to, $period] = $this->period($request);

        $this->hasTenders = class_exists(\AppModules\CrmTenders\Services\TenderAnalytics::class) && \AppModules\CrmTenders\Services\TenderAccess::canSee();
        $this->tab = in_array($request->tab, ['overview', 'sources', 'team', 'tenders', 'pipeline', 'accounts', 'delivery', 'vendors', 'finance'], true) ? $request->tab : 'overview';
        $this->more = SalesFigures::tabs($scope);

        if (isset($this->more[$this->tab]) && !$this->more[$this->tab]) {
            $this->tab = 'overview';
        }

        if ($this->tab === 'tenders' && !$this->hasTenders) {
            $this->tab = 'overview';
        }

        if ($this->tab === 'team' && $scope !== 'all') {
            $this->tab = 'overview';
        }

        $this->scope = $scope;
        $this->only = $only;
        $this->period = $period;
        $this->from = $from;
        $this->to = $to;
        $this->headline = Dashboards::headline($only, $from, $to);
        $this->people = $scope === 'all' ? Targets::people() : collect();
        [$fy, $q] = Targets::current();
        $this->quarterLabel = Targets::label($fy, $q);

        if ($this->tab === 'overview') {
            $this->funnel = Dashboards::funnel($only);
            $this->trend = Dashboards::trend($only);
            $this->bySource = array_slice(Dashboards::quality('source', $only, $from, $to), 0, 6);
            // the quarter against target: the person chosen, or me
            $this->teamRow = Dashboards::team($only ?: (int) user()->id)[0] ?? null;
            $this->mine = SalesFigures::mine($only ?: (int) user()->id);
        }

        if ($this->tab === 'sources') {
            $this->by = in_array($request->by, ['source', 'procurement_type', 'service_line', 'campaign', 'utm_source'], true) ? $request->by : 'source';
            $this->rows = Dashboards::quality($this->by, $only, $from, $to);
            $this->fromLeads = SalesFigures::fromLeads($this->by, $only, $from, $to);
        }

        if ($this->tab === 'team') {
            $this->team = Dashboards::team();
        }

        // Tenders (phase 3): SRS 6.3 Tenders and win / loss; a sales person sees their own bids
        if ($this->tab === 'tenders') {
            $this->tn = \AppModules\CrmTenders\Services\TenderAnalytics::overview(\AppModules\CrmTenders\Services\TenderAccess::view() === 'all' ? $only : (int) user()->id, $from, $to);
        }

        // the other dashboards of SRS 6.3
        $this->fg = match ($this->tab) {
            'pipeline' => SalesFigures::pipeline($only, $from, $to),
            'accounts' => SalesFigures::accounts($only, $from, $to, $this->more['finance']),
            'delivery' => SalesFigures::delivery($from, $to),
            'vendors' => SalesFigures::vendors($only),
            'finance' => SalesFigures::money($from, $to),
            default => null,
        };
        $this->owed = $this->tab === 'pipeline' && $this->more['finance'] ? SalesFigures::owed() : null;

        $this->canTargets = CrmAccess::level('manage_crm_targets') === 'all';

        return view('crmengage::dashboard.index', $this->data);
    }

    public function targets(Request $request)
    {
        $this->pageTitle = 'Sales Targets';
        [$cfy, $cq] = Targets::current();
        $fy = (int) ($request->fy ?: $cfy);
        $q = in_array((int) $request->q, [1, 2, 3, 4], true) ? (int) $request->q : $cq;
        [$s, $e] = Targets::range($fy, $q);

        $this->fy = $fy;
        $this->q = $q;
        $this->label = Targets::label($fy, $q);
        $this->canManage = CrmAccess::level('manage_crm_targets') === 'all';
        $this->people = self::scope() === 'all' || $this->canManage ? Targets::people() : collect([(object) ['id' => user()->id, 'name' => user()->name]]);
        $this->targets = Targets::of($fy, $q);
        $this->achieved = Targets::achieved($this->people->pluck('id')->map(fn ($i) => (int) $i)->all(), $s, $e);
        $this->currencies = Options::pairs('currency');
        $this->rates = collect(array_keys($this->currencies))->reject(fn ($c) => $c === 'INR')
            ->mapWithKeys(fn ($c) => [$c => CrmSettings::get('fx.' . $c, '')])->all();
        $this->ratesAuto = CrmSettings::get('fx.auto', '0') === '1';
        $this->ratesDate = CrmSettings::get('fx.date');
        $this->years = range($cfy - 1, $cfy + 1);

        return view('crmengage::dashboard.targets', $this->data);
    }

    public function saveTargets(Request $request)
    {
        abort_403(CrmAccess::level('manage_crm_targets') !== 'all');
        $fy = (int) $request->fy;
        $q = (int) $request->q;

        if ($fy < 2000 || $fy > 2100 || !in_array($q, [1, 2, 3, 4], true)) {
            return Reply::error('Choose the year and quarter.');
        }

        $existing = Targets::of($fy, $q);
        $errors = [];
        $rows = [];

        foreach ((array) $request->amount as $userId => $raw) {
            $userId = (int) $userId;
            $raw = trim(str_replace([',', '₹'], '', (string) $raw));
            $currency = strtoupper((string) ($request->currency[$userId] ?? 'INR'));
            $reason = trim((string) ($request->reason[$userId] ?? ''));

            if ($raw === '') {
                if (isset($existing[$userId])) {
                    $rows[$userId] = null;   // cleared
                }
                continue;
            }

            if (!is_numeric($raw) || (float) $raw < 0) {
                $errors["amount.$userId"] = 'A number, 0 or more.';
                continue;
            }

            if (!Options::valid('currency', $currency)) {
                $currency = 'INR';
            }

            $changed = isset($existing[$userId]) && ((float) $existing[$userId]->amount !== (float) $raw || $existing[$userId]->currency !== $currency);

            if ($changed && $reason === '') {
                $errors["reason.$userId"] = 'Say why the target changes.';
                continue;
            }

            $rows[$userId] = ['amount' => (float) $raw, 'currency' => $currency, 'revision_reason' => $changed ? mb_substr($reason, 0, 255) : ($existing[$userId]->revision_reason ?? null)];
        }

        if ($errors) {
            return $this->fieldErrors($errors);
        }

        foreach ($rows as $userId => $v) {
            if ($v === null) {
                DB::table('crm_targets')->where('company_id', company()->id)->where('user_id', $userId)->where('fy', $fy)->where('quarter', $q)->delete();
                continue;
            }

            DB::table('crm_targets')->updateOrInsert(['company_id' => company()->id, 'user_id' => $userId, 'fy' => $fy, 'quarter' => $q],
                $v + ['updated_by' => user()->id, 'updated_at' => now(), 'created_at' => $existing[$userId]->created_at ?? now()]);
        }

        return Reply::success('Targets saved for ' . Targets::label($fy, $q) . '.');
    }

    public function saveRates(Request $request)
    {
        abort_403(CrmAccess::level('manage_crm_targets') !== 'all');
        $put = [];

        foreach ((array) $request->rate as $code => $value) {
            $code = strtoupper((string) $code);

            if ($code === 'INR' || !Options::valid('currency', $code)) {
                continue;
            }

            $value = trim((string) $value);

            if ($value !== '' && (!is_numeric($value) || (float) $value <= 0)) {
                return $this->fieldErrors(["rate.$code" => 'A rate above 0, or empty.']);
            }

            $put['fx.' . $code] = $value;
        }

        CrmSettings::put($put + ['fx.auto' => $request->auto === '1' ? '1' : '0']);

        return Reply::success('Rates saved.');
    }

    /** The day's rates now (the European Central Bank's); a currency it does not have keeps the typed one. */
    public function ratesToday()
    {
        abort_403(CrmAccess::level('manage_crm_targets') !== 'all');
        [$saved, $missing, $date] = \AppModules\CrmEngage\Services\RateFeed::run((int) company()->id);

        if (!$saved) {
            return Reply::error('The rates could not be fetched now. Try again later, or type them in.');
        }

        return Reply::success('Rates of ' . \Carbon\Carbon::parse($date ?: now())->format('d-m-Y') . ' saved.' . ($missing ? ' No rate for ' . implode(', ', $missing) . ': type it in.' : ''));
    }
}

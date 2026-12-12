<?php

namespace AppModules\BoardDashboard\Http\Controllers;

use App\Http\Controllers\AccountBaseController;
use AppModules\BoardDashboard\Services\BoardFigures;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Dashboard -> Board Dashboard. One page; the period, the investor view and a custom range are GET
 * parameters (shareable, Back works). Figures are kept 10 minutes per company, period and view;
 * "Refresh" reads them again.
 */
class BoardDashboardController extends AccountBaseController
{
    public const ROUTE = 'board-dashboard.index';

    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'Board Dashboard';

        $this->middleware(function ($request, $next) {
            abort_403(!user()->hasMenuAccess(self::ROUTE));

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $key = array_key_exists((string) $request->query('period'), BoardFigures::PERIODS) ? (string) $request->query('period') : 'fy';
        $customFrom = $key === 'custom' ? (string) $request->query('from') : null;
        $customTo = $key === 'custom' ? (string) $request->query('to') : null;
        $investor = $request->query('view') === 'investor';

        [$from, $to, $label, $prevFrom, $prevTo, $prevLabel] = BoardFigures::period($key, $customFrom, $customTo);

        $cacheKey = 'board-dashboard:' . company()->id . ':' . $from->toDateString() . ':' . $to->toDateString() . ':' . ($investor ? 'i' : 'f');

        if ($request->boolean('refresh')) {
            Cache::forget($cacheKey);
        }

        $stored = Cache::remember($cacheKey, 600, fn () => ['at' => now()->timestamp, 'figures' => (new BoardFigures($from, $to, $prevFrom, $prevTo, $investor))->all()]);

        // locals first, then onto the page data (AccountBaseController keeps its data in an overloaded property)
        $params = array_filter(['period' => $key, 'from' => $customFrom, 'to' => $customTo, 'view' => $investor ? 'investor' : null]);

        $this->f = $stored['figures'];
        $this->asOf = \Carbon\Carbon::createFromTimestamp($stored['at'])->timezone(company()->timezone ?: config('app.timezone'));
        $this->periodKey = $key;
        $this->periodLabel = $label;
        $this->prevLabel = $prevLabel;
        $this->range = [$from, $to];
        $this->investor = $investor;
        $this->params = $params;

        return view('boarddashboard::index', $this->data);
    }
}

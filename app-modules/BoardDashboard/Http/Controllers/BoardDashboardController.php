<?php

namespace AppModules\BoardDashboard\Http\Controllers;

use App\Http\Controllers\AccountBaseController;
use AppModules\BoardDashboard\Services\BoardFigures;
use AppModules\BoardDashboard\Services\BoardSample;
use AppModules\BoardDashboard\Services\BoardTrends;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Dashboard -> Board Dashboard. One page; the period, the investor view and a custom range are GET
 * parameters (shareable, Back works). Figures are kept 10 minutes per company, period and view;
 * "Refresh" reads them again. ?sample=1 shows made-up figures (BoardSample, nothing stored) under a banner.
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
        $sample = $request->boolean('sample');

        [$from, $to, $label, $prevFrom, $prevTo, $prevLabel] = BoardFigures::period($key, $customFrom, $customTo);

        $cacheKey = 'board-dashboard:v2:' . company()->id . ':' . $from->toDateString() . ':' . $to->toDateString() . ':' . ($investor ? 'i' : 'f') . ':' . app()->getLocale();   // month names are in the reader's language

        if ($request->boolean('refresh')) {
            Cache::forget($cacheKey);
        }

        if ($sample) {
            $demo = new BoardSample($from, $to, $prevFrom, $prevTo);
            $figures = $demo->all();
            $stored = ['at' => now()->timestamp, 'figures' => $figures, 'trends' => BoardTrends::build($demo->trendRows(), $figures, $to)];
        } else {
            $stored = Cache::remember($cacheKey, 600, function () use ($from, $to, $prevFrom, $prevTo, $investor) {
                $figures = (new BoardFigures($from, $to, $prevFrom, $prevTo, $investor))->all();

                return ['at' => now()->timestamp, 'figures' => $figures, 'trends' => BoardTrends::build((new BoardTrends($to))->raw(), $figures, $to)];
            });
        }

        // locals first, then onto the page data (AccountBaseController keeps its data in an overloaded property)
        $params = array_filter(['period' => $key, 'from' => $customFrom, 'to' => $customTo, 'view' => $investor ? 'investor' : null, 'sample' => $sample ? 1 : null]);

        $this->f = $stored['figures'];
        $this->asOf = \Carbon\Carbon::createFromTimestamp($stored['at'])->timezone(company()->timezone ?: config('app.timezone'));
        $this->periodKey = $key;
        $this->periodLabel = $label;
        $this->prevLabel = $prevLabel;
        $this->range = [$from, $to];
        $this->investor = $investor;
        $this->params = $params;
        $this->trends = $stored['trends'];
        $this->sample = $sample;

        return view('boarddashboard::index', $this->data);
    }
}

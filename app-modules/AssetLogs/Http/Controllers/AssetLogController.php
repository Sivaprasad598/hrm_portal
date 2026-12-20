<?php

namespace AppModules\AssetLogs\Http\Controllers;

use App\Http\Controllers\AccountBaseController;
use AppModules\AssetLogs\Services\AssetLog;
use AppModules\Crm\Services\Sheet;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Assets -> Asset Logs: everything done to every asset, deleted ones included. Read only; same access as the asset list. */
class AssetLogController extends AccountBaseController
{
    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'Asset Logs';

        $this->middleware(function ($request, $next) {
            abort_403(user()->permission('manage_assets') !== 'all');

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $query = $this->filtered($request);
        $show = array_key_exists((string) $request->show, AssetLog::GROUPS) ? $request->show : null;
        $listed = (clone $query)->when($show, fn ($q) => $q->whereIn('action', AssetLog::GROUPS[$show][1]))->orderByDesc('created_at')->orderByDesc('id');

        if (Sheet::asked($request)) {
            return $this->file($listed->get(), $request->format);
        }

        $n = (clone $query)->groupBy('action')->selectRaw('action, count(*) as n')->pluck('n', 'action');
        $this->show = $show;
        $this->total = $n->sum();
        $this->counts = collect(AssetLog::GROUPS)->map(fn ($g) => $n->only($g[1])->sum());
        $perPage = in_array((int) $request->per_page, [10, 25, 50, 100], true) ? (int) $request->per_page : 25;
        $this->rows = $listed->paginate($perPage)->withQueryString();
        $this->there = DB::table('assets')->whereIn('id', $this->rows->pluck('asset_id')->filter()->unique()->all() ?: [0])->pluck('id')->flip();
        $this->people = DB::table('asset_logs')->where('company_id', company()->id)->whereNotNull('done_by')->groupBy('done_by')->selectRaw('done_by as id, max(done_by_name) as name')->orderBy('name')->get();

        return view('assetlogs::asset-logs.index', $this->data);
    }

    private function filtered(Request $request)
    {
        $tz = company()->timezone;
        $day = fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) && strtotime($v) ? Carbon::parse($v, $tz) : null;
        $from = $day($request->from);
        $to = $day($request->to);

        return DB::table('asset_logs')->where('company_id', company()->id)
            ->when($request->person, fn ($q, $v) => $q->where('done_by', (int) $v))
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from->copy()->startOfDay()->utc()))
            ->when($to, fn ($q) => $q->where('created_at', '<=', $to->copy()->endOfDay()->utc()))
            ->when(trim((string) $request->search), fn ($q, $s) => $q->where(fn ($w) => $w->where('asset_name', 'like', "%$s%")->orWhere('asset_code', 'like', "%$s%")
                ->orWhere('serial_number', 'like', "%$s%")->orWhere('employee_name', 'like', "%$s%")->orWhere('notes', 'like', "%$s%")));
    }

    private function file($rows, string $format)
    {
        $tz = company()->timezone;

        return Sheet::download('asset-logs', ['Date', 'Time', 'Action', 'Asset', 'Asset code', 'Serial number', 'Type', 'Employee', 'Details', 'Done by'], $rows->map(function ($r) use ($tz) {
            $at = Carbon::parse($r->created_at)->timezone($tz);
            $changes = collect(json_decode((string) $r->changes, true) ?: [])
                ->map(fn ($c) => $c['field'] . ': ' . ($r->action === 'deleted' ? $c['from'] : ($c['from'] ?? '--') . ' -> ' . ($c['to'] ?? '--')))->implode('; ');

            return [Sheet::date($at), $at->format('H:i'), AssetLog::ACTIONS[$r->action][0] ?? ucfirst($r->action), $r->asset_name, $r->asset_code, $r->serial_number,
                $r->subject === 'type' ? 'Asset type' : $r->type_name, $r->employee_name, trim($r->notes . ($r->notes && $changes ? ' ' : '') . $changes), $r->done_by_name ?: 'System'];
        })->all(), $format);
    }
}

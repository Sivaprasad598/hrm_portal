<?php

namespace AppModules\TimePermissions\Http\Controllers;

use App\Models\User;
use AppModules\TimePermissions\Services\TimePermissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Leave Management -> Permission Requests, for HR: everybody's requests, the decision, adding one, and the limits. */
class PermissionRequestController extends MyPermissionsController
{
    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'Permission Requests';

        $this->middleware(function ($request, $next) {
            // the limits are on Attendance Settings too, for those who manage that page
            $limits = $request->routeIs('time-permissions.settings.save') && user()->permission('manage_attendance_setting') === 'all';
            abort_403(!$limits && !TimePermissions::isHr());

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $waiting = TimePermissions::waiting();
        $base = TimePermissions::query()
            ->when($this->day($request->from), fn ($q, $v) => $q->where('p.date', '>=', $v))
            ->when($this->day($request->to), fn ($q, $v) => $q->where('p.date', '<=', $v))
            ->when(trim((string) $request->search), fn ($q, $s) => $q->where(fn ($w) => $w->where('u.name', 'like', "%$s%")->orWhere('d.employee_card_id', 'like', "%$s%")));

        $this->counts = (clone $base)->reorder()->select('p.status', DB::raw('count(*) as n'))->groupBy('p.status')->pluck('n', 'status')->all();
        $this->total = array_sum($this->counts);
        $this->show = $request->show === 'all' || isset(TimePermissions::STATUSES[$request->show]) ? $request->show : ($waiting->isNotEmpty() ? 'pending' : 'all');
        $this->rows = $base->when($this->show !== 'all', fn ($q) => $q->where('p.status', $this->show))
            ->orderByRaw("p.status = 'pending' desc")->orderByDesc('p.start_at')->orderByDesc('p.id')->paginate($this->perPage())->withQueryString();

        // used in the month of each request, and taken overall
        $this->usages = collect($this->rows->items())->groupBy(fn ($r) => substr((string) $r->date, 0, 7))
            ->map(fn ($rows, $month) => TimePermissions::usages($rows->pluck('user_id')->map(fn ($id) => (int) $id)->unique()->values()->all(), $month . '-01'))->all();
        $this->open = (int) $request->open;

        return view('timepermissions::requests', $this->data);
    }

    public function create(Request $request)
    {
        $this->employees = User::where('company_id', company()->id)->where('status', 'active')->where('id', '!=', user()->id)->whereHas('employeeDetail')
            ->with('employeeDetail:id,user_id,employee_card_id')->orderBy('name')->get(['id', 'name']);

        return $this->form('Add Permission');
    }

    public function show($id)
    {
        $p = TimePermissions::find((int) $id);
        abort_if(!$p, 404);

        $this->p = $p;
        $this->act = TimePermissions::canAct($p);
        $this->usage = TimePermissions::usage((int) $p->user_id, (string) $p->date);
        $this->now = TimePermissions::usage((int) $p->user_id);
        $this->past = TimePermissions::query()->where('p.user_id', $p->user_id)->where('p.id', '!=', $p->id)->whereIn('p.status', ['approved', 'pending', 'rejected'])
            ->orderByDesc('p.start_at')->limit(20)->get();

        return $this->panel('timepermissions::request', 'Permission request');
    }

    public function decide(Request $request, $id)
    {
        $p = TimePermissions::find((int) $id);
        abort_if(!$p, 404);

        return $this->attempt(function () use ($request, $p) {
            if ($request->decision === 'reject') {
                TimePermissions::reject($p, $request->note);

                return 'Request rejected.';
            }

            TimePermissions::approve($p, $request->note);

            return 'Permission approved.';
        });
    }

    public function settings()
    {
        $this->limits = TimePermissions::limits();

        return $this->panel('timepermissions::settings', 'Permission limits');
    }

    public function saveSettings(Request $request)
    {
        $hours = (float) $request->max_hours;
        $times = (int) $request->max_per_month;

        return $this->attempt(function () use ($hours, $times) {
            if ($hours < 0.5 || $hours > 24 || $times < 1 || $times > 31) {
                throw new \RuntimeException('Hours a month can be 0.5 to 24, and permissions a month 1 to 31.');
            }

            DB::table('time_permission_settings')->updateOrInsert(['company_id' => company()->id], ['max_minutes' => (int) round($hours * 60), 'max_per_month' => $times, 'updated_at' => now()]);

            return 'Saved.';
        });
    }
}

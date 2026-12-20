<?php

namespace AppModules\Shifts\Http\Controllers;

use AppModules\Shifts\Services\ShiftMonth;
use AppModules\Shifts\Services\ShiftRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Shift change requests for those who decide them and the log of shift changes. HR sees everybody, a manager their team. */
class ShiftRequestController extends ShiftsBaseController
{
    protected ?array $team = null;   // null: everybody

    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'Shift Requests';

        // one request is opened by whoever may see it (the employee too): checked there
        $this->middleware(function ($request, $next) {
            $this->team = ShiftRequests::team();

            abort_403(!ShiftRequests::isDecider($this->team, $this->team === [] ? ShiftRequests::waitingFor() : collect()));

            return $next($request);
        })->except(['show', 'decide']);
    }

    public function index(Request $request)
    {
        $waiting = ShiftRequests::waitingFor();
        $base = ShiftRequests::visible($this->team, $waiting)
            ->when($request->shift, fn ($q, $v) => $q->where('r.employee_shift_id', (int) $v))
            ->when($this->day($request->from), fn ($q, $v) => $q->where(fn ($w) => $w->whereNull('r.date_to')->where('r.kind', 'permanent')->orWhere('r.date_to', '>=', $v)))
            ->when($this->day($request->to), fn ($q, $v) => $q->where('r.date_from', '<=', $v))
            ->when(trim((string) $request->search), fn ($q, $s) => $q->where(fn ($w) => $w->where('u.name', 'like', "%$s%")->orWhere('d.employee_card_id', 'like', "%$s%")));

        $this->counts = ['waiting' => (clone $base)->whereIn('r.id', $waiting->pluck('id'))->count()]
            + (clone $base)->reorder()->select('r.status', DB::raw('count(*) as n'))->groupBy('r.status')->pluck('n', 'status')->all();
        $this->total = array_sum(array_diff_key($this->counts, ['waiting' => 1]));
        $show = $request->show;
        $this->show = in_array($show, ['waiting', 'all'], true) || isset(ShiftRequests::STATUSES[$show]) ? $show : ($waiting->isNotEmpty() ? 'waiting' : 'all');
        $this->rows = $base->when($this->show === 'waiting', fn ($q) => $q->whereIn('r.id', $waiting->pluck('id')))
            ->when(isset(ShiftRequests::STATUSES[$this->show]), fn ($q) => $q->where('r.status', $this->show))
            ->orderByRaw("r.status = 'pending' desc")->orderByDesc('r.id')->paginate($this->perPage())->withQueryString();
        $this->shifts = ShiftMonth::shifts();
        $this->open = (int) $request->open;

        return view('shifts::requests', $this->data);
    }

    public function show($id)
    {
        $r = ShiftRequests::find((int) $id);
        abort_if(!$r, 404);
        abort_403(!ShiftRequests::canView($r));

        $this->r = $r;
        $this->trail = ShiftRequests::trail($r->id);
        $this->act = ShiftRequests::canAct($r);
        $this->result = json_decode((string) $r->result, true) ?: [];

        return $this->panel('shifts::request', 'Shift change request');
    }

    public function decide(Request $request, $id)
    {
        $r = ShiftRequests::find((int) $id);
        abort_if(!$r, 404);
        abort_403(!ShiftRequests::canView($r));

        return $this->attempt(function () use ($request, $r) {
            if ($request->decision === 'reject') {
                ShiftRequests::reject($r, $request->note);

                return 'Request rejected.';
            }

            return ShiftRequests::approve($r, $request->note) === 'final' ? 'Approved. The shift is changed.' : 'Approved. It moved on to the next step.';
        });
    }

    public function changes(Request $request)
    {
        $this->rows = ShiftMonth::changes()
            ->when($this->team !== null, fn ($q) => $q->whereIn('c.user_id', $this->team))
            ->when(isset(ShiftMonth::KINDS[$request->kind]), fn ($q) => $q->where('c.kind', $request->kind))
            ->when($this->day($request->from), fn ($q, $v) => $q->where(fn ($w) => $w->whereNull('c.date_to')->orWhere('c.date_to', '>=', $v)))
            ->when($this->day($request->to), fn ($q, $v) => $q->where('c.date_from', '<=', $v))
            ->when(trim((string) $request->search), fn ($q, $s) => $q->where(fn ($w) => $w->where('u.name', 'like', "%$s%")->orWhere('d.employee_card_id', 'like', "%$s%")))
            ->paginate($this->perPage())->withQueryString();

        return view('shifts::changes', $this->data);
    }
}

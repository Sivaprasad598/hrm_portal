<?php

namespace AppModules\TimePermissions\Http\Controllers;

use App\Models\User;
use App\Services\Attendance\ShiftHistory;
use App\Services\Attendance\ShiftView;
use AppModules\Shifts\Http\Controllers\ShiftsBaseController;
use AppModules\TimePermissions\Services\TimePermissions;
use Illuminate\Http\Request;

/** My Space -> My Permissions: one's own, how many are left, and asking for one. HR's Add Permission posts here too. */
class MyPermissionsController extends ShiftsBaseController
{
    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'My Permissions';

        $this->middleware(function ($request, $next) {
            abort_403(!user()->employeeDetail && !TimePermissions::isHr());

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $this->usage = TimePermissions::usage((int) user()->id);
        $this->limits = TimePermissions::limits();
        $this->rows = TimePermissions::query()->where('p.user_id', user()->id)
            ->when(isset(TimePermissions::STATUSES[$request->status]), fn ($q) => $q->where('p.status', $request->status))
            ->when($this->day($request->from), fn ($q, $v) => $q->where('p.date', '>=', $v))
            ->when($this->day($request->to), fn ($q, $v) => $q->where('p.date', '<=', $v))
            ->orderByDesc('p.start_at')->orderByDesc('p.id')->paginate($this->perPage())->withQueryString();

        return view('timepermissions::mine', $this->data);
    }

    public function create(Request $request)
    {
        abort_403(!user()->employeeDetail);
        $this->employees = null;

        return $this->form('Apply for permission');
    }

    protected function form(string $title)
    {
        $this->limits = TimePermissions::limits();
        $this->today = ShiftHistory::today()->toDateString();

        return $this->panel('timepermissions::form', $title);
    }

    /** For the form: the shift of the day and how many are used in its month. */
    public function usage(Request $request)
    {
        $userId = (int) $request->user_id ?: (int) user()->id;
        abort_403($userId !== (int) user()->id && !TimePermissions::isHr());
        $date = $this->day($request->date) ?: ShiftHistory::today()->toDateString();
        $u = TimePermissions::usage($userId, $date);
        $shift = ShiftView::day($userId, $date);

        return response()->json([
            'left' => $u['left_minutes'],
            'text' => $u['label'] . ': ' . implode(', ', TimePermissions::used($u)) . '. ' . __(':v1 left', ['v1' => TimePermissions::length($u['left_minutes'])]) . '.',
            'shift' => !$shift ? '' : ($shift['off'] ? __('Week off') : __('Shift') . ': ' . $shift['name'] . ($shift['hours'] ? ', ' . $shift['hours'] : '')),
        ]);
    }

    public function store(Request $request)
    {
        return $this->attempt(function () use ($request) {
            $userId = (int) $request->user_id ?: (int) user()->id;
            $for = $userId === (int) user()->id ? user() : User::where('company_id', company()->id)->findOrFail($userId);
            TimePermissions::submit($for, $this->day($request->date), $request->from_time, $request->to_time, $request->reason);

            return $userId === (int) user()->id ? 'Request sent to HR.' : 'Permission added.';
        });
    }

    public function withdraw($id)
    {
        $p = TimePermissions::find((int) $id);
        abort_if(!$p || (int) $p->user_id !== (int) user()->id, 404);

        return $this->attempt(function () use ($p) {
            TimePermissions::withdraw($p);

            return 'Request withdrawn.';
        });
    }
}

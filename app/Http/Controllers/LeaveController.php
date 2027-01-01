<?php

namespace App\Http\Controllers;

use App\DataTables\LeaveDataTable;
use App\Helper\LeaveHelper;
use App\Helper\Reply;
use App\Http\Requests\Leaves\ActionLeave;
use App\Http\Requests\Leaves\StoreLeave;
use App\Http\Requests\Leaves\UpdateLeave;
use App\Models\EmployeeDetails;
use App\Models\EmployeeLeaveQuota;
use App\Exports\LeaveExport;
use Maatwebsite\Excel\Facades\Excel;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\LeaveSetting;
use App\Models\LeaveType;
use App\Models\Company;
use App\Models\User;
use App\Scopes\ActiveScope;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Models\AttendanceSetting;
use App\Models\EmployeeShift;
use App\Models\Attendance;

class LeaveController extends AccountBaseController
{

    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'app.menu.leaves';
        $this->leaveSetting = LeaveSetting::first();
        $this->middleware(function ($request, $next) {
            abort_403(!in_array('leaves', $this->user->modules));

            return $next($request);
        });
    }

    /**
     * What the signed-in person may do with leave.
     *
     *   table      the list of everybody's leave - HR / Admin, or a reporting
     *              manager who approves for a team; an employee has Calendar
     *              and My Leaves only
     *   apply      apply for leave (their own)
     *   forOthers  apply for somebody else, and set the status while doing it
     *              (Apply Leave For Others - nobody but the Super Admin by default)
     */
    public static function access(): array
    {
        $view = user()->permission('view_leave');
        $managesTeam = $view === 'owned'
            && (\App\Models\LeaveSetting::value('manager_permission') !== 'cannot-approve'
                && EmployeeDetails::where('reporting_to', user()->id)->exists()
                || \App\Services\Leaves\LeaveApprovals::isApprover());

        // From My Space > My Leaves (?mine=1): the table and calendar of their own
        // leave only, the way an employee sees them - HR and managers too.
        if (self::mine()) {
            $managesTeam = false;
        }

        return [
            // everyone has the table: an employee's ('owned') lists only their own leave
            'table' => in_array($view, ['all', 'added', 'both', 'owned'], true),
            'team' => !self::mine() && (in_array($view, ['all', 'added', 'both'], true) || $managesTeam),
            // A manager's "Team Leaves": their team's leave, not everybody's (HR has
            // view_leave all). Kept simple: no apply / export / leave management,
            // only the employee filter, and Pending / Approved cards.
            'managerView' => $managesTeam,
            'apply' => in_array(user()->permission('add_leave'), ['all', 'added'], true),
            'forOthers' => user()->permission('add_leave_for_others') === 'all',
        ];
    }

    /** Their own leave only (opened from My Leaves): ?mine=1 on the page and its data requests. */
    public static function mine(): bool
    {
        return request()->boolean('mine');
    }

    /**
     * The people whose leave a manager sees on Team Leaves: the team they approve
     * for (LeaveApprovals), else their direct reports. Not themselves.
     *
     * @return int[]
     */
    public static function managerTeamIds(): array
    {
        $team = \App\Services\Leaves\LeaveApprovals::teamUserIds();

        if (!$team && \App\Models\LeaveSetting::value('manager_permission') !== 'cannot-approve') {
            $team = EmployeeDetails::where('reporting_to', user()->id)->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        }

        return array_values(array_diff(array_unique(array_map('intval', $team)), [(int) user()->id]));
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(LeaveDataTable $dataTable)
    {
        $this->pageTitle = self::access()['team'] ? 'Leave Requests' : __('modules.leaves.myLeaves');
        $viewPermission = user()->permission('view_leave');
        $viewEmployeePermission = user()->permission('view_employees');
        abort_403(!in_array($viewPermission, ['all', 'added', 'owned', 'both']));

        \App\Services\Leaves\LeaveApprovals::escalateDue();

        // An employee's table lists only their own leave (LeaveDataTable, 'owned').
        if (!self::access()['table']) {
            return redirect()->route('leaves.personal');
        }

        $reportingTo = User::with('employeeDetail')->whereHas('employeeDetail', function ($q) {
            $q->where('reporting_to', user()->id);
        })->get();

        $employee = User::allEmployees(null, true, $viewEmployeePermission);
        $this->employees = $reportingTo->merge($employee);

        if (self::mine()) {
            $this->employees = User::where('id', user()->id)->get();
        }

        $this->leaveTypes = LeaveType::all();

        // Team Leaves cards: the requests the manager's table lists, by status -
        // the same people as LeaveDataTable (own + the team they approve for,
        // else their direct reports), one count per request (a multi-day
        // request is one row there).
        if (self::access()['managerView']) {
            $team = self::managerTeamIds();

            // The employee filter: the manager's team only.
            $this->employees = User::with('employeeDetail')->whereIn('id', $team ?: [0])->orderBy('name')->get();

            $this->teamLeaveCounts = DB::table('leaves')
                ->whereIn('user_id', $team ?: [0])
                ->whereIn('status', ['pending', 'approved'])
                ->selectRaw('status, COUNT(DISTINCT IFNULL(unique_id, id)) AS n')
                ->groupBy('status')
                ->pluck('n', 'status')
                ->all();

            // People of the team away today on approved leave.
            $this->teamOnLeaveToday = DB::table('leaves')
                ->whereIn('user_id', $team ?: [0])
                ->where('status', 'approved')
                ->whereDate('leave_date', now(company()->timezone)->toDateString())
                ->distinct()
                ->count('user_id');
        }

        return $dataTable->render('leaves.index', $this->data);
    }

    public function exportAllLeaves(Request $request)
    {
        abort_403(!canDataTableExport());

        $startDate = $request->query('startDate', 'null');
        $endDate = $request->query('endDate', 'null');

        $exportAll = false;
        if($startDate == "null" && $endDate == "null"){
            $exportAll = true;
        }

        $startDate = $startDate !== "null" ? Carbon::createFromFormat(company()->date_format, $startDate) : now();
        $endDate = $endDate !== "null" ? Carbon::createFromFormat(company()->date_format, $endDate) : now();
        $today = now();

        if ($startDate->isSameDay($today) && $endDate->isSameDay($today)) {
            $dateRange = 'Today_' . $today->format('d-m-Y');
        } else {
            $dateRange = $startDate->format('d-m-Y') . '_To_' . $endDate->format('d-m-Y');
        }

        return Excel::download(new LeaveExport($startDate, $endDate, $exportAll), 'Leave_From_' . $dateRange . '.xlsx');
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        $this->addPermission = user()->permission('add_leave');
        $this->addEmployeePermission = user()->permission('add_employees');
        $viewEmployeePermission = user()->permission('view_employees');
        abort_403(!in_array($this->addPermission, ['all', 'added']));

        $this->employees = User::allEmployees(null, true, $viewEmployeePermission)->load('employeeDetail');
        $this->canApplyForOthers = self::access()['forOthers'];

        $this->currentDate = now()->format('Y-m-d');

        $dateFormat = Company::DATE_FORMATS;
        $this->dateformat = (isset($dateFormat[$this->company->date_format])) ? $dateFormat[$this->company->date_format] : 'DD-MM-YYYY';

        // Everybody applies for their own leave; only Apply Leave For Others picks somebody.
        if (!$this->canApplyForOthers) {
            abort_403(!user()->employeeDetail);
            $this->defaultAssign = user();
            $this->leaveQuotas = $this->defaultAssign->leaveTypes;
        }
        elseif ($this->addPermission == 'added' && $this->addEmployeePermission == 'none') {
            $this->defaultAssign = user();
            $this->leaveQuotas = $this->defaultAssign->leaveTypes;
        }
        else if (isset(request()->default_assign)) {
            $this->defaultAssign = User::with('roles')->findOrFail(request()->default_assign);
            $this->leaveQuotas = $this->defaultAssign->leaveTypes;
        }
        else {
            $this->leaveTypes = LeaveType::all();
        }

        // Optional pre-fill (e.g. from the attendance calendar's "Assign
        // Status" action) — a specific date, a specific leave type, and a
        // status. All optional; normal callers of this route don't pass
        // them and nothing below changes. (Redirect-after-save is handled
        // separately by the existing request()->redirectUrl mechanism
        // already built into the <x-form> component.)
        if (request()->filled('date')) {
            $this->prefillDate = request()->date;
            $this->prefillLeaveTypeId = request()->leave_type_id;
        }

        if (request()->filled('status')) {
            $this->prefillStatus = request()->status;
        }

        if (request()->ajax()) {
            $this->pageTitle = __('modules.leaves.addLeave');
            $html = view('leaves.ajax.create', $this->data)->render();

            return Reply::dataOnly(['status' => 'success', 'html' => $html, 'title' => $this->pageTitle]);
        }

        $this->view = 'leaves.ajax.create';

        return view('leaves.create', $this->data);
    }

    private function checkAttendance(array $dates, $user_id, $leave_half_day = null, $leave_half_day_type = null) {

        foreach ($dates as $date) {

            $userShift = User::findOrFail($user_id)->shifts()->whereDate('date', $date)->first();

            if ($userShift) {
                $halfMarkTime = Carbon::createFromFormat('H:i:s', $userShift->shift->halfday_mark_time, $this->company->timezone);
            } else {
                $attendanceSetting = AttendanceSetting::first();
                $defaultShiftId = $attendanceSetting->default_employee_shift;
                $defaultShift = EmployeeShift::findOrFail($defaultShiftId);


                $halfMarkTime = Carbon::createFromFormat('H:i:s', $defaultShift->halfday_mark_time, $this->company->timezone);
            }

            $halfMarkDateTime = Carbon::createFromFormat('Y-m-d H:i:s', $date->format('Y-m-d') . ' ' . $halfMarkTime->toTimeString(), $this->company->timezone);

            $query = Attendance::whereDate('clock_in_time', $date)
                               ->where('user_id', $user_id);


            if (!is_null($leave_half_day)) {
                $query->where('half_day', $leave_half_day);
            }

            if (!is_null($leave_half_day_type)) {
                $query->where('half_day_type', $leave_half_day_type);
            }

            $attendance = $query->first();

            if ($attendance) {
                return true;
            }

            if (is_null($leave_half_day)) {
                $additionalCheck = Attendance::whereDate('clock_in_time', $date)
                    ->where('user_id', $user_id)
                    ->orderBy('id', 'desc')
                    ->first();

                if (!$additionalCheck) {
                    return false;
                }

                $clockInTime = Carbon::createFromFormat('Y-m-d H:i:s', $additionalCheck->clock_in_time, 'UTC')
                ->setTimezone($this->company->timezone);

                if ($leave_half_day_type == 'first_half') {
                    if($clockInTime->lessThan($halfMarkDateTime))
                    {
                        return true;
                    }
                } else if ($leave_half_day_type == 'second_half') {
                    if($clockInTime->greaterThan($halfMarkDateTime))
                    {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * @param StoreLeave $request
     * @return array|void
     * @throws \Froiden\RestAPI\Exceptions\RelatedResourceNotFoundException
     */
    public function store(StoreLeave $request)
    {
        $this->addPermission = user()->permission('add_leave');
        abort_403(!in_array($this->addPermission, ['all', 'added']));

        // One's own leave, applied as Pending - whatever the form sent - unless
        // the person may apply for others.
        if (!self::access()['forOthers']) {
            $request->merge(['user_id' => user()->id, 'status' => 'pending']);
        }

        $redirectUrl = urldecode($request->redirect_url);

        if ($redirectUrl == '') {
            $redirectUrl = route('leaves.index');
        }

        $leaveType = LeaveType::findOrFail($request->leave_type_id);
        $employee = User::withoutGlobalScope(ActiveScope::class)->with('roles')->findOrFail($request->user_id);
        $employeeLeaveQuota = EmployeeLeaveQuota::whereUserId($request->user_id)->whereLeaveTypeId($request->leave_type_id)->first();

        if ($leaveType && !$leaveType->leaveTypeCondition($leaveType, $employee)) {
            return Reply::error(__('messages.leaveTypeNotAllowed'));
        }

        // Earned Leave accrues from joining but is used only after the years of
        // service in Leave Settings.
        $earnedLeave = new \App\Services\Leaves\EarnedLeavePolicy($employee->company_id);

        if ($earnedLeave->isEarnedLeave((int) $leaveType->id) && !$earnedLeave->canUse((int) $employee->id)) {
            return Reply::error($earnedLeave->refusal((int) $employee->id));
        }

        

        $duration = match ($request->duration) {
            'first_half', 'second_half' => 'half day',
            default => $request->duration,
        };

        $employeeLeaveQuotaRemaining = $employeeLeaveQuota
            ? LeaveHelper::effectiveLeavesRemaining($employeeLeaveQuota, $leaveType, $this->company, $employee)
            : 0;

        $multiDates = [];

        if ($request->duration == 'multiple') {
            $sDate = Carbon::createFromFormat('Y-m-d', $request->multiStartDate);
            $eDate = Carbon::createFromFormat('Y-m-d', $request->multiEndDate);
            $multipleDates = CarbonPeriod::create($sDate, $eDate);

            foreach ($multipleDates as $multipleDate) {
                $multiDates[] = $multipleDate->startOfDay();
            }

            session(['leaves_duration' => 'multiple']);
        }
        else {
            $leaveDate = Carbon::createFromFormat($this->company->date_format, $request->leave_date);
            $multiDates[] = $leaveDate->startOfDay();;
        }

        $leave_half_day_type = null;
        $leave_half_day = null;

        if ($duration == 'half day') {
            $leave_half_day_type = $request->duration;
            $leave_half_day = 'yes';
        }

        // check for the attendance on that day and throw warning if exits
        $this->attendanceAlreadyMarked = $this->checkAttendance($multiDates, $request->user_id, $leave_half_day, $leave_half_day_type);

        if($this->attendanceAlreadyMarked && $request->markLeave == 'no') {
            return Reply::dataOnly(['status' => 'attendanceMarked']);
        }

        $multiDatesFormatted = collect($multiDates)->map(function ($date) {
            return $date->format('Y-m-d');
        });


        $holidays = Holiday::whereIn('date', $multiDatesFormatted)
            ->applicableTo($employee->employeeDetails)
            ->get('date');

        // Nor on a Day Off on the employee's shift roster
        $dayOffDates = \App\Services\Leaves\DayOffLeaves::dayOffDates((int) $request->user_id, $multiDatesFormatted);

        // Nor on the employee's weekly off by their own shift (Sunday on a Mon-Sat
        // shift): payroll pays it as a week-off anyway, so leave there only used
        // up the balance.
        $shifts = \App\Services\Attendance\ShiftResolver::shared($employee->company_id ?? null);
        $userIdForShift = (int) $request->user_id;

        // Off days are left out - or, with the sandwich rule on (Leave Settings),
        // counted as leave when they fall between days of this request.
        $isOff = function ($date) use ($holidays, $dayOffDates, $shifts, $userIdForShift) {
            $key = $date->format('Y-m-d');

            return $holidays->where('date', $date)->isNotEmpty() || in_array($key, $dayOffDates, true)
                || !\App\Services\Attendance\ShiftResolver::worksOn($shifts->shiftOn($userIdForShift, $key), $key);
        };
        $multiDates = \App\Services\Leaves\SandwichRule::leaveDays(collect($multiDates), $isOff);

        if ($multiDates->isEmpty()) {
            return Reply::error(__('messages.noLeaveApplyForSelectedDate'));
        }

        // In probation, Sick leave only up to the branch's limit (Settings -> Branch Attendance), whoever applies.
        if ($sickRefusal = \App\Services\Attendance\BranchCalendar::probationSickRefusal((int) $request->user_id, $leaveType, $multiDates, $duration === 'half day')) {
            return Reply::error($sickRefusal);
        }

        // The leave type's rules (Leave Settings -> Leave type -> Rules) for
        // one's own leave: notice, how far back, most days, the document.
        if (!self::access()['forOthers']) {
            $ruleDays = $duration === 'half day' ? 0.5 : (float) $multiDates->count();
            $refusal = \App\Services\Leaves\LeaveRules::refusal($leaveType, $multiDates->all(), $ruleDays,
                $request->boolean('has_file'), now($this->company->timezone)->startOfDay());

            if ($refusal) {
                return Reply::error($refusal);
            }
        }

        $multiDatesWithoutHolidayFormatted = collect($multiDates)->map(function ($date) {
            return $date->format('Y-m-d');
        });

        $leaveApplied = Leave::whereIn('status', ['approved', 'pending'])
            ->where('user_id', $request->user_id)
            ->whereIn('leave_date', $multiDatesWithoutHolidayFormatted)
            ->get();

        // A date that already has leave is refused, naming it, as the mobile
        // app does. It used to reject the earlier leave without a word, so a
        // CL turned into the SL applied over it and nobody was told. A half
        // day leaves the other half free.
        $taken = $leaveApplied->reject(fn ($oldLeave) => $duration == 'half day'
            && $oldLeave->duration == 'half day' && $oldLeave->half_day_type != $request->duration);

        if ($taken->isNotEmpty()) {
            $taken->load('type');
            $list = $taken->map(fn ($oldLeave) => $oldLeave->leave_date->format($this->company->date_format)
                . ' (' . ($oldLeave->type->type_name ?? '') . ', ' . $oldLeave->status . ')')->unique()->implode(', ');

            return Reply::error('Leave is already applied on ' . $list . '. Edit that leave instead of adding another.');
        }

        $pendingAppliedLeavesCount = Leave::where('user_id', $request->user_id)
            ->where('status', 'pending')
            ->where('leave_type_id', $request->leave_type_id)
            ->whereBetween('leave_date', [$multiDates->first()->copy()->startOfMonth(), $multiDates->first()->copy()->endOfMonth()])->count();

        $halfDayApprovedLeaves = $leaveApplied->where('status', 'approved')->where('duration', 'half day');
        $fullDayApprovedLeaves = $leaveApplied->where('status', 'approved')->where('duration', '!=', 'half day');

        $halfDayLeavesCount = $halfDayApprovedLeaves->count();
        $fullDayLeavesCount = $fullDayApprovedLeaves->count();

        $appliedLeavesCount = $fullDayLeavesCount + ($halfDayLeavesCount * 0.5);

        $totalAllowedLeaves = $employeeLeaveQuotaRemaining + $appliedLeavesCount - $pendingAppliedLeavesCount;

        $applyLeavesCount = ($multiDates->count() * ($duration == 'half day' ? 0.5 : 1));

        if ($totalAllowedLeaves < $applyLeavesCount && $leaveType->over_utilization == 'not_allowed' && !$leaveType->isUnlimited()) {
            return Reply::error(__('messages.leaveLimitError'));
        }

        $currentMonthLeaves = Leave::where('leave_type_id', $leaveType->id)
            ->where('user_id', $request->user_id)
            ->whereBetween('leave_date', [$multiDates->first()->copy()->startOfMonth(), $multiDates->first()->copy()->endOfMonth()])
            ->whereIn('status', ['approved', 'pending'])
            ->get();

        $currentMonthLeavesCount = ($currentMonthLeaves->where('duration', 'half day')->count() * 0.5) + $currentMonthLeaves->where('duration', '!=', 'half day')->count();

        $currentMonthAppliedLeavesCount = $currentMonthLeavesCount + $applyLeavesCount;

        if ($leaveType->monthly_limit && $currentMonthAppliedLeavesCount > $leaveType->monthly_limit && $leaveType->over_utilization == 'not_allowed' && !$leaveType->isUnlimited()) {
            return Reply::error(__('messages.monthlyLeaveLimitError'));
        }

        $uniqueId = Str::random(16);
        $leaveIds = [];

        DB::beginTransaction();

        foreach ($multiDates as $key => $leaveDate) {
            $leave = new Leave();
            $leave->user_id = $request->user_id;
            $leave->unique_id = $uniqueId;
            $leave->leave_type_id = $request->leave_type_id;
            $leave->duration = $duration;
            $leave->paid = $leaveType->paid;

            if ($duration == 'half day') {
                $leave->half_day_type = $request->duration;
            }

            $leave->leave_date = $leaveDate->format('Y-m-d');
            $leave->reason = $request->reason;
            $leave->status = ($request->has('status') ? $request->status : 'pending');
            $leave->save();

            $leaveIds[] = $leave->id;

            session()->forget('leaves_duration');
        }

        DB::commit();

        // Reporting manager -> department head -> HR, as Leave Settings ticks them.
        \App\Services\Leaves\LeaveApprovals::start($leaveIds);

        session()->forget('leaves_duration');
        return Reply::successWithData(__('messages.leaveApplySuccess'), ['leaveIds' => $leaveIds, 'redirectUrl' => $redirectUrl]);
    }

    /**
     * Display the specified resource.
     *
     * @param int $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        $this->leave = Leave::with('approvedBy', 'user')
            ->where(is_numeric($id) ? 'id' : 'unique_id', $id)
            ->firstOrFail();

        $this->reportingTo = EmployeeDetails::where('reporting_to', user()->id)->first();

        $this->viewPermission = user()->permission('view_leave');
        abort_403(!($this->viewPermission == 'all'
            || ($this->viewPermission == 'added' && user()->id == $this->leave->added_by)
            || ($this->viewPermission == 'owned' && user()->id == $this->leave->user_id)
            || ($this->viewPermission == 'both' && (user()->id == $this->leave->user_id || user()->id == $this->leave->added_by)) || ($this->reportingTo)
            // their manager or department head, deciding a step
            || in_array((int) $this->leave->user_id, \App\Services\Leaves\LeaveApprovals::teamUserIds(), true)
        ));

        // Approval steps: where it waits, who did what, what this person may do.
        $this->approvalMode = \App\Services\Leaves\LeaveApprovals::canAct($this->leave);
        $this->approvalTrail = \App\Services\Leaves\LeaveApprovals::trail($this->leave);

        // From - To of the whole request (a multi-day leave is one row a day), and the
        // applicant's open tasks that fall in it, so the approver sees what is affected
        $days = $this->leave->unique_id
            ? Leave::where('unique_id', $this->leave->unique_id)->pluck('leave_date')
            : collect([$this->leave->leave_date]);
        $from = $days->min()->copy()->startOfDay();
        $to = $days->max()->copy()->endOfDay();
        $this->leaveRange = ['from' => $from, 'to' => $to, 'days' => $days->count()];

        $completeColumn = \App\Models\TaskboardColumn::completeColumn();
        $this->tasksInLeave = \App\Models\Task::join('task_users', 'task_users.task_id', '=', 'tasks.id')
            ->where('task_users.user_id', $this->leave->user_id)
            ->when($completeColumn, fn ($q) => $q->where('tasks.board_column_id', '<>', $completeColumn->id))
            ->whereNotNull('tasks.due_date')
            ->where('tasks.due_date', '>=', $from)
            ->whereRaw('COALESCE(tasks.start_date, tasks.due_date) <= ?', [$to])
            ->select('tasks.*')->distinct()->orderBy('tasks.due_date')->limit(25)->get();

        $this->pageTitle = $this->leave->user->name;
        $this->reportingPermission = LeaveSetting::value('manager_permission');

        if (request()->ajax()) {
            $html = view('leaves.ajax.show', $this->data)->render();

            return Reply::dataOnly(['status' => 'success', 'html' => $html, 'title' => $this->pageTitle]);
        }

        if ($this->leave->duration == 'multiple' && !is_null($this->leave->unique_id) && (request()->type != 'single' || !request()->has('type'))) {
            $this->multipleLeaves = Leave::with('type', 'user')->where('unique_id', $id)->orderByDesc('leave_date')->get();
            $this->viewType = 'multiple';
            $this->pendingCountLeave = $this->multipleLeaves->where('status', 'pending')->count();

            $this->view = 'leaves.ajax.multiple-leaves';
        }
        else {
            $this->view = 'leaves.ajax.show';
        }

        return view('leaves.create', $this->data);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param int $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        abort_403(!\App\Services\Access\SystemAccounts::is((int) user()->id));   // editing a leave: the Super Admin only
        $this->leave = Leave::with('files')->findOrFail($id);
        $this->editPermission = user()->permission('edit_leave');
        $viewEmployeePermission = user()->permission('view_employees');

        // Full-permission admins can edit a leave regardless of status (e.g.
        // to correct an already-approved leave, or via the attendance
        // calendar's Assign Status re-edit) — everyone else keeps the
        // original pending-only restriction.
        abort_403(!(
            $this->editPermission == 'all'
            || (
                (
                    ($this->editPermission == 'added' && $this->leave->added_by == user()->id)
                    || ($this->editPermission == 'owned' && $this->leave->user_id == user()->id)
                    || ($this->editPermission == 'both' && ($this->leave->user_id == user()->id || $this->leave->added_by == user()->id))
                )
                && $this->leave->status == 'pending'
            )
        ));

        // Optional pre-fill (e.g. re-picking CL/SL/LOP for an
        // already-assigned date from the attendance calendar) — mutated
        // in-memory only (not saved) so the existing view logic below,
        // which reads straight off $leave, reflects the newly chosen
        // type without needing its own separate prefill branch.
        if (request()->filled('leave_type_id')) {
            $this->leave->leave_type_id = (int) request()->leave_type_id;
        }

        $this->pageTitle = $this->leave->user->name;

        if ($this->editPermission == 'added') {
            $this->defaultAssign = user();
            $this->leaveUser = $this->defaultAssign;
        }
        else if (isset(request()->default_assign)) {
            $this->defaultAssign = User::withoutGlobalScope(ActiveScope::class)->with('leaveTypes')->findOrFail(request()->default_assign);
            $this->leaveUser = $this->defaultAssign;
        }
        else {
            $this->leaveUser = User::withoutGlobalScope(ActiveScope::class)->with('leaveTypes')->findOrFail($this->leave->user_id);
        }

        $this->employees = User::allEmployees(null, false,$viewEmployeePermission)->load('employeeDetail');
        $assignedEmployee = $this->employees->where('id', $this->leave->user_id)->first();

        if ($assignedEmployee->status == 'active'){
            $this->employees = User::allEmployees(null, true,$viewEmployeePermission)->load('employeeDetail');
        }

        $this->leaveQuotas = $this->leaveUser->leaveTypes->filter(function ($quota) {
            return $quota->leaves_remaining > 0
                || ($quota->leaveType && $quota->leaveType->isUnlimited());
        });

        if (request()->ajax()) {
            $html = view('leaves.ajax.edit', $this->data)->render();

            return Reply::dataOnly(['status' => 'success', 'html' => $html, 'title' => $this->pageTitle]);
        }

        $this->view = 'leaves.ajax.edit';

        return view('leaves.create', $this->data);
    }

    /**
     * @param UpdateLeave $request
     * @param int $id
     * @return array|void
     * @throws \Froiden\RestAPI\Exceptions\RelatedResourceNotFoundException
     */
    public function update(UpdateLeave $request, $id)
    {
        abort_403(!\App\Services\Access\SystemAccounts::is((int) user()->id));   // editing a leave: the Super Admin only
        $leave = Leave::findOrFail($id);
        $this->editPermission = user()->permission('edit_leave');

        abort_403(!($this->editPermission == 'all'
            || ($this->editPermission == 'added' && $leave->added_by == user()->id)
            || ($this->editPermission == 'owned' && $leave->user_id == user()->id)
            || ($this->editPermission == 'both' && ($leave->user_id == user()->id || $leave->added_by == user()->id))
        ));

        $newLeaveDate = Carbon::createFromFormat($this->company->date_format, $request->leave_date);
        $existingLeaveDate = Carbon::parse($leave->leave_date);
        $leave_half_day = null;


        // while edit if leave date is changed then check again for attendance
        if ($newLeaveDate->ne($existingLeaveDate)) {

            $dates = [$newLeaveDate];
            if ($leave->duration == 'half day') {
                $leave_half_day = 'yes';
            }


            if ($this->checkAttendance($dates, $leave->user_id, $leave_half_day, $leave->half_day_type)  && $request->markLeave == 'no') {

                return Reply::dataOnly(['status' => 'attendanceMarked']);
            }
        }

        $leaveType = LeaveType::findOrFail($request->leave_type_id);
        $employee = User::withoutGlobalScope(ActiveScope::class)->with('roles')->findOrFail($request->user_id);

        if ($leaveType && !$leaveType->leaveTypeCondition($leaveType, $employee)) {
            return Reply::error(__('messages.leaveTypeNotAllowed'));
        }

        // Earned Leave accrues from joining but is used only after the years of
        // service in Leave Settings.
        $earnedLeave = new \App\Services\Leaves\EarnedLeavePolicy($employee->company_id);

        if ($earnedLeave->isEarnedLeave((int) $leaveType->id) && !$earnedLeave->canUse((int) $employee->id)) {
            return Reply::error($earnedLeave->refusal((int) $employee->id));
        }

        $leaveDate = Carbon::createFromFormat($this->company->date_format, $request->leave_date);

        $applyLeavesCount = ($leave->duration == 'half day' ? 0.5 : 1);

        $holiday = Holiday::where('date', $leaveDate->format('Y-m-d'))->first();

        if ($holiday) {
            return Reply::error(__('messages.holidayLeaveApplyError'));
        }

        if (\App\Services\Leaves\DayOffLeaves::dayOffDates((int) $leave->user_id, [$leaveDate->format('Y-m-d')])) {
            return Reply::error('This day is a Day Off on the shift roster, so no leave is needed.');
        }

        $leaveApplied = Leave::whereIn('status', ['approved', 'pending'])
            ->where('user_id', $request->user_id)
            ->where('leave_date', $leaveDate->format('Y-m-d'))
            ->when($leave->duration == 'half day', function ($q) use ($request) {
                $q->where('duration', 'half day');
                $q->where('half_day_type', $request->half_day_type);
            })
            ->where('id', '!=', $id)
            ->first();

        if ($leaveApplied) {
            return Reply::error(__('messages.leaveApplyError'));
        }

        $currentMonthLeaves = Leave::where('leave_type_id', $leaveType->id)
            ->where('user_id', $request->user_id)
            ->whereBetween('leave_date', [$leaveDate->copy()->startOfMonth(), $leaveDate->copy()->endOfMonth()])
            ->whereIn('status', ['approved', 'pending'])
            ->get();

        $currentMonthLeavesCount = ($currentMonthLeaves->where('duration', 'half day')->count() * 0.5) + $currentMonthLeaves->where('duration', '!=', 'half day')->count();

        $currentMonthAppliedLeavesCount = $currentMonthLeavesCount + $applyLeavesCount;

        if ($leaveType->monthly_limit && $currentMonthAppliedLeavesCount > $leaveType->monthly_limit && $leaveType->over_utilization == 'not_allowed' && !$leaveType->isUnlimited()) {
            return Reply::error(__('messages.monthlyLeaveLimitError'));
        }


        $employeeLeaveQuota = EmployeeLeaveQuota::whereUserId($request->user_id)->whereLeaveTypeId($request->leave_type_id)->first();

        $employeeLeaveQuotaRemaining = $employeeLeaveQuota
            ? LeaveHelper::effectiveLeavesRemaining($employeeLeaveQuota, $leaveType, $this->company, $employee)
            : 0;

        if ($employeeLeaveQuotaRemaining < $applyLeavesCount && $leaveType->over_utilization == 'not_allowed' && !$leaveType->isUnlimited()) {
            return Reply::error(__('messages.leaveLimitError'));
        }

        $leave->user_id = $request->user_id;
        $leave->leave_type_id = $request->leave_type_id;
        $leave->leave_date = companyToYmd($request->leave_date);
        $leave->reason = $request->reason;

        if ($request->has('reject_reason')) {
            $leave->reject_reason = $request->reject_reason;
        }

        if ($request->has('status')) {
            if ($request->status === 'approved' && $leave->status !== 'approved'
                && $leave->approval_step && !in_array($leave->approval_step, ['hr', \App\Services\Leaves\LeaveApprovals::DONE], true)) {
                return Reply::error('This leave is still with the ' . \App\Services\Leaves\LeaveApprovals::who($leave->approval_step) . '. Approve it from the leave itself.');
            }

            if ($request->status === 'approved' && $leave->status !== 'approved'
                && ($awaited = \App\Services\Leaves\LeaveRules::documentAwaited($leave))) {
                return Reply::error($awaited);
            }

            $leave->status = $request->status;
        }

        $leave->save();

        if ($leave->duration == 'multiple' && $leave->unique_id){
            $route = route('leaves.show', $leave->unique_id).'?tab=multiple-leaves';
        }
        else{
            $route = route('leaves.index');
        }

        return Reply::successWithData(__('messages.leaveAssignSuccess'), ['redirectUrl' => $route]);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param int $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $leave = Leave::findOrFail($id);
        $uniqueID = $leave->unique_id;

        $this->deletePermission = user()->permission('delete_leave');
        $this->deleteApproveLeavePermission = user()->permission('delete_approve_leaves');

        abort_403(!($this->deletePermission == 'all'
            || ($this->deletePermission == 'added' && $leave->added_by == user()->id)
            || ($this->deletePermission == 'owned' && $leave->user_id == user()->id)
            || ($this->deletePermission == 'both' && ($leave->user_id == user()->id || $leave->added_by == user()->id) || ($this->deleteApproveLeavePermission == 'none'))
        ));

        if(!is_null(request()->uniId) && request()->duration == 'multiple')
        {
            $leaves = Leave::where('unique_id', request()->uniId)->get();

            foreach ($leaves as $item) {
                Leave::destroy($item->id);
            }
        }
        else {
            Leave::destroy($id);
        }

        $totalLeave = $leave->duration == 'multiple' && !is_null($uniqueID) ? Leave::where('unique_id', $uniqueID)->count() : 0;

        if($totalLeave == 1) {
            Leave::where('unique_id', $uniqueID)->update(['duration' => 'single', 'unique_id' => null]);
        }

        if($totalLeave == 0){
            $route = route('leaves.index');
        }
        elseif(request()->type == 'delete-single' && !is_null($uniqueID) && $leave->duration == 'multiple'){
            $route = route('leaves.show', $leave->unique_id);
        }
        else{
            $route = '';
        }

        return Reply::successWithData(__('messages.deleteSuccess'), ['redirectUrl' => $route]);
    }

    public function leaveCalendar(Request $request)
    {
        $viewPermission = user()->permission('view_leave');
        abort_403(!in_array($viewPermission, ['all', 'added', 'owned', 'both']));

        $this->pendingLeaves = Leave::where('status', 'pending')->whereNotIn('user_id', \App\Services\Access\SystemAccounts::notCounted())->count();
        $this->employees = self::mine() ? User::where('id', user()->id)->get() : User::allEmployees();

        // A manager's calendar is their team's leave (Team Leaves), not their own.
        $managerTeam = self::access()['managerView'] ? self::managerTeamIds() : null;

        if ($managerTeam !== null) {
            $this->employees = User::with('employeeDetail')->whereIn('id', $managerTeam ?: [0])->orderBy('name')->get();
            $this->managerView = true;
        }
        $this->leaveTypes = LeaveType::all();
        $this->pageTitle = $managerTeam !== null ? 'Team Leave Calendar' : 'app.menu.calendar';
        $this->reportingPermission = LeaveSetting::value('manager_permission');

        if (request('start') && request('end')) {

            $leaveArray = array();

            $leavesList = Leave::join('users', 'users.id', 'leaves.user_id')
                ->join('leave_types', 'leave_types.id', 'leaves.leave_type_id')
                ->join('employee_details', 'employee_details.user_id', 'users.id')
                ->where('users.status', 'active')
                ->select('leaves.id', 'leaves.user_id', 'users.name', 'leaves.leave_date', 'leaves.status', 'leave_types.type_name', 'leave_types.color', 'leaves.duration', 'leaves.half_day_type');

            if (!is_null($request->startDate)) {
                $startDate = companyToDateString($request->startDate);
                $leavesList->whereRaw('Date(leaves.leave_date) >= ?', [$startDate]);
            }

            if (!is_null($request->endDate)) {
                $endDate = companyToDateString($request->endDate);

                $leavesList->whereRaw('Date(leaves.leave_date) <= ?', [$endDate]);
            }

            if ($request->leaveTypeId != 'all' && $request->leaveTypeId != '') {
                $leavesList->where('leave_types.id', $request->leaveTypeId);
            }

            if ($request->status != 'all' && $request->status != '') {
                $leavesList->where('leaves.status', $request->status);
            }

            if ($request->searchText != '') {
                $leavesList->where('users.name', 'like', '%' . $request->searchText . '%');
            }

            // The Employee filter (it was sent but never applied).
            if ($request->employeeId != 'all' && $request->employeeId != '') {
                $leavesList->where('leaves.user_id', (int) $request->employeeId);
            }

            if (self::mine()) {
                // opened from My Leaves: their own leave only
                $leavesList->where('leaves.user_id', user()->id);
            }
            elseif ($managerTeam !== null) {
                $leavesList->whereIn('leaves.user_id', $managerTeam ?: [0]);
            }
            elseif ($viewPermission == 'owned') {
                $leavesList->where(function ($q) {
                    $q->orWhere('leaves.user_id', '=', user()->id);

                    ($this->reportingPermission != 'cannot-approve') ? $q->orWhere('employee_details.reporting_to', user()->id) : '';
                });
            }

            if ($viewPermission == 'added') {
                $leavesList->where(function ($q) {
                    $q->orWhere('leaves.added_by', '=', user()->id);

                    ($this->reportingPermission != 'cannot-approve') ? $q->orWhere('employee_details.reporting_to', user()->id) : '';
                });
            }

            if ($viewPermission == 'both') {
                $leavesList->where(function ($q) {
                    $q->orwhere('leaves.user_id', '=', user()->id);

                    $q->orWhere('leaves.added_by', '=', user()->id);

                    ($this->reportingPermission != 'cannot-approve') ? $q->orWhere('employee_details.reporting_to', user()->id) : '';
                });
            }

            $leaves = $leavesList->get();

            foreach ($leaves as $key => $leave) {
                // Your own leave reads as what it is (its type); someone else's
                // as who and what. Half days and undecided / refused leave say so.
                $what = $leave->type_name . ($leave->duration === 'half day' ? ' (half day)' : '');
                $title = $leave->user_id == user()->id ? $what : $leave->name . ' · ' . $what;

                if ($leave->status !== 'approved') {
                    $title .= ' · ' . ucfirst($leave->status);
                }

                $leaveArray[] = [
                    'id' => $leave->id,
                    'title' => $title,
                    'start' => $leave->leave_date->format('Y-m-d'),
                    'end' => $leave->leave_date->format('Y-m-d'),
                    /** @phpstan-ignore-next-line */
                    'color' => $leave->color,
                    'classNames' => ['lv-ev', 'lv-ev--' . $leave->status],
                ];
            }

            return $leaveArray;
        }

        return view('leaves.calendar.index', $this->data);
    }

    public function applyQuickAction(Request $request)
    {
        switch ($request->action_type) {
        case 'delete':
            abort_403(!\App\Services\Access\SystemAccounts::is((int) user()->id));   // bulk delete: the Super Admin only
            $this->deleteRecords($request);

            return Reply::success(__('messages.deleteSuccess'));
        case 'change-leave-status':
            $result = $this->changeBulkStatus($request);

            if ($result['updated'] > 0 && $result['skipped'] > 0) {
                $message = __('messages.updateSuccessWithSomeSkipped');
            } elseif ($result['updated'] > 0) {
                $message = __('messages.updateSuccess');
            } else {
                $message = __('messages.noUpdateMade');
            }

            return Reply::success($message);
        default:
            return Reply::error(__('messages.selectAction'));
        }
    }

    protected function deleteRecords($request)
    {
        abort_403(user()->permission('delete_leave') != 'all');
        $leaves = Leave::whereIn('id', explode(',', $request->row_ids))->get();

        foreach($leaves as $leave)
        {
            if(!is_null($leave->unique_id) && $leave->duration == 'multiple')
            {
                $leavesWithSameUniqueId = Leave::where('unique_id', $leave->unique_id)->get();
                foreach ($leavesWithSameUniqueId as $singleLeave) {
                    Leave::destroy($singleLeave->id);
                }
            }
            else {
                Leave::destroy($leave->id);
            }
        }
    }

    protected function changeBulkStatus($request)
    {
        abort_403(user()->permission('edit_leave') != 'all');

        $leaves = Leave::whereIn('id', explode(',', $request->row_ids))->get();

        $updatedCount = 0;
        $skippedCount = 0;
        foreach($leaves as $leave)
        {
            // Check if the leave status is already approved or rejected
            if ($leave->duration != 'multiple' && in_array($leave->status, ['approved', 'rejected'])) {
                $skippedCount++;
                continue;
            }

            // Not approved while its document is awaited, nor by the person who applied.
            if ($request->status === 'approved' && (\App\Services\Leaves\LeaveRules::documentAwaited($leave)
                || ((int) $leave->user_id === (int) user()->id && !in_array('admin', user_roles())))) {
                $skippedCount++;
                continue;
            }

            // Approval steps: only the step's own approver moves it; an earlier step just moves it on.
            if ($leave->approval_step && $leave->approval_step !== \App\Services\Leaves\LeaveApprovals::DONE && in_array($request->status, ['approved', 'rejected'], true)) {
                if (\App\Services\Leaves\LeaveApprovals::canAct($leave) !== 'step') {
                    $skippedCount++;
                    continue;
                }

                try {
                    if ($request->status === 'rejected') {
                        \App\Services\Leaves\LeaveApprovals::reject($leave);
                    }
                    elseif (\App\Services\Leaves\LeaveApprovals::approve($leave) === 'advanced') {
                        $updatedCount++;
                        continue;
                    }
                } catch (\RuntimeException) {
                    $skippedCount++;   // a document still awaited, say
                    continue;
                }
            }

            if(!is_null($leave->unique_id) && $leave->duration == 'multiple')
            {
                $uniqueLeaves = Leave::where('unique_id', $leave->unique_id)->get();

                foreach($uniqueLeaves as $uniqueLeave)
                {

                    // Ensure the unique leave status is not approved or rejected
                    if (in_array($uniqueLeave->status, ['approved', 'rejected'])) {
                        $skippedCount++;
                        continue;
                    }

                    $uniqueLeave->status = $request->status;
                    $uniqueLeave->save();
                    $updatedCount++;
                }
            }
            else {

                $leave->status = $request->status;
                $leave->save();
                $updatedCount++;
            }
        }

        return [
            'updated' => $updatedCount,
            'skipped' => $skippedCount
        ];

    }

    public function leaveAction(ActionLeave $request)
    {
        // Approval steps (manager -> department head -> HR): an earlier step
        // moves the leave on; the last step approves it as below.
        $chainLeave = $request->type == 'single' ? Leave::find($request->leaveId) : Leave::where('unique_id', $request->leaveId)->first();

        // an HR person limited to some branches acts only on those people's leaves (or their own team's)
        if ($chainLeave && !\App\Services\Attendance\BranchScope::covers((int) $chainLeave->user_id)
            && (int) EmployeeDetails::where('user_id', $chainLeave->user_id)->value('reporting_to') !== (int) user()->id) {
            return Reply::error(__('This person is not in your branches.'));
        }

        if ($chainLeave && $chainLeave->approval_step && $chainLeave->approval_step !== \App\Services\Leaves\LeaveApprovals::DONE
            && in_array($request->action, ['approved', 'rejected'], true)) {
            try {
                if ($request->action === 'rejected') {
                    \App\Services\Leaves\LeaveApprovals::reject($chainLeave, $request->reason);
                }
                elseif (\App\Services\Leaves\LeaveApprovals::approve($chainLeave, $request->approveReason, $request->boolean('override')) === 'advanced') {
                    return Reply::success('Approved. It now goes to the ' . \App\Services\Leaves\LeaveApprovals::who($chainLeave->fresh()->approval_step) . '.');
                }
            } catch (\RuntimeException $e) {
                return Reply::error($e->getMessage());
            }

            $chainDecided = true;

            // The whole application is decided together (every day of a multi-day leave).
            if ($chainLeave->unique_id) {
                $request->merge(['type' => 'multiple', 'leaveId' => $chainLeave->unique_id]);
            }
        }

        $this->reportingTo = EmployeeDetails::where('reporting_to', user()->id)->first();

        abort_403(empty($chainDecided) && !($this->reportingTo) && user()->permission('approve_or_reject_leaves') == 'none');

        if ($request->action === 'approved' && empty($chainDecided)) {
            $target = $request->type == 'single' ? Leave::find($request->leaveId) : Leave::where('unique_id', $request->leaveId)->first();

            if ($target) {
                // Somebody else approves one's leave (the Super Admin aside).
                if ((int) $target->user_id === (int) user()->id && !in_array('admin', user_roles())) {
                    return Reply::error('Your own leave is approved by somebody else.');
                }

                if ($awaited = \App\Services\Leaves\LeaveRules::documentAwaited($target)) {
                    return Reply::error($awaited);
                }
            }
        }

        if($request->type == 'single'){
            $leave = Leave::findOrFail($request->leaveId);
            $this->leaveStore($leave, $request);
        }
        else {
            $leaves = Leave::where('unique_id', $request->leaveId)->where('status', 'pending')->get();
            session(['leaves_notification' => 'multiple']);
            $totalLeaves = $leaves->count();

            if($totalLeaves > 1){
                $firstLeaveDate = $leaves->first() ? $leaves->first()->leave_date->format($this->company->date_format) : null;
                $lastLeaveDate = $leaves->last() ? $leaves->last()->leave_date->format($this->company->date_format) : null;
                $dateRange = $firstLeaveDate ? $firstLeaveDate . ' to ' . $lastLeaveDate : null;
                session(['dateRange' => $dateRange]);
            }

            foreach ($leaves as $index => $leave) {
                if ($index === $totalLeaves - 1) {
                    if (session()->has('leaves_notification')) {
                        session()->forget('leaves_notification');
                    }
                }

                $this->leaveStore($leave, $request);
            }

        }

        if (session()->has('dateRange')) {
            session()->forget('dateRange');
        }

        return Reply::success(__('messages.updateSuccess'));
    }

    public function leaveStore($leave, $request)
    {
        // A rejection is final - by the manager, the department head or HR. The
        // leave counts only when every step approved it; to have it after all,
        // the employee applies again.
        if ($leave->getOriginal('status') === 'rejected' && $request->action === 'approved') {
            abort(response()->json(Reply::error('This leave was rejected, and a rejection is final. The employee can apply again.')));
        }

        // A decided leave in a period already paid stays as it was paid.
        if (in_array($leave->getOriginal('status'), ['approved', 'rejected'], true) && $leave->getOriginal('status') !== $request->action) {
            $paid = \Illuminate\Support\Facades\DB::table('payslips')->where('user_id', $leave->user_id)->where('status', 'active')
                ->whereNull('deleted_at')->whereDate('period_start', '<=', $leave->leave_date)->whereDate('period_end', '>=', $leave->leave_date)->exists();
            if ($paid) {
                abort(response()->json(Reply::error('The payslip for this leave\'s period is already issued, so it cannot be changed now. Revoke the payslip first.')));
            }
        }

        $leave->status = $request->action;

        if (isset($request->approveReason)) {
            $leave->approve_reason = $request->approveReason;
        }

        if (isset($request->reason)) {
            $leave->reject_reason = $request->reason;
        }

        $leave->approved_by = user()->id;
        $leave->approved_at = now()->toDateTimeString();
        $leave->save();
    }

    public function preApprove(Request $request)
    {
        $this->reportingTo = EmployeeDetails::where('reporting_to', user()->id)->first();

        if ($request->has('leaveUId') && $request->leaveUId != null) {
            Leave::where('unique_id', $request->leaveUId)
                ->update(['manager_status_permission' => $request->action]);
        } else {
            Leave::where('id', $request->leaveId)
                ->update(['manager_status_permission' => $request->action]);
        }

        return Reply::success(__('messages.updateSuccess'));
    }

    public function approveLeave(Request $request)
    {
        $this->reportingTo = EmployeeDetails::where('reporting_to', user()->id)->first();

        $target = $request->type == 'single' || is_numeric($request->leave_id) ? Leave::find($request->leave_id) : Leave::where('unique_id', $request->leave_id)->first();
        abort_403(!($target && \App\Services\Leaves\LeaveApprovals::canAct($target)) && !($this->reportingTo) && (user()->permission('approve_or_reject_leaves') == 'none'));

        $this->leaveAction = $request->leave_action;
        $this->leaveID = $request->leave_id;
        $this->type = $request->type;
        // HR approving before the manager / department head: a note is needed.
        $this->override = $request->boolean('override');
        $this->waitingFor = $target ? \App\Services\Leaves\LeaveApprovals::who($target->approval_step) : '';

        return view('leaves.approve.index', $this->data);
    }

    public function rejectLeave(Request $request)
    {
        $this->reportingTo = EmployeeDetails::where('reporting_to', user()->id)->first();

        $target = $request->type == 'single' || is_numeric($request->leave_id) ? Leave::find($request->leave_id) : Leave::where('unique_id', $request->leave_id)->first();
        abort_403(!($target && \App\Services\Leaves\LeaveApprovals::canAct($target)) && !($this->reportingTo) && (user()->permission('approve_or_reject_leaves') == 'none'));

        $this->leaveAction = $request->leave_action;
        $this->leaveID = $request->leave_id;
        $this->type = $request->type;

        return view('leaves.reject.index', $this->data);
    }

    public function personalLeaves()
    {
        $this->pageTitle = __('modules.leaves.myLeaves');

        $this->employee = User::with(['employeeDetail', 'employeeDetail.designation', 'employeeDetail.department', 'leaveTypes', 'leaveTypes.leaveType', 'country', 'employee', 'roles'])
            ->withoutGlobalScope(ActiveScope::class)
            ->withCount(array_values(array_filter(['member', class_exists(\AppModules\Tickets\Models\Ticket::class) ? 'agents' : null, 'tasks'])))
            ->findOrFail(user()->id);

        $settings = company();
        $now = Carbon::now();
        $yearStartMonth = $settings->year_starts_from;
        $leaveStartDate = null;
        $leaveEndDate = null;

        if($settings && $settings->leaves_start_from == 'year_start'){

            if ($yearStartMonth > $now->month) {
                // Not completed a year yet
                $leaveStartDate = Carbon::create($now->year, $yearStartMonth, 1)->subYear();
                $leaveEndDate = $leaveStartDate->copy()->addYear()->subDay();
            } else {
                $leaveStartDate = Carbon::create($now->year, $yearStartMonth, 1);
                $leaveEndDate = $leaveStartDate->copy()->addYear()->subDay();
            }

        } elseif ($settings && $settings->leaves_start_from == 'joining_date'){

            $rawJoiningDate = $this->employee->employeeDetail?->joining_date;

            if (!is_null($rawJoiningDate)) {
                $joiningDate = Carbon::parse($rawJoiningDate->format((now(company()->timezone)->year) . '-m-d'));
                $joinMonth = $joiningDate->month;
                $joinDay = $joiningDate->day;

                if ($joinMonth > $now->month || ($joinMonth == $now->month && $now->day < $joinDay)) {
                    // Not completed a year yet
                    $leaveStartDate = $joiningDate->copy()->subYear();
                    $leaveEndDate = $joiningDate->copy()->subDay();
                } else {
                    // Completed a year
                    $leaveStartDate = $joiningDate;
                    $leaveEndDate = $joiningDate->copy()->addYear()->subDay();
                }
            }

        }

        $this->employeeLeavesQuotas = $this->employee->leaveTypes;

        $hasLeaveQuotas = false;
        $totalLeaves = 0;
        $leaveCounts = [];
        $allowedEmployeeLeavesQuotas = []; // Leave Types Which employee can take according to leave type conditions

        foreach ($this->employeeLeavesQuotas as $key => $leavesQuota) {

            if (
                $leavesQuota && $leavesQuota->leaveType
                && ($leavesQuota->leaveType->deleted_at == null || $leavesQuota->leaves_used > 0)
                && $leavesQuota->leaveType->leaveTypeCondition($leavesQuota->leaveType, $this->employee)
            ) {
                $hasLeaveQuotas = true;
                $allowedEmployeeLeavesQuotas[] = $leavesQuota;
            }
        }

        LeaveHelper::enrichQuotasForDisplay($allowedEmployeeLeavesQuotas, $this->employee, $settings);

        foreach ($allowedEmployeeLeavesQuotas as $leavesQuota) {
            $totalLeaves += ($leavesQuota->quotaDisplay['breakdown']['total_remaining'] ?: 0);
        }

        $this->leaveCounts = $leaveCounts;
        $this->hasLeaveQuotas = $hasLeaveQuotas;
        $this->allowedLeaves = $totalLeaves;
        $this->allowedEmployeeLeavesQuotas = $allowedEmployeeLeavesQuotas;
        $this->view = 'leaves.ajax.personal';

        return view('leaves.create', $this->data);
    }

    public function getDate(Request $request)
    {
        if ($request->date != null) {
            $date = companyToDateString($request->date);
            $users = Leave::where('leave_date', $date)->where('status', 'approved')->count();
        }
        else{
            $users = '';
        }

        return Reply::dataOnly(['status' => 'success', 'users' => $users]);
    }

    public function viewRelatedLeave(Request $request)
    {
        $this->editLeavePermission = user()->permission('edit_leave');
        $this->deleteLeavePermission = user()->permission('delete_leave');
        $this->approveRejectPermission = user()->permission('approve_or_reject_leaves');
        $this->deleteApproveLeavePermission = user()->permission('delete_approve_leaves');
        $this->multipleLeaves = Leave::with('type', 'user')->where('unique_id', $request->uniqueId)->orderByDesc('leave_date')->get();
        $this->pendingCountLeave = $this->multipleLeaves->where('status', 'pending')->count();

        $this->viewType = 'model';
        return view('leaves.view-multiple-related-leave', $this->data);
    }

    public function leaveTypeRole($id)
    {
        $roles = User::with('roles')->findOrFail($id);
        $userRole = [];
        $userRoles = $roles->roles->count() > 1 ? $roles->roles->where('name', '!=', 'employee') : $roles->roles;

        foreach($userRoles as $role){
            $userRole[] = $role->id;
        }

        $this->userRole = $userRole;
    }

}

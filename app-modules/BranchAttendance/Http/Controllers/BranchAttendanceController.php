<?php

namespace AppModules\BranchAttendance\Http\Controllers;

use App\Helper\Reply;
use App\Http\Controllers\AccountBaseController;
use App\Services\Attendance\BranchCalendar;
use App\Services\Attendance\BranchScope;
use App\Services\Attendance\ShiftResolver;
use App\Services\Payroll\AttendanceDays;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Settings > Branch Attendance: for each branch, from which date its own rules apply, its default shift
 * (for people with no shift of their own) and its week offs (every week, or some weeks: 2nd and 4th Saturday).
 * Also the shifts that keep their own working days whatever the branch says (7-day or rotational shifts).
 */
class BranchAttendanceController extends AccountBaseController
{
    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'Branch Attendance';
        $this->activeSettingMenu = 'branch_attendance';

        $this->middleware(function ($request, $next) {
            abort_403(user()->permission('manage_attendance_setting') !== 'all');

            return $next($request);
        });
    }

    public function index()
    {
        $profiles = BranchCalendar::profiles();
        $shifts = $this->shiftList()->keyBy('id');
        $defaultShift = DB::table('attendance_settings')->where('company_id', company()->id)->value('default_employee_shift');
        $year = (int) now()->year;

        $staff = DB::table('employee_details as d')->join('users as u', 'u.id', '=', 'd.user_id')->where('u.status', 'active')
            ->whereNotNull('d.branch_id')->selectRaw('d.branch_id, count(*) as n')->groupBy('d.branch_id')->pluck('n', 'branch_id');

        $holidays = DB::table('holidays')->where('company_id', company()->id)->whereYear('date', $year)
            ->get(BranchCalendar::holidaysHaveBranches() ? ['branch_id_json'] : [DB::raw('null as branch_id_json')]);

        $this->rows = DB::table('branches')->where('company_id', company()->id)->where('status', 1)->orderBy('branch_name')->get(['id', 'branch_name'])
            ->map(function ($b) use ($profiles, $shifts, $defaultShift, $staff, $holidays) {
                $p = $profiles[(int) $b->id] ?? null;
                $shiftId = $p?->default_shift_id ?: $defaultShift;

                return (object) [
                    'id' => $b->id,
                    'name' => $b->branch_name,
                    'staff' => (int) ($staff[$b->id] ?? 0),
                    'from' => $p?->effective_from,
                    'shift' => $shifts[$shiftId] ?? null,
                    'shift_is_own' => (bool) $p?->default_shift_id,
                    'week' => BranchCalendar::describe($p?->week_offs ?: ($shifts[$shiftId] ?? null ? BranchCalendar::fromShift($shifts[$shiftId]) : null)),
                    'week_set' => (bool) $p?->week_offs,
                    'clock' => $this->clockText($p),
                    'holidays' => $holidays->filter(fn ($h) => BranchCalendar::holidayCoversBranch($h->branch_id_json, (int) $b->id))->count(),
                    'only_here' => $holidays->filter(fn ($h) => $h->branch_id_json && BranchCalendar::holidayCoversBranch($h->branch_id_json, (int) $b->id))->count(),
                ];
            });

        $this->year = $year;
        $this->noBranch = DB::table('employee_details as d')->join('users as u', 'u.id', '=', 'd.user_id')->where('u.status', 'active')->whereNull('d.branch_id')->count();
        $this->ownWeekShifts = $this->shiftList()->filter(fn ($s) => !empty($s->own_week_offs))->pluck('shift_name')->all();

        return view('branchattendance::index', $this->data);
    }

    public function edit(int $branch)
    {
        $this->branch = DB::table('branches')->where('company_id', company()->id)->where('id', $branch)->first();
        abort_if(!$this->branch, 404);

        $this->profile = BranchCalendar::profiles()[$branch] ?? null;
        $this->shifts = $this->shiftList();
        $defaultId = DB::table('attendance_settings')->where('company_id', company()->id)->value('default_employee_shift');
        $this->companyShift = $this->shifts->firstWhere('id', $defaultId);
        $this->settings = DB::table('attendance_settings')->where('company_id', company()->id)->first(['clock_in_photo', 'clock_in_location', 'radius_check', 'radius']);
        $this->offices = $this->officeList();

        return $this->panel('branchattendance::form', __('Branch Attendance') . ': ' . $this->branch->branch_name);
    }

    public function update(Request $request, int $branch)
    {
        $row = DB::table('branches')->where('company_id', company()->id)->where('id', $branch)->first();
        abort_if(!$row, 404);

        $from = (string) $request->effective_from;

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !checkdate((int) substr($from, 5, 2), (int) substr($from, 8, 2), (int) substr($from, 0, 4))) {
            return Reply::error(__('Pick the date these rules start from.'));
        }

        $shiftId = (int) $request->default_shift_id ?: null;

        if ($shiftId && !$this->shiftList()->firstWhere('id', $shiftId)) {
            return Reply::error(__('Pick a shift from the list.'));
        }

        // week[day] = work | all | some, nth[day][] = 1..5
        $input = [];

        foreach (BranchCalendar::WEEKDAYS as $day => $name) {
            $mode = $request->input("week.$day");

            if ($mode === 'all') {
                $input[$day] = 'all';
            } elseif ($mode === 'some') {
                $nth = (array) $request->input("nth.$day", []);

                if (!$nth) {
                    return Reply::error(__('For :day, tick which weeks are off, or choose Every week.', ['day' => __($name)]));
                }
                $input[$day] = $nth;
            }
        }

        $rule = BranchCalendar::clean($input);

        if (count(array_filter($rule, fn ($v) => $v === 'all')) === 7) {
            return Reply::error(__('At least one day of the week has to be a working day.'));
        }

        // clock-in rules: empty = as Attendance Settings
        $level = fn ($v) => in_array($v, ['off', 'optional', 'mandatory'], true) ? $v : null;
        $radius = $request->filled('radius') ? (int) $request->radius : null;

        if ($radius !== null && ($radius < 10 || $radius > 100000)) {
            return Reply::error(__('Distance allowed must be between 10 and 100000 metres.'));
        }

        $office = (int) $request->company_address_id ?: null;

        if ($office && !$this->officeList()->firstWhere('id', $office)) {
            return Reply::error(__('Pick an office from the list.'));
        }

        $radiusCheck = in_array($request->radius_check, ['yes', 'no'], true) ? $request->radius_check : null;
        $companyRadius = DB::table('attendance_settings')->where('company_id', company()->id)->value('radius');

        if ($radiusCheck === 'yes' && !$radius && !$companyRadius) {
            return Reply::error(__('Enter the distance allowed.'));
        }

        // Sick leave in probation a pay month: empty = no limit, in half days
        $sick = $request->filled('probation_sick_days') ? (float) $request->probation_sick_days : null;

        if ($sick !== null && ($sick < 0 || $sick > 31 || fmod($sick * 2, 1) != 0)) {
            return Reply::error(__('Sick leave in probation must be 0 to 31 days, in half days.'));
        }

        DB::table('branch_attendance_profiles')->updateOrInsert(['company_id' => company()->id, 'branch_id' => $branch], [
            'probation_sick_days' => $sick,
            'effective_from' => $from,
            'default_shift_id' => $shiftId,
            'week_offs' => $rule ? json_encode($rule) : null,
            'clock_in_photo' => $level($request->clock_in_photo),
            'clock_in_location' => $level($request->clock_in_location),
            'radius_check' => $radiusCheck,
            'radius' => $radius,
            'company_address_id' => $office,
            'updated_by' => user()->id,
            'updated_at' => now(),
            'created_at' => now(),
        ]);

        // optionally move everyone in the branch to that shift from today (days already passed stay)
        $moved = 0;

        if ($request->boolean('move_staff')) {
            if (!$shiftId) {
                return Reply::error(__('Pick the default shift to move people to.'));
            }

            $today = now(company()->timezone)->toDateString();
            $people = DB::table('employee_details as d')->join('users as u', 'u.id', '=', 'd.user_id')
                ->where('u.status', 'active')->where('d.branch_id', $branch)->pluck('d.user_id');

            foreach ($people as $userId) {
                app(\App\Services\Attendance\ShiftAssignments::class)->assign((int) $userId, $shiftId, $today, user()->id, 'Branch default shift');
                $moved++;
            }
        }

        ShiftResolver::reset();
        AttendanceDays::forgetShared();

        return Reply::success($moved ? __('Saved. :v1 people are on the shift from today.', ['v1' => $moved]) : __('Saved.'));
    }

    /** The shifts that keep their own working days whatever the branch says. */
    public function shifts()
    {
        $this->shifts = $this->shiftList();

        return $this->panel('branchattendance::shifts', __('Shifts with their own working days'));
    }

    public function saveShifts(Request $request)
    {
        $ids = $this->shiftList()->pluck('id')->intersect(array_map('intval', (array) $request->input('own', [])))->values()->all();

        DB::table('employee_shifts')->where('company_id', company()->id)->update(['own_week_offs' => 0]);

        if ($ids) {
            DB::table('employee_shifts')->whereIn('id', $ids)->update(['own_week_offs' => 1]);
        }

        ShiftResolver::reset();
        AttendanceDays::forgetShared();

        return Reply::success(__('Saved.'));
    }

    /** Which branches each HR person looks after (none ticked = every branch). */
    public function hrAccess()
    {
        $this->people = $this->hrPeople();
        $this->branches = DB::table('branches')->where('company_id', company()->id)->where('status', 1)->orderBy('branch_name')->get(['id', 'branch_name']);
        $this->access = BranchScope::ready()
            ? DB::table('hr_branch_access')->get(['user_id', 'branch_id'])->groupBy('user_id')->map(fn ($g) => $g->pluck('branch_id')->map(fn ($b) => (int) $b)->all())->all()
            : [];

        return $this->panel('branchattendance::hr-access', __('HR branch access'));
    }

    public function saveHrAccess(Request $request)
    {
        if (!BranchScope::ready()) {
            return Reply::error(__('Please reload the page and try again.'));
        }

        $people = $this->hrPeople()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $branchIds = DB::table('branches')->where('company_id', company()->id)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $input = (array) $request->input('access', []);

        DB::transaction(function () use ($people, $branchIds, $input) {
            foreach ($people as $userId) {
                $ticked = array_values(array_intersect($branchIds, array_map('intval', (array) ($input[$userId] ?? []))));
                // every branch ticked = the same as none: every branch, including new ones later
                $ticked = count($ticked) === count($branchIds) ? [] : $ticked;

                DB::table('hr_branch_access')->where('user_id', $userId)->whereNotIn('branch_id', $ticked ?: [0])->delete();

                foreach ($ticked as $branchId) {
                    DB::table('hr_branch_access')->updateOrInsert(['user_id' => $userId, 'branch_id' => $branchId],
                        ['added_by' => user()->id, 'updated_at' => now(), 'created_at' => now()]);
                }
            }
        });

        BranchScope::reset();

        return Reply::success(__('Saved.'));
    }

    /** People with the HR role, and anyone already limited to branches. */
    protected function hrPeople()
    {
        $limited = BranchScope::ready() ? DB::table('hr_branch_access')->pluck('user_id')->all() : [];

        return DB::table('users')->where('users.company_id', company()->id)->where('users.status', 'active')
            ->where(function ($q) use ($limited) {
                $q->whereIn('users.id', DB::table('role_user')->join('roles', 'roles.id', '=', 'role_user.role_id')->where('roles.name', 'hr')->select('role_user.user_id'))
                    ->orWhereIn('users.id', $limited ?: [0]);
            })
            ->whereNotIn('users.id', \App\Services\Access\SystemAccounts::hiddenTests())
            ->orderBy('users.name')->get(['users.id', 'users.name']);
    }

    /** The branch's own clock-in rules in a few words, or "As Attendance Settings". */
    protected function clockText(?object $p): string
    {
        $levels = ['off' => __('Off'), 'optional' => __('Optional'), 'mandatory' => __('Mandatory')];
        $parts = [];

        if ($p?->clock_in_photo) {
            $parts[] = __('Photo') . ': ' . ($levels[$p->clock_in_photo] ?? $p->clock_in_photo);
        }

        if ($p?->clock_in_location) {
            $parts[] = __('Location') . ': ' . ($levels[$p->clock_in_location] ?? $p->clock_in_location);
        }

        if ($p?->radius_check === 'yes') {
            $parts[] = __('Near the office') . ($p->radius ? ' (' . $p->radius . ' m)' : '');
        } elseif ($p?->radius_check === 'no') {
            $parts[] = __('Anywhere');
        }

        return $parts ? implode(' · ', $parts) : __('As Attendance Settings');
    }

    protected function officeList()
    {
        return DB::table('company_addresses')->where('company_id', company()->id)->orderByDesc('is_default')->orderBy('id')->get(['id', 'location', 'address', 'latitude']);
    }

    protected function shiftList()
    {
        return DB::table('employee_shifts')->where('company_id', company()->id)->whereRaw("LOWER(TRIM(shift_name)) <> 'day off'")->orderBy('shift_name')->get();
    }

    /** A side panel, or the same thing as its own page. */
    protected function panel(string $view, string $title)
    {
        $this->pageTitle = $title;
        $this->view = $view;

        if (request()->ajax()) {
            return Reply::dataOnly(['status' => 'success', 'html' => view($view, $this->data)->render(), 'title' => $title]);
        }

        return view('crm::page', $this->data);
    }
}

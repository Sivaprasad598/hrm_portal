<?php

namespace AppModules\UserActivity\Http\Controllers;

use AppModules\Crm\Services\Sheet;
use AppModules\Shifts\Http\Controllers\ShiftsBaseController;
use AppModules\UserActivity\Services\ActivityLog;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * HR -> User Activity. Without a person: who was on, day by day (first and last action, active time, counts).
 * With a person: every action from sign-in to sign-out, day by day, with the device and IP. Read only, apart from
 * how long rows are kept. The admin role has it; others through Assign Menus.
 */
class UserActivityController extends ShiftsBaseController
{
    /** a gap longer than this is not counted as active time */
    private const IDLE_MINUTES = 10;

    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'User Activity';

        $this->middleware(function ($request, $next) {
            abort_403(!self::isAdmin((int) user()->id));

            return $next($request);
        })->except('beacon');
    }

    /** Only the two admin roles (Super Admin and Admin) see this page; Assign Menus cannot hand it to anybody else. */
    public const ADMIN_ROLES = ['admin', 'manager_admin'];

    public static function isAdmin(int $userId): bool
    {
        return DB::table('role_user')->join('roles', 'roles.id', '=', 'role_user.role_id')
            ->where('role_user.user_id', $userId)->whereIn('roles.name', self::ADMIN_ROLES)->exists();
    }

    public function index(Request $request)
    {
        $tz = company()->timezone ?: 'Asia/Kolkata';
        $from = $this->day($request->from) ?: Carbon::now($tz)->toDateString();
        $to = $this->day($request->to) ?: $from;

        if ($to < $from) {
            [$from, $to] = [$to, $from];
        }

        $person = (int) $request->person ?: null;
        $show = array_key_exists((string) $request->show, ActivityLog::GROUPS) ? $request->show : null;
        $this->from = $from;
        $this->to = $to;
        $this->person = $person;
        $this->show = $show;
        $this->devices = ['Computer', 'Phone', 'Tablet', 'Mobile app'];
        $this->people = DB::table('users as u')->leftJoin('employee_details as ed', 'ed.user_id', '=', 'u.id')->where('u.company_id', company()->id)
            ->whereNotIn('u.id', \App\Services\Access\SystemAccounts::hidden())
            ->orderBy('u.name')->get(['u.id', 'u.name', 'u.status', 'ed.employee_id as code']);

        // a hidden login (Super Admin) is left out of the list, but can still be looked at from its line
        if ($person && !$this->people->contains('id', $person)) {
            $extra = DB::table('users as u')->leftJoin('employee_details as ed', 'ed.user_id', '=', 'u.id')->where('u.id', $person)->where('u.company_id', company()->id)
                ->first(['u.id', 'u.name', 'u.status', 'ed.employee_id as code']);

            if ($extra) {
                $this->people->prepend($extra);
            }
        }
        $this->pageNames = $this->pageNames();
        $this->settings = ActivityLog::settings((int) company()->id);
        $this->moduleMap = $this->moduleMap();
        $this->modules = collect($this->moduleMap['routes'])->values()->merge(array_values(self::MODULES))->merge(array_values(self::WORDS))
            ->reject(fn ($m) => in_array($m, self::PERSONAL, true))->unique()->sort()->values()->merge(['Mobile app', 'Sign in / out', 'Other'])->all();
        $module = in_array($request->module, $this->modules, true) ? $request->module : null;
        $this->module = $module;

        $this->metrics = $this->metrics($person, $tz);
        $base = $this->filtered($request, $from, $to, $tz);

        if ($module) {
            // the pages (routes) of that module among the ones used in these dates
            $pageIds = (clone $base)->whereNotNull('l.page_id')->distinct()->pluck('l.page_id');
            $wanted = DB::table('user_activity_texts')->whereIn('id', $pageIds->all() ?: [0])->pluck('text', 'id')
                ->filter(fn ($page) => self::moduleOf($page, $this->moduleMap) === $module)->keys()->all();
            $base->whereIn('l.page_id', $wanted ?: [0]);
        }
        $n = (clone $base)->groupBy('l.kind')->selectRaw('l.kind, count(*) as n')->pluck('n', 'kind');
        $this->total = $n->sum();
        $this->counts = collect(ActivityLog::GROUPS)->map(fn ($g) => $n->only($g[1])->sum());

        if ($show) {
            $base->whereIn('l.kind', ActivityLog::GROUPS[$show][1]);
        }

        if ($person) {
            $this->days = $this->summary(clone $base, $tz);
            $listed = (clone $base)->leftJoin('user_activity_texts as p', 'p.id', '=', 'l.page_id')->leftJoin('user_activity_texts as d', 'd.id', '=', 'l.detail_id')
                ->leftJoin('user_activity_clients as c', 'c.id', '=', 'l.client_id')
                ->orderBy('l.at')->orderBy('l.id')
                ->select('l.id', 'l.at', 'l.kind', 'l.status', 'p.text as page', 'd.text as detail', 'c.device', 'c.browser', 'c.os', 'c.ip');

            if (Sheet::asked($request)) {
                return $this->timelineFile($listed->limit(50000)->get(), $tz, $request->format);
            }

            $perPage = in_array((int) $request->per_page, [50, 100, 250, 500], true) ? (int) $request->per_page : 100;
            $this->rows = $listed->paginate($perPage)->withQueryString();
            $this->who = $this->people->firstWhere('id', $person);

            return view('useractivity::index', $this->data);
        }

        $days = $this->summary(clone $base, $tz);

        if (Sheet::asked($request)) {
            return $this->summaryFile($days, $request->format);
        }

        $perPage = $this->perPage();
        $page = max(1, (int) $request->page);
        $this->rows = (new LengthAwarePaginator($days->forPage($page, $perPage)->values(), $days->count(), $perPage, $page,
            ['path' => $request->url(), 'query' => $request->query()]));

        return view('useractivity::index', $this->data);
    }

    /** The click tracker's batch: clicks, reloads, leaving a page - the signed-in person's own only. */
    public function beacon(Request $request)
    {
        $user = user();
        $events = json_decode((string) $request->input('e'), true);

        if (!$user || !is_array($events)) {
            return response()->noContent();
        }

        $clientNow = (float) $request->input('n') ?: microtime(true) * 1000;
        $client = ActivityLog::client($request);

        foreach (array_slice($events, 0, 200) as $e) {
            $kind = is_array($e) ? ActivityLog::kindOf((string) ($e['k'] ?? '')) : null;

            if (!in_array($kind, [ActivityLog::CLICK, ActivityLog::RELOAD, ActivityLog::LEAVE], true)) {
                continue;
            }

            // when it happened, by the browser's clock relative to when it sent the batch (never in the future, at most a day back)
            $ago = (int) min(86400000, max(0, $clientNow - (float) ($e['t'] ?? $clientNow)));
            $path = mb_substr((string) ($e['p'] ?? ''), 0, 255);
            ActivityLog::add((int) $user->id, $user->company_id ? (int) $user->company_id : null, $kind, ActivityLog::pageFor($path),
                $kind === ActivityLog::CLICK ? mb_substr((string) ($e['l'] ?? ''), 0, 200) : $path, $client, null, now()->subMilliseconds($ago));
        }

        return response()->noContent();
    }

    public function settings()
    {
        $this->settings = ActivityLog::settings((int) company()->id);

        return $this->panel('useractivity::settings', 'User activity settings');
    }

    public function saveSettings(Request $request)
    {
        $days = (int) $request->keep_days;

        return $this->attempt(function () use ($days, $request) {
            if ($days < 7 || $days > 1095) {
                throw new RuntimeException('Keep the activity for 7 to 1095 days.');
            }

            DB::table('user_activity_settings')->updateOrInsert(['company_id' => company()->id],
                ['keep_days' => $days, 'track_clicks' => $request->boolean('track_clicks'), 'updated_at' => now()]);

            return 'Saved.';
        });
    }

    private function filtered(Request $request, string $from, string $to, string $tz)
    {
        $search = trim((string) $request->search);

        return DB::table('user_activity_logs as l')->where('l.company_id', company()->id)
            ->where('l.at', '>=', Carbon::parse($from, $tz)->startOfDay()->utc())
            ->where('l.at', '<=', Carbon::parse($to, $tz)->endOfDay()->utc())
            ->when((int) $request->person, fn ($q, $v) => $q->where('l.user_id', $v))
            ->when(in_array($request->device, ['Computer', 'Phone', 'Tablet', 'Mobile app'], true),
                fn ($q) => $q->whereIn('l.client_id', DB::table('user_activity_clients')->where('device', $request->device)->select('id')))
            ->when($search !== '', function ($q) use ($search) {
                $ids = DB::table('user_activity_texts')->where('text', 'like', '%' . $search . '%')->limit(5000)->pluck('id')->all() ?: [0];
                $q->where(fn ($w) => $w->whereIn('l.page_id', $ids)->orWhereIn('l.detail_id', $ids));
            });
    }

    /**
     * The tiles above the table: time in the portal today and this month (everyone, or the person picked),
     * people on, average a day, the busiest person today. Same active-time rule as the table.
     */
    private function metrics(?int $person, string $tz): array
    {
        $now = Carbon::now($tz);
        $key = 'ua_metrics_' . company()->id . '_' . ($person ?: 'all') . '_' . $now->format('YmdHi');

        return cache()->remember($key, 60, function () use ($person, $tz, $now) {
            $rows = $this->activeTime($now->copy()->startOfMonth(), $now->copy()->endOfDay(), $person, $tz);
            $today = $now->toDateString();
            $todayRows = $rows->where('day', $today);
            $top = $todayRows->sortByDesc('seconds')->first();
            $min = fn ($s) => (int) round($s / 60);
            $personDays = $rows->where('seconds', '>', 0)->count();

            return [
                'today' => $min($todayRows->sum('seconds')),
                'month' => $min($rows->sum('seconds')),
                'people_today' => $todayRows->pluck('user_id')->unique()->count(),
                'people_month' => $rows->pluck('user_id')->unique()->count(),
                'days_month' => $rows->pluck('day')->unique()->count(),
                'average' => $personDays ? $min($rows->sum('seconds') / $personDays) : 0,
                'top' => $top ? ['name' => DB::table('users')->where('id', $top->user_id)->value('name'), 'minutes' => $min($top->seconds)] : null,
                'month_label' => $now->translatedFormat('F Y'),
            ];
        });
    }

    /** Active seconds per person and day between two moments, worked out in the database (one row per person-day). */
    private function activeTime(Carbon $start, Carbon $end, ?int $person, string $tz)
    {
        $offset = $start->format('P');
        $idle = self::IDLE_MINUTES * 60;
        $where = 'company_id = ? and user_id is not null and at >= ? and at <= ?' . ($person ? ' and user_id = ?' : '');
        $bind = array_merge([company()->id, $start->copy()->utc()->toDateTimeString(), $end->copy()->utc()->toDateTimeString()], $person ? [$person] : []);

        try {
            return collect(DB::select("select user_id, day, sum(case when gap <= $idle then gap else 0 end) as seconds from (
                    select user_id, date(convert_tz(at, '+00:00', '$offset')) as day,
                        timestampdiff(second, lag(at) over (partition by user_id, date(convert_tz(at, '+00:00', '$offset')) order by at, id), at) as gap
                    from user_activity_logs where $where) t group by user_id, day",
                $bind));
        } catch (\Throwable $e) {
            // a database without window functions: walk the rows one by one (memory stays flat)
            $out = [];
            $prev = [];

            foreach (DB::table('user_activity_logs')->whereRaw($where, $bind)->orderBy('user_id')->orderBy('at')->select('user_id', 'at')->cursor() as $r) {
                $at = Carbon::parse($r->at, 'UTC')->timezone($tz);
                $k = $r->user_id . '|' . $at->toDateString();
                $out[$k] ??= (object) ['user_id' => $r->user_id, 'day' => $at->toDateString(), 'seconds' => 0];
                $gap = isset($prev[$k]) ? $at->timestamp - $prev[$k] : null;
                $out[$k]->seconds += $gap !== null && $gap <= $idle ? $gap : 0;
                $prev = [$k => $at->timestamp];
            }

            return collect(array_values($out));
        }
    }

    /** One line per person and day: first and last action, active time, counts, devices. */
    private function summary($query, string $tz)
    {
        $offset = Carbon::now($tz)->format('P');
        $day = "date(convert_tz(l.at, '+00:00', '$offset'))";
        $groups = $query->whereNotNull('l.user_id')->groupBy('l.user_id', DB::raw($day))
            ->selectRaw("l.user_id, $day as day, min(l.at) as first_at, max(l.at) as last_at, count(*) as actions,
                sum(l.kind in (4, 5, 7, 8)) as pages, sum(l.kind = 6) as clicks, sum(l.kind = 9) as saves, sum(l.kind = 10) as deletes,
                sum(l.kind = 11) as downloads, sum(l.kind = 1) as logins, sum(l.kind = 3) as failed, sum(l.kind = 2) as logouts,
                group_concat(distinct l.client_id) as clients")
            ->get();

        if ($groups->isEmpty()) {
            return collect();
        }

        $users = DB::table('users as u')->leftJoin('employee_details as ed', 'ed.user_id', '=', 'u.id')->whereIn('u.id', $groups->pluck('user_id')->unique())
            ->get(['u.id', 'u.name', 'ed.employee_id as code'])->keyBy('id');
        $clients = DB::table('user_activity_clients')->whereIn('id', $groups->pluck('clients')->flatMap(fn ($c) => explode(',', (string) $c))->filter()->unique())
            ->get(['id', 'device', 'browser', 'os', 'ip'])->keyBy('id');

        // active time: the gaps between one action and the next, a gap over IDLE_MINUTES not counted
        $times = DB::table('user_activity_logs')->where('company_id', company()->id)->whereIn('user_id', $groups->pluck('user_id')->unique())
            ->whereBetween('at', [$groups->min('first_at'), $groups->max('last_at')])->orderBy('at')->get(['user_id', 'at'])
            ->groupBy(fn ($r) => $r->user_id . '|' . Carbon::parse($r->at, 'UTC')->timezone($tz)->toDateString());

        return $groups->map(function ($g) use ($users, $clients, $times, $tz) {
            $seconds = 0;
            $prev = null;

            foreach ($times[$g->user_id . '|' . $g->day] ?? [] as $t) {
                $at = strtotime($t->at);
                $seconds += $prev !== null && $at - $prev <= self::IDLE_MINUTES * 60 ? $at - $prev : 0;
                $prev = $at;
            }

            $g->name = $users[$g->user_id]->name ?? ('#' . $g->user_id);
            $g->code = $users[$g->user_id]->code ?? null;
            $g->active_minutes = (int) round($seconds / 60);
            $g->first = Carbon::parse($g->first_at, 'UTC')->timezone($tz);
            $g->last = Carbon::parse($g->last_at, 'UTC')->timezone($tz);
            $g->devices = collect(explode(',', (string) $g->clients))->map(fn ($id) => $clients[$id] ?? null)->filter()->values();

            return $g;
        })->sortBy([['day', 'desc'], ['name', 'asc']])->values();
    }

    /** route name => menu name, for showing which page an action was on */
    private function pageNames(): array
    {
        return DB::table('sidebar_menus')->where('company_id', company()->id)->whereNotNull('route')->pluck('name', 'route')->all();
    }

    /**
     * Which module a page belongs to, from the sidebar: a page's top menu (HR, Payroll, Work, Finance ...; Leads and
     * Sales are CRM). A page that is not in the menu goes with the menu page of the same group (employees.show ->
     * employees.index -> HR).
     */
    private function moduleMap(): array
    {
        $menus = DB::table('sidebar_menus')->where('company_id', company()->id)->get(['id', 'parent_id', 'name', 'route'])->keyBy('id');
        $routes = [];

        foreach ($menus as $m) {
            if (!$m->route) {
                continue;
            }

            $top = $m;

            while ($top->parent_id && isset($menus[$top->parent_id])) {
                $top = $menus[$top->parent_id];
            }

            $name = in_array(trim($top->name), ['Leads', 'Sales'], true) ? 'CRM' : trim(preg_replace('/\s+/', ' ', $top->name));

            foreach (explode('|', $m->route) as $route) {
                $route = trim(explode('?', $route)[0]);

                // "My Space" / "My Team" only borrow pages of other modules (an employee's own profile is an HR page)
                if ($route !== '' && !str_contains($route, '{') && (!isset($routes[$route]) || in_array($routes[$route], self::PERSONAL, true))) {
                    $routes[$route] = $name;
                }
            }
        }

        $groups = [];

        foreach ($routes as $route => $name) {
            $group = implode('.', array_slice(explode('.', $route), 0, -1)) ?: $route;

            if (!isset($groups[$group]) || in_array($groups[$group], self::PERSONAL, true)) {
                $groups[$group] = $name;
            }
        }

        return ['routes' => $routes, 'groups' => $groups];
    }

    public static function moduleOf(?string $page, array $map): string
    {
        $page = (string) $page;

        if (str_starts_with($page, 'app: ')) {
            return 'Mobile app';
        }

        if (in_array($page, ['login', 'logout'], true)) {
            return 'Sign in / out';
        }

        if (isset($map['routes'][$page]) && !in_array($map['routes'][$page], self::PERSONAL, true)) {
            return $map['routes'][$page];
        }

        // a page "My Space" / "My Team" borrows (an employee's own profile) belongs to its real module when there is one
        if (isset($map['routes'][$page])) {
            $group = $map['groups'][implode('.', array_slice(explode('.', $page), 0, -1))] ?? null;
            $real = $group && !in_array($group, self::PERSONAL, true) ? $group : self::byCode($page);

            return $real !== 'Other' ? $real : $map['routes'][$page];
        }

        $parts = explode('.', $page);

        for ($i = count($parts) - 1; $i >= 1; $i--) {
            $group = implode('.', array_slice($parts, 0, $i));

            if (isset($map['groups'][$group])) {
                return $map['groups'][$group];
            }
        }

        return self::byCode($page);
    }

    /** "My Space" / "My Team" menus only collect pages that belong to other modules */
    private const PERSONAL = ['My Space', 'My Team'];

    /** app-modules/<Name> => module */
    private const MODULES = ['Crm' => 'CRM', 'WhatsappLeads' => 'CRM', 'Finance' => 'Finance', 'Clients' => 'Clients', 'WorkSchedule' => 'Work',
        'OwnTasks' => 'Work', 'RecruitPlus' => 'Recruitment', 'JoiningForms' => 'HR', 'Shifts' => 'HR', 'TimePermissions' => 'Leave Management',
        'AssetLogs' => 'Assets', 'BoardDashboard' => 'Dashboard', 'ArowanaAssist' => 'Dashboard', 'UserActivity' => 'HR', 'EmailLog' => 'Email Log', 'Language' => 'Settings', 'BranchAttendance' => 'Settings'];

    /** words in a controller's name => module, first match wins */
    private const WORDS = ['Setting' => 'Settings', 'TwoFa' => 'Settings', 'Profile' => 'Settings', 'CustomModule' => 'Settings', 'UserPermission' => 'Settings',
        'Branch' => 'Settings', 'Passport' => 'HR', 'EmergencyContact' => 'HR', 'Discussion' => 'Work', 'Contract' => 'Clients', 'LeaveType' => 'Settings', 'UnitType' => 'Settings', 'Currency' => 'Settings',
        'Payroll' => 'Payroll', 'Payslip' => 'Payroll', 'Salary' => 'Payroll', 'Settlement' => 'Payroll', 'IncomeTax' => 'Payroll', 'Statutory' => 'Payroll',
        'Leave' => 'Leave Management', 'Holiday' => 'Leave Management', 'Attendance' => 'HR', 'Shift' => 'HR', 'Employee' => 'HR', 'Designation' => 'HR',
        'Department' => 'HR', 'Promotion' => 'HR', 'Award' => 'HR', 'Appreciation' => 'HR', 'Resignation' => 'HR', 'Probation' => 'HR', 'Letter' => 'HR',
        'Iapp' => 'Biometric', 'Biometric' => 'Biometric', 'Asset' => 'Assets', 'Task' => 'Work', 'Project' => 'Work', 'Timelog' => 'Work', 'TimeLog' => 'Work',
        'Milestone' => 'Work', 'Invoice' => 'Finance', 'Expense' => 'Finance', 'Payment' => 'Finance', 'Estimate' => 'Finance', 'Proposal' => 'Finance',
        'CreditNote' => 'Finance', 'BankAccount' => 'Finance', 'Lead' => 'CRM', 'Deal' => 'CRM', 'Client' => 'Clients', 'Ticket' => 'Tickets',
        'Report' => 'Reports', 'Dashboard' => 'Dashboard', 'Notice' => 'Notice Board', 'Event' => 'Events', 'Message' => 'Messages', 'Knowledge' => 'Knowledge Base'];

    /** A page not in the menu: by the code behind it (its module, or the words in its controller's name). */
    private static function byCode(string $page): string
    {
        static $seen = [];

        if (isset($seen[$page])) {
            return $seen[$page];
        }

        $route = rescue(fn () => \Illuminate\Support\Facades\Route::getRoutes()->getByName($page), null, false);
        $action = $route ? (string) $route->getActionName() : '';

        if (preg_match('#^\\\\?AppModules\\\\([A-Za-z]+)\\\\#', $action, $m)) {
            foreach (self::MODULES as $prefix => $module) {
                if (str_starts_with($m[1], $prefix)) {
                    return $seen[$page] = $module;
                }
            }
        }

        if (str_contains($action, '\\Controllers\\Recruit\\')) {
            return $seen[$page] = 'Recruitment';
        }

        if (str_contains($action, '\\Controllers\\Tracker\\')) {
            return $seen[$page] = 'Work';
        }

        if (str_contains($action, '\\Controllers\\Payment\\')) {
            return $seen[$page] = 'Finance';
        }

        $class = class_basename(explode('@', $action)[0]);

        foreach (self::WORDS as $word => $module) {
            if ($class !== '' && str_contains($class, $word)) {
                return $seen[$page] = $module;
            }
        }

        return $seen[$page] = match (true) {
            (bool) preg_match('/setting|two-fa|2fa/i', $page) => 'Settings',
            (bool) preg_match('/^ot-past|overtime/i', $page) => 'Payroll',
            (bool) preg_match('/gantt/i', $page) => 'Work',
            (bool) preg_match('/^offer-letter/i', $page) => 'HR',
            default => 'Other',
        };
    }

    /** A page in words: the menu name when there is one, else the route name made readable. */
    public static function pageLabel(?string $page, array $names): string
    {
        $page = (string) $page;

        if ($page === '') {
            return '--';
        }

        if (isset($names[$page])) {
            return __t($names[$page]);
        }

        if (str_starts_with($page, 'app: ')) {
            return __('Mobile app') . ' · ' . Str::of(substr($page, 5))->replaceMatches('#/?\{[^}]+\}#', '')->replace(['/', '-', '_'], ' ')->trim();
        }

        $parts = explode('.', $page);
        $base = implode('.', array_slice($parts, 0, -1)) . '.index';

        if (count($parts) > 1 && isset($names[$base])) {
            return __t($names[$base]) . ' · ' . str_replace(['-', '_'], ' ', end($parts));
        }

        return Str::of(str_replace('.', ' · ', $page))->replace(['-', '_'], ' ')->ucfirst();
    }

    public static function deviceLabel($c): string
    {
        if (!$c || !$c->device) {
            return '--';
        }

        return __t($c->device) . (($c->browser || $c->os) ? ' · ' . implode(', ', array_filter([$c->browser, $c->os])) : '');
    }

    private function timelineFile($rows, string $tz, ?string $format)
    {
        $names = $this->pageNames();
        $map = $this->moduleMap();

        return Sheet::download('user-activity', ['Date', 'Time', 'Action', 'Module', 'Page', 'Details', 'Device', 'IP', 'Result'], $rows->map(function ($r) use ($tz, $names, $map) {
            $at = Carbon::parse($r->at, 'UTC')->timezone($tz);

            return [Sheet::date($at), $at->format('H:i:s'), ActivityLog::KINDS[$r->kind][1] ?? $r->kind, self::moduleOf($r->page, $map), strip_tags(self::pageLabel($r->page, $names)), $r->detail,
                self::deviceLabel($r), $r->ip, $r->status];
        })->all(), $format);
    }

    private function summaryFile($days, ?string $format)
    {
        return Sheet::download('user-activity-summary', ['Date', 'Employee', 'Code', 'First action', 'Last action', 'Active (minutes)', 'Logins', 'Pages', 'Clicks', 'Saves',
            'Deletes', 'Downloads', 'Failed logins', 'Devices'], $days->map(fn ($d) => [Sheet::date(Carbon::parse($d->day)), $d->name, $d->code, $d->first->format('H:i'),
            $d->last->format('H:i'), $d->active_minutes, (int) $d->logins, (int) $d->pages, (int) $d->clicks, (int) $d->saves, (int) $d->deletes, (int) $d->downloads,
            (int) $d->failed, $d->devices->map(fn ($c) => self::deviceLabel($c) . ($c->ip ? ' (' . $c->ip . ')' : ''))->unique()->implode('; ')])->all(), $format);
    }
}

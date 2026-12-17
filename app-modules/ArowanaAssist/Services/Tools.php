<?php

namespace AppModules\ArowanaAssist\Services;

use App\Services\Dashboard\ExecutiveOverview;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What Arowana Assist can look up: a fixed list of read-only questions, each answered from the same
 * figures the dashboards show (ExecutiveOverview for the company, the CRM services for sales).
 * Claude picks which to call; it never writes a query of its own and nothing here changes data.
 *
 * Every figure is company-wide: holding Arowana Assist (Assign Menus) is the permission.
 * A module that is not installed answers "not available" instead of failing.
 */
class Tools
{
    private ?ExecutiveOverview $overview = null;

    private string $tz;

    private Carbon $today;

    public function __construct()
    {
        $this->tz = company()->timezone ?: config('app.timezone');
        $this->today = now($this->tz)->startOfDay();
    }

    /** The tool list sent to Claude (kept in a fixed order, so the request prefix caches). */
    public static function definitions(): array
    {
        $period = [
            'period' => ['type' => 'string', 'enum' => ['this_month', 'last_month', 'this_quarter', 'last_quarter', 'this_fy', 'last_fy', 'last_30_days', 'last_90_days', 'custom'],
                'description' => 'Time window. Quarters and financial years run April to March (Q1 = Apr-Jun). Default this_quarter.'],
            'from' => ['type' => 'string', 'description' => 'Start date YYYY-MM-DD, only with period=custom.'],
            'to' => ['type' => 'string', 'description' => 'End date YYYY-MM-DD, only with period=custom.'],
        ];
        $none = ['type' => 'object', 'properties' => new \stdClass()];

        return [
            ['name' => 'company_overview', 'input_schema' => $none,
                'description' => 'One snapshot of the whole company right now: headcount, attendance today, leave waiting, hiring, projects and tasks, assets, the last payroll, invoices this financial year, and the sales headline for this quarter. Start here for broad "how are we doing" questions.'],
            ['name' => 'people', 'input_schema' => $none,
                'description' => 'Headcount: active employees, joined / left this month, serving notice, on probation, people per Division, and the 12-month headcount trend with joiners and leavers per month.'],
            ['name' => 'attendance', 'input_schema' => ['type' => 'object', 'properties' => [
                'date' => ['type' => 'string', 'description' => 'A day YYYY-MM-DD. Leave out for today.'],
            ]], 'description' => 'Attendance for one day: present, late, on leave, not clocked in, attendance %, holiday. For today also the last 14 days trend and arrivals by hour per branch.'],
            ['name' => 'people_out_today', 'input_schema' => $none,
                'description' => 'Names for today: who is on leave (type, half day), working from home, and not clocked in yet; plus birthdays and work anniversaries this week and people joining in the next 30 days.'],
            ['name' => 'leave_requests', 'input_schema' => $none,
                'description' => 'Leave requests waiting for approval: count and the list (employee, leave type, date, half or full day, waiting since).'],
            ['name' => 'payroll', 'input_schema' => $none,
                'description' => 'Payroll by pay period, the last six: payslips, gross, net, employer PF/ESI, cost to company, deductions; the latest period in detail (PF, ESI, PT, TDS, amount not yet marked paid); full and final settlements pending.'],
            ['name' => 'recruitment', 'input_schema' => $none,
                'description' => 'Hiring: open positions and openings, candidates in play, interviews in the next 7 days, offers waiting, joined this month, and the open positions list with applicants per stage.'],
            ['name' => 'projects', 'input_schema' => ['type' => 'object', 'properties' => [
                'include_money' => ['type' => 'boolean', 'description' => 'Also revenue, cost, profit and margin per open project (slower).'],
            ]], 'description' => 'Projects and tasks: active, finished, past deadline (with the list), due in 14 days, hours logged this month, open and overdue tasks, active clients. With include_money: project profit.'],
            ['name' => 'assets', 'input_schema' => $none,
                'description' => 'Company assets: in use or ready, assigned, available, under repair, purchase value, service due and warranty ending in 30 days.'],
            ['name' => 'invoices', 'input_schema' => $none,
                'description' => 'GST invoices this financial year: invoiced, GST, collected, outstanding, overdue (count and amount), drafts, ageing buckets, invoiced per month, top 5 clients, and the overdue invoices by client, oldest first.'],
            ['name' => 'sales_overview', 'input_schema' => ['type' => 'object', 'properties' => $period + [
                'person' => ['type' => 'string', 'description' => 'Optional: one sales person\'s name, to see only their figures.'],
            ]], 'description' => 'Sales (CRM leads) for a period: leads added, qualified and rate, converted and value, open leads and value, overdue and stale follow-ups, the open funnel by status, leads per month (6 months), and each sales person this quarter: open, overdue, activities and meetings (30 days), converted, achieved vs target.'],
            ['name' => 'lead_sources', 'input_schema' => ['type' => 'object', 'properties' => $period + [
                'by' => ['type' => 'string', 'enum' => ['source', 'service_line', 'procurement_type', 'campaign', 'utm_source'], 'description' => 'Group by. Default source.'],
            ]], 'description' => 'Lead quality for a period grouped by source, service line, procurement type or campaign: leads, qualified %, converted, disqualified, average fit score, converted value.'],
            ['name' => 'tenders', 'input_schema' => ['type' => 'object', 'properties' => $period + [
                'upcoming_days' => ['type' => 'integer', 'description' => 'Also list open tenders whose submission deadline falls in the next N days. Default 14.'],
            ]], 'description' => 'Tenders (bids) with a deadline in the period: total, active, submitted, waiting Go/No-Go, won, lost, award rate, value won, government vs private, by authority / service line / value band, loss reasons; plus open tenders due soon and open tenders by status.'],
            ['name' => 'opportunities', 'input_schema' => ['type' => 'object', 'properties' => $period], 'description' => 'Opportunity pipeline: open opportunities by stage (count, value, probability-weighted value), the biggest open ones, those expected to close in the next 30 days, overdue next steps, and won / lost in the period with value and loss reasons.'],
            ['name' => 'quotes', 'input_schema' => ['type' => 'object', 'properties' => $period], 'description' => 'Quotes (latest version of each): by status with value, waiting for approval, sent and waiting for the client, accepted and declined in the period, average margin.'],
            ['name' => 'purchase_orders', 'input_schema' => ['type' => 'object', 'properties' => $period], 'description' => 'Client purchase orders received in the period: count and value, by status, waiting for verification, top clients, the latest POs, and all open POs not yet fully invoiced.'],
            // CRM actions (find a record, prepare a change the person confirms) - app-modules/CrmAi, added 2026-12-13
            ...(class_exists(\AppModules\CrmAi\Services\AssistActions::class) ? \AppModules\CrmAi\Services\AssistActions::definitions() : []),
        ];
    }

    /** Run one tool; the answer is plain data, turned into JSON for Claude. */
    public function run(string $name, array $input): array
    {
        if (class_exists(\AppModules\CrmAi\Services\AssistActions::class) && \AppModules\CrmAi\Services\AssistActions::handles($name)) {
            return \AppModules\CrmAi\Services\AssistActions::run($name, $input);
        }

        $method = 'tool' . str_replace('_', '', ucwords($name, '_'));

        if (!method_exists($this, $method) || !in_array($name, array_column(self::definitions(), 'name'), true)) {
            return ['error' => 'Unknown tool: ' . $name];
        }

        return $this->{$method}($input);
    }

    // ------------------------------------------------------------------ helpers

    private function o(): ExecutiveOverview
    {
        return $this->overview ??= new ExecutiveOverview();
    }

    private function money($v): float
    {
        return round((float) $v, 2);
    }

    /** A CRM amount in rupees (the CRM keeps the currency of each record). */
    private function inr($value, ?string $currency): float
    {
        if ($value === null) {
            return 0.0;
        }

        if (class_exists(\AppModules\CrmEngage\Services\Targets::class)) {
            return round((float) (\AppModules\CrmEngage\Services\Targets::inr((float) $value, $currency) ?? 0), 2);
        }

        return round((float) $value, 2);
    }

    /** @return array{0: Carbon, 1: Carbon, 2: string} */
    private function period(array $in): array
    {
        $now = now($this->tz);
        $fy = $now->month >= 4 ? $now->year : $now->year - 1;
        $q = intdiv(($now->month + 8) % 12, 3) + 1;
        $quarter = fn (int $y, int $n) => [Carbon::create($y, 4, 1, 0, 0, 0, $this->tz)->addMonths(($n - 1) * 3),
            Carbon::create($y, 4, 1, 0, 0, 0, $this->tz)->addMonths(($n - 1) * 3 + 2)->endOfMonth()];
        $label = fn (int $y, int $n) => 'Q' . $n . ' FY ' . $y . '-' . substr((string) ($y + 1), 2);

        switch ($in['period'] ?? 'this_quarter') {
            case 'this_month':
                return [$now->copy()->startOfMonth(), $now->copy()->endOfMonth(), $now->format('F Y')];
            case 'last_month':
                $m = $now->copy()->subMonthNoOverflow();

                return [$m->copy()->startOfMonth(), $m->copy()->endOfMonth(), $m->format('F Y')];
            case 'last_quarter':
                [$y, $n] = $q === 1 ? [$fy - 1, 4] : [$fy, $q - 1];
                [$s, $e] = $quarter($y, $n);

                return [$s, $e, $label($y, $n)];
            case 'this_fy':
                return [Carbon::create($fy, 4, 1, 0, 0, 0, $this->tz), Carbon::create($fy + 1, 3, 31, 23, 59, 59, $this->tz), 'FY ' . $fy . '-' . substr((string) ($fy + 1), 2)];
            case 'last_fy':
                return [Carbon::create($fy - 1, 4, 1, 0, 0, 0, $this->tz), Carbon::create($fy, 3, 31, 23, 59, 59, $this->tz), 'FY ' . ($fy - 1) . '-' . substr((string) $fy, 2)];
            case 'last_30_days':
                return [$now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay(), 'the last 30 days'];
            case 'last_90_days':
                return [$now->copy()->subDays(89)->startOfDay(), $now->copy()->endOfDay(), 'the last 90 days'];
            case 'custom':
                try {
                    $s = Carbon::parse((string) ($in['from'] ?? ''), $this->tz)->startOfDay();
                    $e = Carbon::parse((string) ($in['to'] ?? ''), $this->tz)->endOfDay();

                    if (!empty($in['from']) && !empty($in['to']) && $e->gte($s)) {
                        return [$s, $e, $s->format('d M Y') . ' to ' . $e->format('d M Y')];
                    }
                } catch (\Throwable) {
                }
                // fall through to this quarter
            default:
                [$s, $e] = $quarter($fy, $q);

                return [$s->copy(), $e->copy()->endOfDay(), $label($fy, $q)];
        }
    }

    private function periodInfo(Carbon $from, Carbon $to, string $label): array
    {
        return ['label' => $label, 'from' => $from->toDateString(), 'to' => $to->toDateString()];
    }

    private function crm(string $table): bool
    {
        return Schema::hasTable($table);
    }

    private function unavailable(string $what): array
    {
        return ['available' => false, 'note' => $what . ' is not set up in this portal.'];
    }

    /** "client" column -> company name of the client. */
    private function clientName(): string
    {
        return "COALESCE(NULLIF(cd.company_name, ''), cu.name, '')";
    }

    private function names(array $ids): array
    {
        $ids = array_values(array_filter(array_unique(array_map('intval', $ids))));

        return $ids ? DB::table('users')->whereIn('id', $ids)->pluck('name', 'id')->all() : [];
    }

    private function companyId(): int
    {
        return (int) company()->id;
    }

    // ------------------------------------------------------------------ company

    protected function toolCompanyOverview(array $in): array
    {
        $o = $this->o();
        $p = $o->headcount();
        $a = $o->attendance();
        $w = $o->projects();
        $pay = $o->payroll()['last'];
        $inv = $o->invoices();

        $out = [
            'as_of' => now($this->tz)->format('d M Y, h:i a'),
            'people' => ['active' => $p['active'], 'joined_this_month' => $p['joined'], 'left_this_month' => $p['exited'], 'serving_notice' => $p['leaving'], 'probation' => $p['probation']],
            'attendance_today' => ['present' => $a['present'], 'percent' => $a['pct'], 'late' => $a['late'], 'on_leave' => $a['onLeave'], 'not_clocked_in' => $a['absent'], 'holiday' => $a['holiday'], 'leave_requests_waiting' => $a['pendingLeaves']],
            'recruitment' => $o->recruitment(),
            'projects' => ['active' => $w['active'], 'past_deadline' => $w['overdue'], 'due_in_14_days' => $w['dueSoon'], 'hours_this_month' => $w['hours'], 'open_tasks' => $w['openTasks'], 'tasks_past_due' => $w['lateTasks'], 'active_clients' => $w['clients']],
            'assets' => $o->assets(),
            'last_payroll' => $pay ? ['period' => $pay->name, 'payslips' => $pay->slips, 'gross' => $pay->gross, 'net' => $pay->net, 'cost_to_company' => $pay->ctc, 'not_marked_paid' => $pay->unpaid] : null,
            'invoices_this_fy' => ['fy' => $inv['fy'], 'count' => $inv['count'], 'invoiced' => $inv['invoiced'], 'collected' => $inv['collected'], 'outstanding' => $inv['outstanding'], 'overdue' => $inv['overdue'], 'overdue_count' => $inv['overdueCount']],
        ];

        if ($this->crm('crm_leads') && class_exists(\AppModules\CrmEngage\Services\Dashboards::class)) {
            [$from, $to, $label] = $this->period([]);
            $out['sales_this_quarter'] = ['period' => $label] + \AppModules\CrmEngage\Services\Dashboards::headline(null, $from, $to);
        }

        return $out;
    }

    protected function toolPeople(array $in): array
    {
        $p = $this->o()->headcount();

        return ['active' => $p['active'], 'joined_this_month' => $p['joined'], 'left_this_month' => $p['exited'], 'serving_notice' => $p['leaving'],
            'probation' => $p['probation'], 'by_division' => collect($p['divisions'])->map(fn ($d) => ['division' => $d->name, 'people' => (int) $d->c])->all(),
            'trend_12_months' => $p['trend']];
    }

    protected function toolAttendance(array $in): array
    {
        $date = null;

        if (!empty($in['date'])) {
            try {
                $date = Carbon::parse((string) $in['date'], $this->tz)->startOfDay();
            } catch (\Throwable) {
                return ['error' => 'The date could not be read; use YYYY-MM-DD.'];
            }
        }

        if (!$date || $date->isSameDay($this->today)) {
            $a = $this->o()->attendance();
            $hours = $this->o()->officeHours();

            return ['date' => $this->today->format('d M Y'), 'present' => $a['present'], 'percent' => $a['pct'], 'late' => $a['late'], 'on_leave' => $a['onLeave'],
                'not_clocked_in' => $a['absent'], 'holiday' => $a['holiday'], 'leave_requests_waiting' => $a['pendingLeaves'], 'trend_14_days_percent' => $a['trend'],
                'arrivals_by_hour' => ['slots' => array_column($hours['slots'], 'label'), 'all' => array_column($hours['slots'], 'total'),
                    'by_branch' => collect($hours['branches'])->map(fn ($b) => ['branch' => $b['name'], 'people' => $b['size'], 'counts' => $b['counts']])->all()]];
        }

        if ($date->gt($this->today)) {
            return ['error' => 'That day has not come yet.'];
        }

        // another day: counted the way the dashboard counts today
        $ids = $this->activeIds();
        $day = $date->toDateString();
        $present = DB::table('attendances')->whereIn('user_id', $ids)->whereBetween('clock_in_time', [$day . ' 00:00:00', $day . ' 23:59:59'])
            ->where(fn ($q) => $q->whereNull('leave_code')->orWhere('leave_code', ''))->distinct()->count('user_id');
        $late = DB::table('attendances')->whereIn('user_id', $ids)->whereBetween('clock_in_time', [$day . ' 00:00:00', $day . ' 23:59:59'])->where('late', 'yes')->distinct()->count('user_id');
        $onLeave = DB::table('leaves')->whereIn('user_id', $ids)->where('leave_date', $day)->where('status', 'approved')->distinct()->count('user_id');
        $holiday = DB::table('holidays')->where('company_id', $this->companyId())->whereDate('date', $day)->value('occassion');

        return ['date' => $date->format('d M Y (l)'), 'active_people_today' => count($ids), 'present' => $present, 'late' => $late, 'on_leave' => $onLeave,
            'not_clocked_in' => max(0, count($ids) - $present - $onLeave), 'percent' => count($ids) ? (int) round($present / count($ids) * 100) : 0,
            'holiday' => $holiday, 'note' => 'Counted against the people active today.'];
    }

    /** The people the dashboard counts (active, not the system or test logins). */
    private function activeIds(): array
    {
        $ref = new \ReflectionMethod(ExecutiveOverview::class, 'people');
        $ref->setAccessible(true);

        return $ref->invoke($this->o()) ?: [0];
    }

    protected function toolPeopleOutToday(array $in): array
    {
        $t = $this->o()->teamToday();
        $ids = $this->activeIds();
        $day = $this->today->toDateString();

        $present = DB::table('attendances')->whereIn('user_id', $ids)->whereBetween('clock_in_time', [$day . ' 00:00:00', $day . ' 23:59:59'])
            ->where(fn ($q) => $q->whereNull('leave_code')->orWhere('leave_code', ''))->distinct()->pluck('user_id')->all();
        $leave = collect($t['onLeave'])->pluck('id')->all();
        $out = array_diff($ids, $present, $leave);
        $notIn = $out ? DB::table('users')->whereIn('id', $out)->orderBy('name')->limit(80)->pluck('name')->all() : [];

        return [
            'date' => $this->today->format('d M Y'),
            'on_leave' => collect($t['onLeave'])->map(fn ($l) => ['name' => $l->name, 'type' => $l->type_name, 'half_day' => $l->duration === 'half day' ? ($l->half_day_type ?: true) : false])->values()->all(),
            'work_from_home' => collect($t['wfh'])->values()->all(),
            'not_clocked_in' => ['count' => count($out), 'names' => $notIn, 'note' => count($out) > 80 ? 'First 80 names shown.' : null],
            'birthdays_this_week' => collect($t['birthdays'])->map(fn ($p) => ['name' => $p->name, 'on' => $p->on->format('d M')])->values()->all(),
            'work_anniversaries_this_week' => collect($t['anniversaries'])->map(fn ($p) => ['name' => $p->name, 'on' => $p->on->format('d M'), 'years' => $p->years])->values()->all(),
            'joining_next_30_days' => collect($t['joinings'])->map(fn ($p) => ['name' => $p->name, 'designation' => $p->designation, 'on' => Carbon::parse($p->joining_date)->format('d M Y')])->values()->all(),
        ];
    }

    protected function toolLeaveRequests(array $in): array
    {
        $rows = DB::table('leaves as l')->join('users as u', 'u.id', '=', 'l.user_id')->leftJoin('leave_types as t', 't.id', '=', 'l.leave_type_id')
            ->whereIn('l.user_id', $this->activeIds())->where('l.status', 'pending')
            ->orderBy('l.leave_date')->limit(40)
            ->get(['u.name', 't.type_name', 'l.leave_date', 'l.duration', 'l.half_day_type', 'l.created_at', 'l.unique_id']);

        // a multi-day request is one row per day: show it once
        $requests = $rows->groupBy(fn ($r) => $r->unique_id ?: $r->name . $r->leave_date)->map(fn ($g) => [
            'employee' => $g->first()->name, 'type' => $g->first()->type_name,
            'from' => Carbon::parse($g->min('leave_date'))->format('d M Y'), 'to' => Carbon::parse($g->max('leave_date'))->format('d M Y'),
            'days' => $g->sum(fn ($r) => $r->duration === 'half day' ? 0.5 : 1),
            'waiting_since' => Carbon::parse($g->min('created_at'))->format('d M Y'),
        ])->values()->all();

        return ['waiting' => count($requests), 'days_waiting' => $rows->count(), 'requests' => $requests, 'page' => route('leaves.index'),
            'note' => 'Each request once; the dashboard tile counts each day of a multi-day request.'];
    }

    protected function toolPayroll(array $in): array
    {
        $p = $this->o()->payroll();

        return ['periods' => $p['periods'], 'latest' => $p['last'], 'settlements_pending' => $p['settlements'],
            'note' => 'cost_to_company = gross + employer PF/ESI. Amounts in rupees.'];
    }

    protected function toolRecruitment(array $in): array
    {
        $out = $this->o()->recruitment();

        if (Schema::hasTable('job_positions')) {
            $positions = DB::table('job_positions')->where('company_id', $this->companyId())->where('status', 'open')->orderBy('title')->limit(30)
                ->get(['id', 'code', 'title', 'openings', 'location', 'closing_date']);
            $stages = Schema::hasTable('job_applications') ? DB::table('job_applications')->whereIn('job_position_id', $positions->pluck('id')->all() ?: [0])
                ->groupBy('job_position_id', 'stage')->selectRaw('job_position_id, stage, count(*) as n')->get()->groupBy('job_position_id') : collect();

            $out['open_positions'] = $positions->map(fn ($p) => ['code' => $p->code, 'title' => $p->title, 'openings' => (int) $p->openings, 'location' => $p->location,
                'closing' => $p->closing_date ? Carbon::parse($p->closing_date)->format('d M Y') : null,
                'applicants_by_stage' => collect($stages[$p->id] ?? [])->pluck('n', 'stage')->all()])->all();
        }

        return $out;
    }

    protected function toolProjects(array $in): array
    {
        $w = $this->o()->projects();
        $out = ['active' => $w['active'], 'finished' => $w['finished'], 'past_deadline' => $w['overdue'], 'due_in_14_days' => $w['dueSoon'],
            'hours_logged_this_month' => $w['hours'], 'open_tasks' => $w['openTasks'], 'tasks_past_due' => $w['lateTasks'], 'active_clients' => $w['clients'],
            'past_deadline_list' => collect($w['late'])->map(fn ($p) => ['project' => $p->project_name, 'deadline' => Carbon::parse($p->deadline)->format('d M Y'), 'complete_percent' => (int) $p->completion_percent])->all()];

        if (!empty($in['include_money'])) {
            try {
                $m = $this->o()->projectMoney();
                $out['money'] = ['revenue' => $m['revenue'], 'cost' => $m['cost'], 'profit' => $m['profit'], 'margin_percent' => $m['margin'],
                    'by_project' => collect($m['rows'])->take(25)->map(fn ($r) => ['project' => $r->name, 'revenue' => $r->revenue, 'cost' => $r->cost, 'profit' => $r->profit, 'margin_percent' => $r->margin])->all()];
            } catch (\Throwable $e) {
                report($e);
                $out['money'] = ['error' => 'Project profit could not be worked out just now.'];
            }
        }

        return $out;
    }

    protected function toolAssets(array $in): array
    {
        return $this->o()->assets();
    }

    protected function toolInvoices(array $in): array
    {
        $i = $this->o()->invoices();
        $i['top_clients'] = collect($i['clients'])->map(fn ($c) => ['client' => $c->client_name, 'invoiced' => (float) $c->total, 'invoices' => (int) $c->n])->all();
        unset($i['clients']);
        $i['overdue_invoices_oldest_first'] = DB::table('invoices as i')->leftJoin('client_details as cd', 'cd.user_id', '=', 'i.client_id')->leftJoin('users as cu', 'cu.id', '=', 'i.client_id')
            ->where('i.company_id', $this->companyId())->whereIn('i.status', ['unpaid', 'partial'])->where('i.due_date', '<', $this->today->toDateString())
            ->orderBy('i.due_date')->limit(10)
            ->get(['i.invoice_number', 'i.due_date', 'i.status', 'i.total', 'i.due_amount', 'i.exchange_rate', DB::raw($this->clientName() . ' as client')])
            ->map(fn ($r) => ['number' => $r->invoice_number, 'client' => $r->client, 'due' => Carbon::parse($r->due_date)->format('d M Y'),
                'owed' => $this->money(($r->due_amount > 0 ? $r->due_amount : $r->total) * ((float) $r->exchange_rate ?: 1)), 'part_paid' => $r->status === 'partial'])->all();

        return $i;
    }

    // ------------------------------------------------------------------ sales

    protected function toolSalesOverview(array $in): array
    {
        if (!$this->crm('crm_leads') || !class_exists(\AppModules\CrmEngage\Services\Dashboards::class)) {
            return $this->unavailable('Sales (CRM)');
        }

        $d = \AppModules\CrmEngage\Services\Dashboards::class;
        [$from, $to, $label] = $this->period($in);
        $only = null;

        if (!empty($in['person'])) {
            $match = \AppModules\CrmEngage\Services\Targets::people()->first(fn ($p) => stripos($p->name, (string) $in['person']) !== false);

            if (!$match) {
                return ['error' => 'No sales person matches "' . $in['person'] . '".', 'sales_people' => \AppModules\CrmEngage\Services\Targets::people()->pluck('name')->all()];
            }

            $only = (int) $match->id;
        }

        $team = $d::team($only);

        return [
            'period' => $this->periodInfo($from, $to, $label),
            'person' => $only ? ($this->names([$only])[$only] ?? null) : 'whole team',
            'headline' => $d::headline($only, $from, $to),
            'open_funnel' => collect($d::funnel($only))->map(fn ($f) => ['status' => $f['label'], 'leads' => $f['n']])->all(),
            'leads_per_month' => $d::trend($only),
            'team_this_quarter' => collect($team)->map(fn ($r) => collect($r)->except('id')->all())->all(),
            'note' => 'Values in rupees. "converted" = leads turned into accounts/opportunities. Targets are per quarter; achieved = purchase orders credited to the person in the quarter.',
        ];
    }

    protected function toolLeadSources(array $in): array
    {
        if (!$this->crm('crm_leads') || !class_exists(\AppModules\CrmEngage\Services\Dashboards::class)) {
            return $this->unavailable('Sales (CRM)');
        }

        [$from, $to, $label] = $this->period($in);
        $by = in_array($in['by'] ?? null, ['source', 'service_line', 'procurement_type', 'campaign', 'utm_source'], true) ? $in['by'] : 'source';

        return ['period' => $this->periodInfo($from, $to, $label), 'grouped_by' => $by,
            'rows' => \AppModules\CrmEngage\Services\Dashboards::quality($by, null, $from, $to)];
    }

    protected function toolTenders(array $in): array
    {
        if (!$this->crm('crm_tenders')) {
            return $this->unavailable('Tenders');
        }

        [$from, $to, $label] = $this->period($in);
        $out = ['period' => $this->periodInfo($from, $to, $label)];

        if (class_exists(\AppModules\CrmTenders\Services\TenderAnalytics::class)) {
            $out['decided_in_period'] = \AppModules\CrmTenders\Services\TenderAnalytics::overview(null, $from, $to);
        }

        $statuses = class_exists(\AppModules\CrmTenders\Services\Tenders::class) ? \AppModules\CrmTenders\Services\Tenders::STATUSES : [];
        $open = class_exists(\AppModules\CrmTenders\Services\Tenders::class) ? \AppModules\CrmTenders\Services\Tenders::OPEN : ['identified', 'go_no_go', 'documents', 'submitted'];
        $base = DB::table('crm_tenders as t')->leftJoin('client_details as cd', 'cd.user_id', '=', 't.client_id')->leftJoin('users as cu', 'cu.id', '=', 't.client_id')
            ->leftJoin('users as o', 'o.id', '=', 't.bid_owner_id')
            ->where('t.company_id', $this->companyId())->whereNull('t.deleted_at')->whereIn('t.status', $open);

        $out['open_by_status'] = (clone $base)->groupBy('t.status')->selectRaw('t.status, count(*) as n')->pluck('n', 'status')
            ->mapWithKeys(fn ($n, $s) => [$statuses[$s][0] ?? $s => (int) $n])->all();

        $days = max(1, min(90, (int) ($in['upcoming_days'] ?? 14)));
        $out['due_next_' . $days . '_days'] = (clone $base)->whereBetween('t.deadline_at', [now()->utc(), now()->addDays($days)->utc()])
            ->orderBy('t.deadline_at')->limit(30)
            ->get(['t.number', 't.title', 't.status', 't.type', 't.authority', 't.deadline_at', 't.estimated_value', 't.currency', 't.emd_amount', 'o.name as owner',
                DB::raw($this->clientName() . ' as client')])
            ->map(fn ($t) => ['number' => $t->number, 'title' => $t->title, 'status' => $statuses[$t->status][0] ?? $t->status, 'type' => $t->type,
                'authority' => $t->client ?: $t->authority, 'deadline' => Carbon::parse($t->deadline_at, 'UTC')->timezone($this->tz)->format('d M Y, h:i a'),
                'estimated_value' => $this->inr($t->estimated_value, $t->currency), 'emd' => $t->emd_amount !== null ? (float) $t->emd_amount : null, 'bid_owner' => $t->owner])->all();

        $out['page'] = \Illuminate\Support\Facades\Route::has('crm.tenders.index') ? route('crm.tenders.index') : null;

        return $out;
    }

    protected function toolOpportunities(array $in): array
    {
        if (!$this->crm('crm_opportunities')) {
            return $this->unavailable('Opportunities');
        }

        [$from, $to, $label] = $this->period($in);
        $stages = class_exists(\AppModules\CrmOpportunities\Services\Opportunities::class) ? \AppModules\CrmOpportunities\Services\Opportunities::STAGES : [];
        $openStages = class_exists(\AppModules\CrmOpportunities\Services\Opportunities::class) ? \AppModules\CrmOpportunities\Services\Opportunities::OPEN : ['discover', 'solve', 'propose', 'negotiate'];

        $rows = DB::table('crm_opportunities as p')->leftJoin('client_details as cd', 'cd.user_id', '=', 'p.client_id')->leftJoin('users as cu', 'cu.id', '=', 'p.client_id')
            ->leftJoin('users as ow', 'ow.id', '=', 'p.owner_id')
            ->where('p.company_id', $this->companyId())->whereNull('p.deleted_at')
            ->get(['p.number', 'p.name', 'p.stage', 'p.estimated_value', 'p.currency', 'p.probability', 'p.expected_close_date', 'p.next_step', 'p.next_step_date',
                'p.service_line', 'p.loss_reason', 'p.competitor', 'p.closed_at', 'p.created_at', 'ow.name as owner', DB::raw($this->clientName() . ' as client')])
            ->map(function ($r) use ($stages) {
                $r->value = $this->inr($r->estimated_value, $r->currency);
                $r->prob = $r->probability !== null ? (int) $r->probability : (int) ($stages[$r->stage][2] ?? 0);

                return $r;
            });

        $open = $rows->whereIn('stage', $openStages);
        $todayStr = $this->today->toDateString();
        $brief = fn ($r) => ['number' => $r->number, 'name' => $r->name, 'client' => $r->client, 'stage' => $stages[$r->stage][0] ?? $r->stage, 'value' => $r->value,
            'probability' => $r->prob, 'expected_close' => $r->expected_close_date ? Carbon::parse($r->expected_close_date)->format('d M Y') : null, 'owner' => $r->owner];
        // named here, so one look-up answers "which ones" (each further look-up is another paid call)
        $late = $open->filter(fn ($r) => $r->next_step_date && $r->next_step_date < $todayStr)->sortBy('next_step_date');
        $inPeriod = fn ($r) => $r->closed_at && Carbon::parse($r->closed_at)->between($from->copy()->utc(), $to->copy()->utc());
        $won = $rows->where('stage', 'closed_won')->filter($inPeriod);
        $lost = $rows->where('stage', 'closed_lost')->filter($inPeriod);
        $lossLabel = fn ($k) => class_exists(\AppModules\Crm\Support\Options::class) ? (\AppModules\Crm\Support\Options::label('opportunity_loss_reason', $k) ?: 'Not given') : ($k ?: 'Not given');

        return [
            'period' => $this->periodInfo($from, $to, $label),
            'open' => ['count' => $open->count(), 'value' => round($open->sum('value'), 2), 'weighted_value' => round($open->sum(fn ($r) => $r->value * $r->prob / 100), 2)],
            'open_by_stage' => collect($openStages)->map(fn ($s) => ['stage' => $stages[$s][0] ?? $s, 'count' => $open->where('stage', $s)->count(),
                'value' => round($open->where('stage', $s)->sum('value'), 2)])->all(),
            'biggest_open' => $open->sortByDesc('value')->take(10)->map($brief)->values()->all(),
            'closing_next_30_days' => $open->filter(fn ($r) => $r->expected_close_date && $r->expected_close_date >= $todayStr && $r->expected_close_date <= $this->today->copy()->addDays(30)->toDateString())
                ->sortBy('expected_close_date')->take(20)->map($brief)->values()->all(),
            'close_date_passed' => $open->filter(fn ($r) => $r->expected_close_date && $r->expected_close_date < $todayStr)->count(),
            'next_step_overdue' => $late->count(),
            'next_step_overdue_list' => $late->take(10)->map(fn ($r) => ['number' => $r->number, 'name' => $r->name, 'owner' => $r->owner, 'next_step' => $r->next_step,
                'due' => Carbon::parse($r->next_step_date)->format('d M Y')])->values()->all(),
            'won_in_period' => ['count' => $won->count(), 'value' => round($won->sum('value'), 2), 'list' => $won->sortByDesc('value')->take(10)->map($brief)->values()->all()],
            'lost_in_period' => ['count' => $lost->count(), 'value' => round($lost->sum('value'), 2),
                'list' => $lost->sortByDesc('value')->take(10)->map(fn ($r) => ['number' => $r->number, 'name' => $r->name, 'value' => $r->value, 'reason' => $lossLabel($r->loss_reason), 'competitor' => $r->competitor])->values()->all(),
                'reasons' => $lost->groupBy('loss_reason')->map(fn ($g, $k) => ['reason' => $lossLabel($k), 'count' => $g->count()])->sortByDesc('count')->values()->all(),
                'competitors' => $lost->pluck('competitor')->filter()->countBy()->sortDesc()->all()],
            'win_rate_percent' => ($won->count() + $lost->count()) ? (int) round($won->count() / ($won->count() + $lost->count()) * 100) : null,
            'created_in_period' => $rows->filter(fn ($r) => Carbon::parse($r->created_at)->between($from->copy()->utc(), $to->copy()->utc()))->count(),
            'note' => 'Values in rupees; weighted = value x probability.',
        ];
    }

    protected function toolQuotes(array $in): array
    {
        if (!$this->crm('crm_quotes')) {
            return $this->unavailable('Quotes');
        }

        [$from, $to, $label] = $this->period($in);
        $statuses = class_exists(\AppModules\CrmOpportunities\Services\Quotes::class) ? \AppModules\CrmOpportunities\Services\Quotes::STATUSES : [];
        $rows = DB::table('crm_quotes as q')->leftJoin('crm_opportunities as p', 'p.id', '=', 'q.opportunity_id')
            ->leftJoin('client_details as cd', 'cd.user_id', '=', 'p.client_id')->leftJoin('users as cu', 'cu.id', '=', 'p.client_id')
            ->leftJoin('users as pb', 'pb.id', '=', 'q.prepared_by')
            ->where('q.company_id', $this->companyId())->whereNull('q.deleted_at')->where('q.is_latest', 1)
            ->get(['q.number', 'q.status', 'q.value', 'q.total', 'q.currency', 'q.margin_pct', 'q.sent_at', 'q.decision_date', 'q.validity_date', 'q.created_at',
                'p.name as opportunity', 'pb.name as prepared_by', DB::raw($this->clientName() . ' as client')])
            ->map(function ($r) {
                $r->inr = $this->inr($r->value, $r->currency);

                return $r;
            });

        $label2 = fn ($s) => $statuses[$s][0] ?? $s;
        $brief = fn ($r) => ['number' => $r->number, 'client' => $r->client, 'opportunity' => $r->opportunity, 'status' => $label2($r->status), 'value_before_tax' => $r->inr,
            'margin_percent' => $r->margin_pct !== null ? (float) $r->margin_pct : null, 'sent' => $r->sent_at ? Carbon::parse($r->sent_at)->format('d M Y') : null,
            'valid_until' => $r->validity_date ? Carbon::parse($r->validity_date)->format('d M Y') : null, 'prepared_by' => $r->prepared_by];
        $decided = fn ($status) => $rows->where('status', $status)->filter(fn ($r) => $r->decision_date && $r->decision_date >= $from->toDateString() && $r->decision_date <= $to->toDateString());

        return [
            'period' => $this->periodInfo($from, $to, $label),
            'by_status' => $rows->groupBy('status')->map(fn ($g, $s) => ['status' => $label2($s), 'count' => $g->count(), 'value' => round($g->sum('inr'), 2)])->values()->all(),
            'waiting_approval' => $rows->where('status', 'pending_approval')->map($brief)->values()->all(),
            'sent_waiting_for_client' => $rows->where('status', 'sent')->sortByDesc('inr')->take(15)->map($brief)->values()->all(),
            'accepted_in_period' => ['count' => $decided('accepted')->count(), 'value' => round($decided('accepted')->sum('inr'), 2)],
            'declined_in_period' => ['count' => $decided('declined')->count(), 'value' => round($decided('declined')->sum('inr'), 2)],
            'average_margin_percent' => $rows->whereNotNull('margin_pct')->count() ? round($rows->whereNotNull('margin_pct')->avg('margin_pct'), 1) : null,
            'note' => 'Latest version of each quote. Values in rupees before GST.',
        ];
    }

    protected function toolPurchaseOrders(array $in): array
    {
        if (!$this->crm('crm_purchase_orders')) {
            return $this->unavailable('Purchase orders');
        }

        [$from, $to, $label] = $this->period($in);
        $statuses = class_exists(\AppModules\CrmPurchaseOrders\Services\PurchaseOrders::class) ? \AppModules\CrmPurchaseOrders\Services\PurchaseOrders::STATUSES : [];
        $rows = DB::table('crm_purchase_orders as po')->leftJoin('client_details as cd', 'cd.user_id', '=', 'po.client_id')->leftJoin('users as cu', 'cu.id', '=', 'po.client_id')
            ->leftJoin('users as bd', 'bd.id', '=', 'po.bd_member_id')
            ->where('po.company_id', $this->companyId())->whereNull('po.deleted_at')
            ->get(['po.number', 'po.client_po_number', 'po.status', 'po.verification', 'po.value', 'po.currency', 'po.po_date', 'po.received_date', 'po.expiry_date',
                'bd.name as bd_member', DB::raw($this->clientName() . ' as client')])
            ->map(function ($r) {
                $r->inr = $this->inr($r->value, $r->currency);
                $r->day = $r->received_date ?: $r->po_date;

                return $r;
            });

        $label2 = fn ($s) => $statuses[$s][0] ?? $s;
        $brief = fn ($r) => ['number' => $r->number, 'client_po' => $r->client_po_number, 'client' => $r->client, 'value' => $r->inr, 'status' => $label2($r->status),
            'verification' => $r->verification, 'received' => $r->day ? Carbon::parse($r->day)->format('d M Y') : null, 'bd_member' => $r->bd_member];
        $period = $rows->filter(fn ($r) => $r->day && $r->day >= $from->toDateString() && $r->day <= $to->toDateString() && $r->status !== 'cancelled');
        $open = $rows->whereIn('status', ['received', 'partially_invoiced']);

        return [
            'period' => $this->periodInfo($from, $to, $label),
            'received_in_period' => ['count' => $period->count(), 'value' => round($period->sum('inr'), 2)],
            'top_clients_in_period' => $period->groupBy('client')->map(fn ($g, $c) => ['client' => $c ?: 'Not set', 'pos' => $g->count(), 'value' => round($g->sum('inr'), 2)])
                ->sortByDesc('value')->take(8)->values()->all(),
            'latest_in_period' => $period->sortByDesc('day')->take(10)->map($brief)->values()->all(),
            'all_by_status' => $rows->groupBy('status')->map(fn ($g, $s) => ['status' => $label2($s), 'count' => $g->count(), 'value' => round($g->sum('inr'), 2)])->values()->all(),
            'waiting_verification' => $rows->where('verification', 'pending')->where('status', '!=', 'cancelled')->map($brief)->values()->take(15)->all(),
            'open_not_fully_invoiced' => ['count' => $open->count(), 'value' => round($open->sum('inr'), 2)],
            'note' => 'Values in rupees before GST.',
        ];
    }
}

<?php

namespace AppModules\CrmDelivery\Services;

use AppModules\Crm\Services\Audit;
use AppModules\Crm\Services\Notices;
use AppModules\Crm\Support\Options;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The delivery of a project made from a PO (SRS 5.6, 5.8). Work keeps the project itself (name, dates, progress, tasks);
 * crm_project_details keeps what the register adds. Statuses are Work's, under the CRM's names: not started = Handoff
 * pending, finished = Completed (with closed_at: Closed). The scheduled date is the project's deadline.
 */
class Delivery
{
    public const STATUSES = [
        'handoff' => ['Handoff pending', '#667085'], 'in_progress' => ['In progress', '#175cd3'], 'on_hold' => ['On hold', '#b54708'],
        'completed' => ['Completed', '#027a48'], 'closed' => ['Closed', '#475467'], 'cancelled' => ['Cancelled', '#b42318'],
    ];

    public const WORK = ['handoff' => 'not started', 'in_progress' => 'in progress', 'on_hold' => 'on hold', 'completed' => 'finished', 'closed' => 'finished', 'cancelled' => 'canceled'];

    public const NEXT = ['handoff' => ['in_progress', 'cancelled'], 'in_progress' => ['on_hold', 'completed', 'cancelled'], 'on_hold' => ['in_progress', 'cancelled'],
        'completed' => ['closed'], 'closed' => [], 'cancelled' => []];

    public const SUB = ['modelling' => 'Modelling', 'ifa' => 'IFA submission', 'client_comments' => 'Client comments', 'ifc_final' => 'IFC / final'];

    public const SECURITY = ['public' => 'Public', 'internal' => 'Internal', 'confidential' => 'Confidential', 'restricted' => 'Restricted'];

    public const WATCHED = ['sub_status', 'priority', 'pe_id', 'client_pm_contact_id', 'location', 'office', 'software_version', 'environment', 'security_level', 'outsourced', 'vendor',
        'outsource_cost', 'budget_cost', 'actual_start', 'delivery_date', 'completion_date', 'delay_reason', 'hold_reason', 'resume_date', 'cancel_reason', 'billable_to_date', 'remarks'];

    public const LABELS = [
        'status' => 'Status', 'sub_status' => 'Sub-status', 'priority' => 'Priority', 'pe_id' => 'Project engineer', 'client_pm_contact_id' => 'Client project manager', 'location' => 'Location',
        'office' => 'Office', 'software_version' => 'Software version', 'environment' => 'Environment / standard', 'security_level' => 'Data security level', 'outsourced' => 'Outsourced',
        'vendor' => 'Vendor', 'outsource_cost' => 'Outsource cost (INR)', 'budget_cost' => 'Project budget (cost)', 'actual_start' => 'Actual start', 'delivery_date' => 'Delivery date',
        'completion_date' => 'Actual completion', 'delay_reason' => 'Delay reason', 'hold_reason' => 'Reason for the hold', 'resume_date' => 'Expected to resume', 'cancel_reason' => 'Cancel reason',
        'billable_to_date' => 'Billable work to date', 'remarks' => 'Remarks', 'deadline' => 'Scheduled date', 'start_date' => 'Start date (planned)', 'completion_percent' => 'Progress',
        'contract_value' => 'Total contract value',
    ];

    public static function query()
    {
        return DB::table('projects as p')->join('crm_project_details as d', 'd.project_id', '=', 'p.id')
            ->leftJoin('client_details as cd', 'cd.user_id', '=', 'p.client_id')->leftJoin('users as pe', 'pe.id', '=', 'd.pe_id')
            ->leftJoin('crm_purchase_orders as po', 'po.id', '=', 'd.po_id')->leftJoin('crm_quotes as q', 'q.id', '=', 'd.quote_id')
            ->leftJoin('client_contacts as cpm', 'cpm.id', '=', 'd.client_pm_contact_id')
            ->where('p.company_id', company()->id)->whereNull('p.deleted_at')
            ->select('d.*', 'p.id', 'p.project_name', 'p.project_short_code', 'p.project_admin', 'p.client_id', 'p.start_date', 'p.deadline', 'p.status', 'p.completion_percent', 'p.project_budget',
                'p.project_summary', 'p.currency_id', 'p.created_at as project_created', 'cd.company_name as client_name', 'cd.client_code', 'cd.account_owner_id', 'pe.name as pe_name',
                'po.number as po_number', 'po.client_po_number', 'q.number as quote_number', 'cpm.contact_name as cpm_name');
    }

    public static function find(int $projectId): ?object
    {
        return self::query()->where('p.id', $projectId)->first();
    }

    public static function status(object $p): string
    {
        return match ($p->status) {
            'not started' => 'handoff', 'on hold' => 'on_hold', 'canceled' => 'cancelled', 'finished' => $p->closed_at ? 'closed' : 'completed', default => 'in_progress',
        };
    }

    /** Closed and cancelled projects are read-only. */
    public static function locked(object $p): bool
    {
        return in_array(self::status($p), ['closed', 'cancelled'], true);
    }

    public static function today(): string
    {
        return now(company()->timezone)->toDateString();
    }

    /** SRS 5.6: past the scheduled date and not completed. */
    public static function delayed(object $p): bool
    {
        return !$p->per_client && $p->deadline && substr((string) $p->deadline, 0, 10) < self::today() && !in_array($p->status, ['finished', 'canceled'], true);
    }

    /** The same, on a query (alias p / d). */
    public static function whereDelayed($q)
    {
        return $q->where('d.per_client', 0)->whereNotNull('p.deadline')->where('p.deadline', '<', self::today())->whereNotIn('p.status', ['finished', 'canceled']);
    }

    public static function whereStatus($q, string $status)
    {
        return match ($status) {
            'closed' => $q->where('p.status', 'finished')->whereNotNull('d.closed_at'),
            'completed' => $q->where('p.status', 'finished')->whereNull('d.closed_at'),
            'in_progress' => $q->whereNotIn('p.status', ['not started', 'on hold', 'finished', 'canceled']),
            default => $q->where('p.status', self::WORK[$status] ?? '-'),
        };
    }

    public static function code(object $p): string
    {
        return strtoupper((string) ($p->currency ?: 'INR'));
    }

    /** INR for one unit of the project's currency: its PO's rate, else the rate set on the Targets page. */
    public static function rate(object $p): float
    {
        if (self::code($p) === 'INR') {
            return 1.0;
        }
        $set = class_exists(\AppModules\CrmEngage\Services\Targets::class) ? (float) \AppModules\CrmEngage\Services\Targets::rate(self::code($p)) : 0.0;

        return (float) $p->exchange_rate ?: ($set ?: 1.0);
    }

    /** Awarded + the approved change orders, in the project's currency. */
    public static function contractValue(object $p): float
    {
        return round((float) $p->awarded_amount + ChangeOrders::approvedTotal((int) $p->id), 2);
    }

    /** Cost so far in INR: hours x each person's cost + the project's expenses + the outsourced part. Worked out at most every 6 hours. */
    public static function cost(object $p): array
    {
        $own = Cache::remember('crm_delivery_cost_' . $p->id, 21600, function () use ($p) {
            try {
                $project = \App\Models\Project::withoutGlobalScopes()->findOrFail($p->id);
                $t = app(\App\Services\Tracker\ProjectFinance::class)->forProject($project, 'billed')['totals'];

                return ['staff' => (float) $t['staff'], 'direct' => (float) $t['direct'], 'hours' => (float) $t['hours']];
            } catch (\Throwable $e) {
                report($e);

                return ['staff' => 0.0, 'direct' => 0.0, 'hours' => 0.0];
            }
        });

        return $own + ['outsource' => (float) $p->outsource_cost, 'total' => round($own['staff'] + $own['direct'] + (float) $p->outsource_cost, 2)];
    }

    // ------------------------------------------------------------------ changes

    /** The details form. @return array{0: array, 1: array, 2: array} details, project columns, errors */
    public static function validate(array $in, object $p): array
    {
        $e = [];
        $text = fn ($k, $max) => ($v = trim((string) ($in[$k] ?? ''))) === '' ? null : mb_substr($v, 0, $max);
        $date = function ($k) use ($in, &$e) {
            return self::date($in[$k] ?? null, $k, $e);
        };
        $money = function ($k) use ($in, &$e) {
            $v = trim((string) ($in[$k] ?? ''));
            if ($v === '') {
                return null;
            }
            if (!is_numeric($v) || $v < 0) {
                $e[$k] = 'Give an amount.';

                return null;
            }

            return round((float) $v, 2);
        };
        $d = [
            'priority' => (string) ($in['priority'] ?? $p->priority), 'sub_status' => $text('sub_status', 20), 'pe_id' => (int) ($in['pe_id'] ?? 0) ?: null,
            'client_pm_contact_id' => (int) ($in['client_pm_contact_id'] ?? 0) ?: null, 'location' => $text('location', 191), 'office' => $text('office', 60),
            'software_version' => $text('software_version', 60), 'environment' => $text('environment', 60), 'security_level' => $text('security_level', 20),
            'outsourced' => (int) !empty($in['outsourced']), 'vendor' => $text('vendor', 191),
            'per_client' => (int) !empty($in['per_client']), 'delay_reason' => $text('delay_reason', 1000), 'remarks' => $text('remarks', 5000),
        ];
        if (DeliveryAccess::canSeeCost($p)) {
            $d += ['outsource_cost' => $money('outsource_cost'), 'budget_cost' => $money('budget_cost')];
        }
        $project = ['start_date' => $date('start_date'), 'deadline' => $date('deadline'), 'completion_percent' => max(0, min(100, (int) ($in['completion_percent'] ?? $p->completion_percent)))];

        if (!Options::valid('project_priority', $d['priority'])) {
            $e['priority'] = 'Choose the priority.';
        }
        if ($d['sub_status'] && !isset(self::SUB[$d['sub_status']])) {
            $e['sub_status'] = 'Choose the sub-status.';
        }
        if ($d['security_level'] && !isset(self::SECURITY[$d['security_level']])) {
            $e['security_level'] = 'Choose the data security level.';
        }
        foreach (['office' => 'office_location', 'software_version' => 'software_version', 'environment' => 'environment_standard'] as $field => $list) {
            if ($d[$field] && $d[$field] !== $p->$field && !Options::valid($list, $d[$field])) {
                $e[$field] = 'Choose from the list.';
            }
        }
        if (!$d['pe_id'] || !DB::table('users')->where('company_id', company()->id)->where('id', $d['pe_id'])->exists()) {
            $e['pe_id'] = 'Choose the project engineer.';
        }
        if ($d['client_pm_contact_id'] && !DB::table('client_contacts')->where('id', $d['client_pm_contact_id'])->where('user_id', $p->client_id)->exists()) {
            $e['client_pm_contact_id'] = 'Choose a contact of the account.';
        }
        if ($d['outsourced'] && !$d['vendor']) {
            $e['vendor'] = 'Name the vendor the work goes to.';
        }
        if (!$d['outsourced']) {
            $d['vendor'] = null;
            if (array_key_exists('outsource_cost', $d)) {
                $d['outsource_cost'] = null;
            }
        }
        if (!$project['start_date'] && !isset($e['start_date'])) {
            $e['start_date'] = 'Give the planned start date.';
        }
        if (!$d['per_client'] && !$project['deadline'] && !isset($e['deadline'])) {
            $e['deadline'] = 'Give the scheduled date, or tick "Per client".';
        }
        if ($project['start_date'] && $project['deadline'] && $project['deadline'] < $project['start_date']) {
            $e['deadline'] = 'The scheduled date cannot be before the start.';
        }
        $after = (object) array_merge((array) $p, $d, $project);
        if (!$e && self::delayed($after) && !$d['delay_reason']) {
            $e['delay_reason'] = 'The project is past its scheduled date: give the reason of the delay.';
        }

        return [$d, $project, $e];
    }

    public static function save(object $p, array $d, array $project): void
    {
        DB::transaction(function () use ($p, $d, $project) {
            // progress that Work counts from the tasks stays Work's
            if (self::progressFromTasks((int) $p->id) || in_array($p->status, ['finished', 'canceled'], true)) {
                unset($project['completion_percent']);
            }
            $newPe = $d['pe_id'] !== (int) $p->pe_id;
            DB::table('crm_project_details')->where('project_id', $p->id)->update($d + ['updated_at' => now()]);
            DB::table('projects')->where('id', $p->id)->update($project + ($newPe ? ['project_admin' => $d['pe_id']] : []) + ['last_updated_by' => user()->id, 'updated_at' => now()]);

            if ($newPe) {
                if (!DB::table('project_members')->where('project_id', $p->id)->where('user_id', $d['pe_id'])->exists()) {
                    DB::table('project_members')->insert(['user_id' => $d['pe_id'], 'project_id' => $p->id, 'hourly_rate' => 0, 'added_by' => user()->id,
                        'last_updated_by' => user()->id, 'created_at' => now(), 'updated_at' => now()]);
                }
                Notices::send([$d['pe_id']], 'delivery_pe', 'Project ' . $p->project_short_code, 'You are now the project engineer of ' . $p->project_name . '.', route('crm.delivery.show', $p->id));
            }

            Audit::changes('project', (int) $p->id, $p, $d, self::WATCHED);
            $before = ['start_date' => substr((string) $p->start_date, 0, 10), 'deadline' => substr((string) $p->deadline, 0, 10), 'completion_percent' => $p->completion_percent];
            Audit::changes('project', (int) $p->id, $before, $project, array_keys($before));
        });
    }

    public static function progressFromTasks(int $projectId): bool
    {
        return in_array((string) DB::table('projects')->where('id', $projectId)->value('calculate_task_progress'), ['true', 'task_completion'], true);
    }

    /** @param array<string, string> $e */
    private static function date($value, string $key, array &$e): ?string
    {
        if (trim((string) $value) === '') {
            return null;
        }
        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            $e[$key] = 'Give a valid date.';

            return null;
        }
    }

    /** Move the project to another status (5.8), with what that status needs. Returns the errors by field (empty = moved). */
    public static function move(object $p, string $to, array $in): array
    {
        $from = self::status($p);
        if (!in_array($to, self::NEXT[$from], true)) {
            return ['status' => self::STATUSES[$from][0] . ' cannot become ' . (self::STATUSES[$to][0] ?? $to) . '.'];
        }

        $e = [];
        $text = fn ($k) => ($v = trim((string) ($in[$k] ?? ''))) === '' ? null : mb_substr($v, 0, 1000);
        $date = function ($k) use ($in, &$e) {
            return self::date($in[$k] ?? null, $k, $e);
        };
        $d = [];
        $project = ['status' => self::WORK[$to]];
        $today = self::today();

        if ($to !== 'cancelled' && self::delayed($p) && !$p->delay_reason) {
            $d['delay_reason'] = $text('delay_reason');
            if (!$d['delay_reason']) {
                $e['delay_reason'] = 'The project is past its scheduled date: give the reason of the delay.';
            }
        }

        if ($to === 'in_progress') {
            if ($p->handoff_status !== 'accepted') {
                $e['status'] = 'The delivery handoff is not accepted yet.';
            }
            $d += ['hold_reason' => null, 'resume_date' => null, 'sub_status' => $p->sub_status ?: 'modelling'] + ($p->actual_start ? [] : ['actual_start' => $today]);
        } elseif ($to === 'on_hold') {
            $d += ['hold_reason' => $text('hold_reason'), 'resume_date' => $date('resume_date')];
            if (!$d['hold_reason']) {
                $e['hold_reason'] = 'Say why the project is put on hold.';
            }
            if (!$d['resume_date'] && !isset($e['resume_date'])) {
                $e['resume_date'] = 'Give the date it is expected to resume.';
            } elseif ($d['resume_date'] && $d['resume_date'] < $today) {
                $e['resume_date'] = 'The resume date cannot be in the past.';
            }
        } elseif ($to === 'completed') {
            $d += ['delivery_date' => $date('delivery_date'), 'completion_date' => $date('completion_date'), 'sub_status' => 'ifc_final'];
            $project['completion_percent'] = 100;
            foreach (['delivery_date' => 'Give the date the final deliverables were issued.', 'completion_date' => 'Give the date the client accepted them.'] as $k => $words) {
                if (!$d[$k] && !isset($e[$k])) {
                    $e[$k] = $words;
                } elseif ($d[$k] && $d[$k] > $today) {
                    $e[$k] = 'This date cannot be in the future.';
                }
            }
            if (!$e && $d['completion_date'] < $d['delivery_date']) {
                $e['completion_date'] = 'The client accepts after the delivery: the date cannot be before it.';
            }
        } elseif ($to === 'cancelled') {
            $d += ['cancel_reason' => $text('cancel_reason')];
            if (!$d['cancel_reason']) {
                $e['cancel_reason'] = 'Give the reason.';
            }
            $billable = trim((string) ($in['billable_to_date'] ?? ''));
            if ($billable === '' || !is_numeric($billable) || $billable < 0) {
                $e['billable_to_date'] = 'Record the billable work to date (0 if there is none).';
            } else {
                $d['billable_to_date'] = round((float) $billable, 2);
            }
        } elseif ($to === 'closed') {
            if ($problem = self::closeProblem($p)) {
                $e['status'] = $problem;
            }
            $d += ['closed_at' => now()];
        }

        if ($e) {
            return $e;
        }

        DB::transaction(function () use ($p, $d, $project, $to, $from) {
            DB::table('crm_project_details')->where('project_id', $p->id)->update($d + ['updated_at' => now()]);
            DB::table('projects')->where('id', $p->id)->update($project + ['last_updated_by' => user()->id, 'updated_at' => now()]);
            Audit::changes('project', (int) $p->id, ['status' => self::STATUSES[$from][0]], ['status' => self::STATUSES[$to][0]], ['status']);
            Audit::changes('project', (int) $p->id, $p, $d, self::WATCHED);

            if ($to === 'completed') {
                Completion::done(self::find((int) $p->id));
            }
        });

        return [];
    }

    /** Closed = all invoices raised and paid. */
    public static function closeProblem(object $p): ?string
    {
        $m = \AppModules\Finance\Services\ProjectShares::money((int) $p->id);
        $value = self::contractValue($p) * self::rate($p);

        return match (true) {
            $m['outstanding'] > 1 => 'It can be closed when every invoice is paid: ₹' . \AppModules\Crm\Support\Money::num($m['outstanding'], 2) . ' is still owed.',
            $value > 0 && $m['before_tax'] + 1 < $value * 0.995 => 'It can be closed when everything is invoiced: ₹' . \AppModules\Crm\Support\Money::num($value - $m['before_tax'], 2)
                . ' of the contract value is not invoiced yet.',
            default => null,
        };
    }

    /**
     * Work's own screens change the status through the Project model: the same rules hold there. A change someone asks for on
     * Work's project page is refused with the reason; the status Work works out from the tasks is left as it was.
     */
    public static function guard($project): void
    {
        if (!$project->isDirty('status')) {
            return;
        }
        $d = DB::table('crm_project_details')->where('project_id', $project->id)->first();
        if (!$d) {
            return;
        }

        $old = (string) $project->getOriginal('status');
        $new = (string) $project->status;
        $words = match (true) {
            $new === 'finished' && !$d->completion_date => 'A project is completed under Sales → Project Delivery, with its delivery and completion dates.',
            $new === 'on hold' && !$d->hold_reason => 'A project is put on hold under Sales → Project Delivery, with the reason and the date it resumes.',
            $new === 'canceled' && !$d->cancel_reason => 'A project is cancelled under Sales → Project Delivery, with the reason and the billable work to date.',
            $old === 'canceled' && $d->cancel_reason, $old === 'finished' && $d->completion_date => 'This project is completed or cancelled; its status does not change any more.',
            default => null,
        };
        if (!$words) {
            return;
        }

        $route = (string) request()->route()?->getName();
        if (str_starts_with($route, 'projects.') && request()->has('status')) {
            throw \Illuminate\Validation\ValidationException::withMessages(['status' => $words]);
        }

        $project->status = $old;
        if ($new === 'finished' && $d->pe_id) {
            Notices::once((int) $d->pe_id, 'delivery_tasks_done', 'project:' . $project->id, 'All tasks done: ' . ($project->project_short_code ?: $project->project_name),
                'Complete the project with its delivery and acceptance dates.', route('crm.delivery.show', $project->id), '2000-01-01');
        }
    }

    /** The first time a project goes to In progress, from Work's own page too. */
    public static function started($project): void
    {
        if ($project->wasChanged('status') && $project->status === 'in progress') {
            DB::table('crm_project_details')->where('project_id', $project->id)->whereNull('actual_start')->update(['actual_start' => now()->toDateString(), 'updated_at' => now()]);
        }
    }
}

<?php

namespace AppModules\WorkSchedule\Http\Controllers;

use App\Helper\Reply;
use App\Http\Controllers\Tracker\TrackerBaseController;
use App\Models\Project;
use App\Models\ProjectTrackerSetting;
use App\Services\Tracker\ProjectFinance;
use App\Services\Tracker\ProjectTracker;
use AppModules\WorkSchedule\Services\Billing;
use AppModules\WorkSchedule\Services\StaffCost;
use AppModules\WorkSchedule\Services\TeamPlan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Project money additions, shown on the project's Profitability tab (2026-12-14): billing milestones (add, edit, mark
 * delivered, link the invoice), contract hourly rates that replace the salary-based cost, and the money settings (margin
 * alert, paid overtime). The people who see project profit only (ProjectFinance::canSee).
 */
class MoneyController extends TrackerBaseController
{
    public function __construct()
    {
        parent::__construct();

        $this->middleware(function ($request, $next) {
            abort_if(!Billing::ready(), 404);
            abort_403(!ProjectFinance::canSee());

            return $next($request);
        });
    }

    // ------------------------------------------------------------------ billing milestones

    public function create($project)
    {
        $this->project = $this->project($project);
        $this->m = (object) ['id' => null, 'name' => '', 'amount' => null, 'due_on' => null, 'epic_id' => null, 'invoice_id' => null];

        return $this->milestoneForm('Add billing milestone');
    }

    public function edit($project, $milestone)
    {
        $this->project = $this->project($project);
        $this->m = $this->milestone($this->project, $milestone);

        return $this->milestoneForm('Edit billing milestone');
    }

    public function store(Request $request, $project)
    {
        return $this->save($request, $this->project($project), null);
    }

    public function update(Request $request, $project, $milestone)
    {
        $project = $this->project($project);

        return $this->save($request, $project, $this->milestone($project, $milestone));
    }

    public function destroy($project, $milestone)
    {
        $project = $this->project($project);
        $m = $this->milestone($project, $milestone);
        if ($m->invoice_id) {
            $this->fail('This milestone has an invoice: unlink the invoice first.');
        }
        DB::table('tracker_bill_milestones')->where('id', $m->id)->delete();

        return Reply::success('Milestone deleted.');
    }

    /** Mark a milestone without an Epic as delivered (or not). */
    public function deliver(Request $request, $project, $milestone)
    {
        $project = $this->project($project);
        $m = $this->milestone($project, $milestone);
        if ($m->epic_id) {
            $this->fail('This milestone follows its Epic: it is ready to bill when all the work under the Epic is done.');
        }
        if ($m->invoice_id) {
            $this->fail('This milestone is already invoiced.');
        }
        $on = !$request->boolean('undo');
        DB::table('tracker_bill_milestones')->where('id', $m->id)->update(['delivered_at' => $on ? now() : null, 'updated_at' => now()]);

        return Reply::success($on ? 'Marked delivered: it is ready to bill.' : 'Back to planned.');
    }

    /** Link an invoice of the project to the milestone by hand, or unlink it (invoice = 0). */
    public function link(Request $request, $project, $milestone)
    {
        $project = $this->project($project);
        $m = $this->milestone($project, $milestone);
        $invoice = (int) $request->invoice_id;
        if ($invoice) {
            $ok = Billing::linkable($project)->contains('id', $invoice);
            if (!$ok) {
                $this->fail('Choose an invoice of this project that is not linked to another milestone.');
            }
        }
        DB::table('tracker_bill_milestones')->where('id', $m->id)->update(['invoice_id' => $invoice ?: null, 'updated_at' => now()]);

        return Reply::success($invoice ? 'Invoice linked.' : 'Invoice unlinked.');
    }

    // ------------------------------------------------------------------ contract rates and settings

    public function rates()
    {
        $this->rates = DB::table('tracker_cost_rates as r')->join('users as u', 'u.id', '=', 'r.user_id')->where('r.company_id', company()->id)
            ->orderByRaw('r.to_date is not null')->orderBy('u.name')->orderByDesc('r.from_date')
            ->get(['r.*', 'u.name']);
        $this->staff = TeamPlan::staff(company()->id);
        $this->setting = ProjectTrackerSetting::forCompany(company()->id);

        return $this->panel('work-schedule.money.rates', 'Staff cost settings');
    }

    public function rateStore(Request $request)
    {
        $user = (int) $request->user_id;
        $rate = round((float) $request->hourly_rate, 2);
        $from = $this->date($request->from_date);
        $to = $request->filled('to_date') ? $this->date($request->to_date) : null;

        $problems = array_filter([
            !$user || !DB::table('users')->where('id', $user)->where('company_id', company()->id)->exists() ? 'Choose the person.' : null,
            $rate <= 0 ? 'Give the hourly rate.' : null,
            !$from ? 'Give the date the rate starts.' : null,
            $request->filled('to_date') && !$to ? 'The end date is not a date.' : null,
            $from && $to && $to < $from ? 'The end date is before the start.' : null,
        ]);
        if ($problems) {
            $this->fail(implode(' ', $problems));
        }

        DB::table('tracker_cost_rates')->insert([
            'company_id' => company()->id, 'user_id' => $user, 'hourly_rate' => $rate, 'from_date' => $from, 'to_date' => $to,
            'note' => mb_substr(trim((string) $request->note), 0, 191) ?: null, 'created_by' => user()->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        StaffCost::forget();

        return Reply::success('Rate saved. Project costs now use it for that person.');
    }

    public function rateDestroy($id)
    {
        $deleted = DB::table('tracker_cost_rates')->where('company_id', company()->id)->where('id', (int) $id)->delete();
        abort_if(!$deleted, 404);

        return Reply::success('Rate removed.');
    }

    public function settings(Request $request)
    {
        $margin = $request->filled('margin_alert') ? round((float) $request->margin_alert, 1) : null;
        if ($margin !== null && ($margin < -100 || $margin > 100)) {
            $this->fail('The margin alert is a percentage between -100 and 100, or empty for no alert.');
        }
        ProjectTrackerSetting::forCompany(company()->id)->update(['margin_alert' => $margin, 'ot_cost' => $request->boolean('ot_cost')]);
        StaffCost::forget();

        return Reply::success('Saved.');
    }

    // ------------------------------------------------------------------

    private function milestoneForm(string $title)
    {
        $t = app(ProjectTracker::class)->forProject($this->project);
        $used = DB::table('tracker_bill_milestones')->where('project_id', $this->project->id)->whereNotNull('epic_id')
            ->when($this->m->id, fn ($q) => $q->where('id', '!=', $this->m->id))->pluck('epic_id')->all();
        $this->epics = $t['epics']->reject(fn ($e) => in_array($e->id, $used));
        $this->planned = (float) DB::table('tracker_bill_milestones')->where('project_id', $this->project->id)
            ->when($this->m->id, fn ($q) => $q->where('id', '!=', $this->m->id))->sum('amount');
        $this->linkable = $this->m->id ? Billing::linkable($this->project) : collect();

        return $this->panel('work-schedule.money.milestone-form', $title);
    }

    private function save(Request $request, Project $project, ?object $m)
    {
        $name = trim((string) $request->name);
        $amount = round((float) $request->amount, 2);
        $due = $request->filled('due_on') ? $this->date($request->due_on) : null;
        $epic = (int) $request->epic_id ?: null;

        $problems = array_filter([
            $name === '' ? 'Name the milestone, e.g. "Zone 1 delivered" or "Advance 20%".' : null,
            $amount <= 0 ? 'Give the amount to bill (before GST).' : null,
            $request->filled('due_on') && !$due ? 'The date is not a date.' : null,
            $epic && !DB::table('tasks')->where('project_id', $project->id)->where('id', $epic)->where('work_type', 'epic')->whereNull('deleted_at')->exists() ? 'Choose an Epic of this project.' : null,
            $epic && DB::table('tracker_bill_milestones')->where('project_id', $project->id)->where('epic_id', $epic)->when($m, fn ($q) => $q->where('id', '!=', $m->id))->exists()
                ? 'That Epic already has a billing milestone.' : null,
            $m && $m->invoice_id && (abs((float) $m->amount - $amount) > 0.001 || $name !== $m->name) ? 'This milestone is invoiced: its name and amount stay as billed (unlink the invoice to change them).' : null,
        ]);
        if ($problems) {
            $this->fail(implode(' ', $problems));
        }

        $row = ['name' => mb_substr($name, 0, 191), 'amount' => $amount, 'due_on' => $due, 'epic_id' => $epic, 'updated_at' => now()];
        if ($m) {
            if ((int) $m->epic_id !== (int) $epic) {
                $row['delivered_at'] = null;   // follows the new Epic (or is marked by hand) from here
            }
            DB::table('tracker_bill_milestones')->where('id', $m->id)->update($row);
        } else {
            DB::table('tracker_bill_milestones')->insert($row + ['company_id' => company()->id, 'project_id' => $project->id, 'created_by' => user()->id, 'created_at' => now()]);
        }

        return Reply::success($m ? 'Milestone saved.' : 'Milestone added.');
    }

    private function project($id): Project
    {
        return Project::findOrFail((int) $id);
    }

    private function milestone(Project $project, $id): object
    {
        $m = DB::table('tracker_bill_milestones')->where('project_id', $project->id)->where('id', (int) $id)->first();
        abort_if(!$m, 404);

        return $m;
    }

    private function date($value): ?string
    {
        $value = trim((string) $value);
        foreach (['Y-m-d', company()->date_format] as $fmt) {
            try {
                $d = \Carbon\Carbon::createFromFormat($fmt, $value);
                if ($d && $d->format($fmt) === $value) {
                    return $d->toDateString();
                }
            } catch (\Throwable) {
            }
        }

        return null;
    }
}

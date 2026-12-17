<?php

namespace AppModules\WorkSchedule\Services;

use App\Models\Project;
use App\Services\Tracker\ProjectTracker;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Billing milestones of a project (tracker_bill_milestones, added 2026-12-14): the parts of the contract the client is
 * billed for. A milestone tied to an Epic is ready to bill once every piece of work under the Epic is done; one without
 * an Epic is marked delivered by hand. "Raise invoice" opens a new invoice with the milestone as its line; the invoice
 * is linked when its line has the milestone's name (or by hand), and the milestone then shows as invoiced.
 *
 * States: planned -> ready (delivered, no invoice) -> draft (invoice not issued yet) -> invoiced. Amounts are before GST.
 */
class Billing
{
    public const STATES = [
        'planned' => ['Planned', 'grey'],
        'ready' => ['Ready to bill', 'amber'],
        'draft' => ['Invoice in draft', 'blue'],
        'invoiced' => ['Invoiced', 'green'],
    ];

    public static function ready(): bool
    {
        return Schema::hasTable('tracker_bill_milestones');
    }

    /**
     * The project's milestones with their state, the Epic's progress and the invoice. Links invoices raised for them and
     * records when an Epic was delivered (saved, so the date stays).
     *
     * @return Collection<int, object>
     */
    public static function forProject(Project $project, ?array $t = null): Collection
    {
        $rows = DB::table('tracker_bill_milestones')->where('project_id', $project->id)->orderByRaw('due_on is null')->orderBy('due_on')->orderBy('id')->get();
        if ($rows->isEmpty()) {
            return $rows;
        }

        self::linkInvoices($project, $rows);

        $t ??= $rows->whereNotNull('epic_id')->isNotEmpty() ? app(ProjectTracker::class)->forProject($project) : null;
        $invoices = DB::table('invoices')->whereIn('id', $rows->pluck('invoice_id')->filter())->get(['id', 'invoice_number', 'status', 'total', 'issue_date'])->keyBy('id');

        return $rows->map(function ($m) use ($t, $invoices) {
            $m->epic = null;
            $m->done = $m->total = 0;
            if ($m->epic_id && $t) {
                $epic = $t['tasks']->firstWhere('id', (int) $m->epic_id);
                $m->epic = $epic?->heading;
                [$m->done, $m->total] = self::epicProgress($t, (int) $m->epic_id);
                $delivered = $epic && $m->total > 0 && $m->done >= $m->total;
                if ($delivered && !$m->delivered_at) {
                    $m->delivered_at = now()->toDateTimeString();
                    DB::table('tracker_bill_milestones')->where('id', $m->id)->update(['delivered_at' => $m->delivered_at, 'updated_at' => now()]);
                } elseif (!$delivered && $m->delivered_at && !$m->invoice_id) {
                    // the Epic was reopened before it was billed
                    $m->delivered_at = null;
                    DB::table('tracker_bill_milestones')->where('id', $m->id)->update(['delivered_at' => null, 'updated_at' => now()]);
                }
            }

            $m->invoice = $m->invoice_id ? $invoices->get($m->invoice_id) : null;
            $m->state = match (true) {
                $m->invoice && $m->invoice->status === 'draft' => 'draft',
                (bool) $m->invoice => 'invoiced',
                (bool) $m->delivered_at => 'ready',
                default => 'planned',
            };

            return $m;
        });
    }

    /** Pieces of work under an Epic (its Work items and their Tasks): [done, all]. */
    public static function epicProgress(array $t, int $epicId): array
    {
        $children = $t['children'] ?? collect();
        $under = collect();
        $queue = [$epicId];
        $seen = [];
        while ($queue) {
            $id = array_shift($queue);
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            foreach ($children->get($id, collect()) as $child) {
                if ($child->work_type !== 'epic') {
                    $under->push($child);
                }
                $queue[] = (int) $child->id;
            }
        }

        return [$under->filter($t['isDone'])->count(), $under->count()];
    }

    /**
     * Link invoices raised for a milestone: an invoice of the project, not cancelled and not linked to another milestone,
     * with a line named like the milestone, made after the milestone.
     */
    public static function linkInvoices(Project $project, Collection $rows): void
    {
        // an invoice cancelled since: free the milestone again (another invoice may take its place below)
        self::unlinkCancelled($rows);

        $open = $rows->filter(fn ($m) => !$m->invoice_id);
        if ($open->isEmpty()) {
            return;
        }

        $taken = DB::table('tracker_bill_milestones')->where('project_id', $project->id)->whereNotNull('invoice_id')->pluck('invoice_id')->all();
        $lines = DB::table('invoices as i')->join('invoice_items as it', 'it.invoice_id', '=', 'i.id')
            ->whereRaw('COALESCE(it.project_id, i.project_id) = ?', [$project->id])->where('i.status', '!=', 'canceled')->whereNotIn('i.id', $taken ?: [0])
            ->orderBy('i.id')->get(['i.id', 'i.created_at', 'it.item_name']);

        foreach ($open as $m) {
            $hit = $lines->first(fn ($l) => mb_strtolower(trim((string) $l->item_name)) === mb_strtolower(trim($m->name))
                && (!$m->created_at || !$l->created_at || $l->created_at >= $m->created_at) && !in_array($l->id, $taken, true));
            if ($hit) {
                DB::table('tracker_bill_milestones')->where('id', $m->id)->update(['invoice_id' => $hit->id, 'updated_at' => now()]);
                $m->invoice_id = $hit->id;
                $taken[] = $hit->id;
            }
        }
    }

    private static function unlinkCancelled(Collection $rows): void
    {
        $linked = $rows->pluck('invoice_id')->filter()->all();
        if (!$linked) {
            return;
        }
        $cancelled = DB::table('invoices')->whereIn('id', $linked)->where('status', 'canceled')->pluck('id')->all();
        foreach ($rows as $m) {
            if ($m->invoice_id && in_array($m->invoice_id, $cancelled)) {
                DB::table('tracker_bill_milestones')->where('id', $m->id)->update(['invoice_id' => null, 'updated_at' => now()]);
                $m->invoice_id = null;
            }
        }
    }

    /** The invoice line for a milestone (new invoice from it), or null. */
    public static function invoiceLine(int $milestoneId, ?int $projectId): ?array
    {
        if (!self::ready() || !$projectId) {
            return null;
        }
        $m = DB::table('tracker_bill_milestones')->where('id', $milestoneId)->where('project_id', $projectId)->first();
        if (!$m || $m->invoice_id) {
            return null;
        }
        $project = DB::table('projects')->where('id', $projectId)->value('project_name');

        return ['name' => $m->name, 'description' => (string) $project, 'hsn' => class_exists(\AppModules\Crm\Support\TaxCodes::class) ? \AppModules\Crm\Support\TaxCodes::sacOfProject($projectId) : '998313', 'unit' => 'Job', 'qty' => 1, 'rate' => (float) $m->amount, 'gst' => 18];
    }

    /** Invoices of the project that can be linked to a milestone by hand. */
    public static function linkable(Project $project): Collection
    {
        $taken = DB::table('tracker_bill_milestones')->where('project_id', $project->id)->whereNotNull('invoice_id')->pluck('invoice_id')->all();

        return DB::table('invoices')->where(fn ($q) => \AppModules\Finance\Services\ProjectShares::on($q, [(int) $project->id]))->where('status', '!=', 'canceled')->whereNotIn('id', $taken ?: [0])
            ->orderByDesc('id')->limit(50)->get(['id', 'invoice_number', 'status', 'sub_total', 'total', 'issue_date']);
    }
}

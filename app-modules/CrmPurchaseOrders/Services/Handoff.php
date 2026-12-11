<?php

namespace AppModules\CrmPurchaseOrders\Services;

use AppModules\Crm\Services\Audit;
use AppModules\Crm\Services\Notices;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The delivery handoff checklist of a project (SRS 5.7): made with the project; the sales side ticks every item, submits it,
 * and the project engineer accepts it (or returns it with a note). Until it is accepted the project cannot leave
 * "not started" (except to be cancelled). AC-5.06 "PO verified by Finance" follows the PO verification and is not ticked by hand.
 */
class Handoff
{
    public const ITEMS = [
        'ac501' => ['AC-5.01', 'Final scope and deliverables confirmed (from the accepted quote)'],
        'ac502' => ['AC-5.02', 'Assumptions, exclusions and input data received'],
        'ac503' => ['AC-5.03', 'Client project manager and invoicing contacts recorded'],
        'ac504' => ['AC-5.04', 'Milestones, revision cycles and submission schedule agreed'],
        'ac505' => ['AC-5.05', 'Commercial terms: value, currency, payment terms, payment milestones, billing entity'],
        'ac506' => ['AC-5.06', 'PO verified by Finance'],
        'ac507' => ['AC-5.07', 'Risks and special requirements (standards, LOD, accuracy, data security level)'],
        'ac508' => ['AC-5.08', 'PE, team and project budget assigned; outsourcing decided'],
        'ac509' => ['AC-5.09', 'Project created in the task tool with phases'],
    ];

    public const AUTO = ['ac506'];

    public const STATUSES = ['open' => ['Handoff open', '#b54708'], 'submitted' => ['With the PE', '#175cd3'], 'accepted' => ['Accepted', '#027a48'], 'returned' => ['Returned', '#b42318']];

    /** Project statuses allowed before the handoff is accepted. */
    public const BEFORE_ACCEPTED = ['not started', 'canceled'];

    public static function start(int $projectId): void
    {
        foreach (array_keys(self::ITEMS) as $item) {
            DB::table('crm_handoff_checklists')->insertOrIgnore(['project_id' => $projectId, 'item' => $item, 'done' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }

        self::syncVerified($projectId);
    }

    public static function items(int $projectId): \Illuminate\Support\Collection
    {
        $rows = DB::table('crm_handoff_checklists as h')->leftJoin('users as u', 'u.id', '=', 'h.done_by')->where('h.project_id', $projectId)
            ->get(['h.*', 'u.name as by_name'])->keyBy('item');

        return collect(self::ITEMS)->map(fn ($meta, $key) => (object) ['item' => $key, 'code' => $meta[0], 'label' => $meta[1], 'auto' => in_array($key, self::AUTO, true),
            'done' => (bool) ($rows[$key]->done ?? false), 'by_name' => $rows[$key]->by_name ?? null, 'done_at' => $rows[$key]->done_at ?? null, 'note' => $rows[$key]->note ?? null]);
    }

    public static function missing(int $projectId): array
    {
        return self::items($projectId)->where('done', false)->map(fn ($i) => $i->code)->values()->all();
    }

    /** AC-5.06: ticked while a PO funding the project is Verified. */
    public static function syncVerified(int $projectId): void
    {
        $verified = DB::table('crm_po_projects as pp')->join('crm_purchase_orders as p', 'p.id', '=', 'pp.po_id')->where('pp.project_id', $projectId)
            ->whereNull('p.deleted_at')->where('p.status', '!=', 'cancelled')->where('p.verification', 'verified')->orderBy('p.verified_at')->first(['p.verified_by', 'p.verified_at', 'p.number']);

        DB::table('crm_handoff_checklists')->where('project_id', $projectId)->where('item', 'ac506')->update([
            'done' => $verified ? 1 : 0, 'done_by' => $verified->verified_by ?? null, 'done_at' => $verified->verified_at ?? null,
            'note' => $verified ? $verified->number . ' verified' : null, 'updated_at' => now(),
        ]);
    }

    public static function tick(int $projectId, string $item, bool $done, ?string $note): void
    {
        $d = self::lockedDetails($projectId);

        if (!isset(self::ITEMS[$item]) || in_array($item, self::AUTO, true)) {
            throw new \InvalidArgumentException('This item is set from the PO verification.');
        }

        if (in_array($d->handoff_status, ['submitted', 'accepted'], true)) {
            throw new \InvalidArgumentException($d->handoff_status === 'accepted' ? 'The handoff is accepted.' : 'The handoff is with the PE; wait for the answer.');
        }

        DB::table('crm_handoff_checklists')->updateOrInsert(['project_id' => $projectId, 'item' => $item], [
            'done' => $done ? 1 : 0, 'done_by' => $done ? user()->id : null, 'done_at' => $done ? now() : null,
            'note' => mb_substr(trim((string) $note), 0, 500) ?: null, 'updated_at' => now(),
        ]);
        Audit::event('project', $projectId, 'handoff_' . ($done ? 'ticked' : 'unticked'), self::ITEMS[$item][0]);
    }

    public static function submit(int $projectId): string
    {
        $d = self::lockedDetails($projectId);

        if (!in_array($d->handoff_status, ['open', 'returned'], true)) {
            throw new \InvalidArgumentException('The handoff is already ' . strtolower(self::STATUSES[$d->handoff_status][0]) . '.');
        }

        if ($missing = self::missing($projectId)) {
            throw new \InvalidArgumentException('Tick every item first; open: ' . implode(', ', $missing) . '.');
        }

        if (!$d->pe_id) {
            throw new \InvalidArgumentException('The project has no project engineer.');
        }

        DB::table('crm_project_details')->where('project_id', $projectId)->update(['handoff_status' => 'submitted', 'handoff_submitted_by' => user()->id,
            'handoff_submitted_at' => now(), 'handoff_note' => null, 'updated_at' => now()]);
        Audit::event('project', $projectId, 'handoff_submitted');
        $code = DB::table('projects')->where('id', $projectId)->value('project_short_code');
        Notices::send([(int) $d->pe_id], 'po_handoff', 'Handoff to accept: ' . $code, 'Every item is ticked; accept it to start the project, or return it with a note.',
            route('crm.pos.handoff', $projectId));

        return 'Sent to ' . (DB::table('users')->where('id', $d->pe_id)->value('name') ?: 'the PE') . ' for acceptance.';
    }

    public static function decide(int $projectId, bool $accept, ?string $note): string
    {
        $d = self::lockedDetails($projectId);
        $note = mb_substr(trim((string) $note), 0, 500) ?: null;

        if ($d->handoff_status !== 'submitted') {
            throw new \InvalidArgumentException('The handoff is not waiting for acceptance.');
        }

        if (!$accept && !$note) {
            throw new \InvalidArgumentException('Say what is missing, so the sales side can fix it.');
        }

        if ($accept && ($missing = self::missing($projectId))) {
            throw new \InvalidArgumentException('Open items: ' . implode(', ', $missing) . '.');
        }

        DB::table('crm_project_details')->where('project_id', $projectId)->update([
            'handoff_status' => $accept ? 'accepted' : 'returned', 'handoff_accepted_by' => $accept ? user()->id : null,
            'handoff_accepted_at' => $accept ? now() : null, 'handoff_note' => $note, 'updated_at' => now(),
        ]);
        Audit::event('project', $projectId, $accept ? 'handoff_accepted' : 'handoff_returned', $note);
        $code = DB::table('projects')->where('id', $projectId)->value('project_short_code');
        Notices::send(array_filter([(int) $d->handoff_submitted_by]), 'po_handoff_' . ($accept ? 'ok' : 'back'),
            'Handoff ' . ($accept ? 'accepted' : 'returned') . ': ' . $code, $note ?: 'The project may start.', route('crm.pos.handoff', $projectId));

        return $accept ? 'Accepted; the project may now move to In progress.' : 'Returned to the sales side.';
    }

    /** The PE of the project (or a PO manager) answers the handoff. */
    public static function canDecide(object $d): bool
    {
        return (int) $d->pe_id === (int) user()->id || PoAccess::isManager();
    }

    /**
     * Work's project screens change the status through the Project model; this stops a CRM project leaving "not started"
     * before its handoff is accepted (SRS 5.7 / 5.8). Projects without a CRM record are not touched.
     */
    public static function guard($project): void
    {
        if (!$project->isDirty('status') || in_array((string) $project->status, self::BEFORE_ACCEPTED, true)) {
            return;
        }

        $status = DB::table('crm_project_details')->where('project_id', $project->id)->value('handoff_status');

        if ($status !== null && $status !== 'accepted') {
            throw ValidationException::withMessages(['status' => 'This project waits for its delivery handoff (Sales → Purchase Orders → the project\'s handoff): '
                . 'every checklist item ticked and accepted by the PE. Until then it stays Not started.']);
        }
    }

    protected static function lockedDetails(int $projectId): object
    {
        $d = DB::table('crm_project_details')->where('project_id', $projectId)->lockForUpdate()->first();

        if (!$d) {
            throw new \InvalidArgumentException('This project has no CRM handoff.');
        }

        return $d;
    }
}

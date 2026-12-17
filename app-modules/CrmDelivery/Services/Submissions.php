<?php

namespace AppModules\CrmDelivery\Services;

use AppModules\Crm\Services\Audit;
use AppModules\Crm\Services\Files;
use AppModules\Crm\Services\Notices;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * The submissions log (SRS 5.10): each issue of deliverables, and what the client said. The latest one sets the project's
 * latest submission date and sub-status; an IFA / IFC ... tells Finance when a payment milestone waits for it; more
 * revisions than the requirement answers include ask the project engineer for a change order.
 */
class Submissions
{
    public const TYPES = ['model_review' => 'Model review', 'ifa' => 'IFA', 'ifc' => 'IFC', 'revision' => 'Revision', 'final' => 'Final', 'as_built' => 'As-built'];

    public const RESPONSES = ['approved' => ['Approved', '#027a48'], 'comments' => ['Approved with comments', '#b54708'], 'rejected' => ['Rejected', '#b42318']];

    private const SUB = ['model_review' => 'modelling', 'ifa' => 'ifa', 'ifc' => 'ifc_final', 'final' => 'ifc_final', 'as_built' => 'ifc_final'];

    /** PO milestone triggers a submission reaches. */
    private const TRIGGERS = ['model_review' => ['submission'], 'ifa' => ['submission', 'ifa'], 'ifc' => ['submission', 'ifc'], 'revision' => ['submission'], 'final' => ['submission'], 'as_built' => ['submission']];

    public static function of(int $projectId): \Illuminate\Support\Collection
    {
        $rows = DB::table('crm_submissions as s')->leftJoin('users as u', 'u.id', '=', 's.created_by')->where('s.company_id', company()->id)->where('s.project_id', $projectId)
            ->whereNull('s.deleted_at')->orderByDesc('s.submitted_on')->orderByDesc('s.id')->get(['s.*', 'u.name as by_name']);
        $ids = $rows->flatMap(fn ($s) => json_decode((string) $s->file_ids, true) ?: [])->all();
        $files = DB::table('crm_files')->whereIn('id', $ids ?: [0])->whereNull('deleted_at')->get(['id', 'name'])->keyBy('id');

        return $rows->each(fn ($s) => $s->files = collect(json_decode((string) $s->file_ids, true) ?: [])->map(fn ($id) => $files[$id] ?? null)->filter()->values());
    }

    public static function find(int $id): ?object
    {
        return DB::table('crm_submissions')->where('company_id', company()->id)->where('id', $id)->whereNull('deleted_at')->first();
    }

    /** @param UploadedFile[] $files @return array{0: array, 1: array<string, string>} */
    public static function validate(array $in, object $p, array $files): array
    {
        $e = [];
        $v = ['type' => (string) ($in['type'] ?? ''), 'revision' => mb_substr(trim((string) ($in['revision'] ?? '')), 0, 20) ?: null, 'submitted_on' => null,
            'transmittal' => mb_substr(trim((string) ($in['transmittal'] ?? '')), 0, 500) ?: null, 'note' => mb_substr(trim((string) ($in['note'] ?? '')), 0, 1000) ?: null];

        if (!isset(self::TYPES[$v['type']])) {
            $e['type'] = 'Choose what was submitted.';
        }
        if ($v['type'] === 'revision' && !$v['revision']) {
            $e['revision'] = 'Give the revision number.';
        }
        try {
            $v['submitted_on'] = Carbon::parse($in['submitted_on'] ?? 'x')->toDateString();
            if ($v['submitted_on'] > Delivery::today()) {
                $e['submitted_on'] = 'This date cannot be in the future.';
            }
        } catch (\Throwable) {
            $e['submitted_on'] = 'Give the date.';
        }
        if (count($files) > 10) {
            $e['files'] = 'At most 10 files; put more in a ZIP or give the transmittal link.';
        }
        foreach ($files as $f) {
            if ($problem = Files::problem($f, 'deliverable')) {
                $e['files'] = $problem;
            }
        }
        if (!$files && !$v['transmittal'] && !isset($e['files'])) {
            $e['transmittal'] = 'Attach the files, or give the transmittal link or number.';
        }
        if (!$e && Delivery::delayed($p) && !$p->delay_reason) {
            $v['delay_reason'] = mb_substr(trim((string) ($in['delay_reason'] ?? '')), 0, 1000);
            if ($v['delay_reason'] === '') {
                $e['delay_reason'] = 'The project is past its scheduled date: give the reason of the delay.';
            }
        }

        return [$v, $e];
    }

    /** @param UploadedFile[] $files */
    public static function add(object $p, array $v, array $files): string
    {
        return DB::transaction(function () use ($p, $v, $files) {
            if (isset($v['delay_reason'])) {
                DB::table('crm_project_details')->where('project_id', $p->id)->update(['delay_reason' => $v['delay_reason']]);
                Audit::changes('project', (int) $p->id, $p, ['delay_reason' => $v['delay_reason']], ['delay_reason']);
                unset($v['delay_reason']);
            }
            $ids = array_map(fn ($f) => Files::store('project_file', (int) $p->id, $f, 'deliverable'), array_values($files));
            DB::table('crm_submissions')->insert($v + ['company_id' => company()->id, 'project_id' => $p->id, 'file_ids' => $ids ? json_encode($ids) : null,
                'created_by' => user()->id, 'created_at' => now(), 'updated_at' => now()]);
            $label = self::TYPES[$v['type']] . ($v['revision'] ? ' ' . $v['revision'] : '');
            Audit::event('project', (int) $p->id, 'Submitted', $label . ' · ' . Carbon::parse($v['submitted_on'])->format('d-m-Y'));
            self::latest((int) $p->id);
            $told = Prompts::milestones($p, self::TRIGGERS[$v['type']], $label . ' submitted');
            $over = $v['type'] === 'revision' && self::overCycles($p);

            if ($over && $p->pe_id) {
                $n = self::cycles($p);
                Notices::once((int) $p->pe_id, 'delivery_cycles', 'project:' . $p->id . ':' . self::revisions((int) $p->id), 'Extra revision: ' . $p->project_short_code,
                    'Revision ' . self::revisions((int) $p->id) . ' is above the ' . $n . ' included in the price. Raise a change order for it.', route('crm.delivery.show', $p->id) . '?tab=changes&new=1');
            }

            return 'Submission saved.' . ($told ? ' Finance is told to invoice ' . $told . '.' : '') . ($over ? ' This revision is above the cycles included: raise a change order.' : '');
        });
    }

    /** @return array<string, string> */
    public static function respond(object $p, object $s, array $in): array
    {
        $e = [];
        $response = (string) ($in['response'] ?? '');
        $date = null;
        if (!isset(self::RESPONSES[$response])) {
            $e['response'] = 'Choose the client\'s answer.';
        }
        try {
            $date = Carbon::parse($in['response_date'] ?? 'x')->toDateString();
            if ($date > Delivery::today() || $date < substr((string) $s->submitted_on, 0, 10)) {
                $e['response_date'] = 'The date is between the submission and today.';
            }
        } catch (\Throwable) {
            $e['response_date'] = 'Give the date.';
        }
        if ($e) {
            return $e;
        }

        DB::transaction(function () use ($p, $s, $response, $date, $in) {
            DB::table('crm_submissions')->where('id', $s->id)->update(['response' => $response, 'response_date' => $date,
                'response_note' => mb_substr(trim((string) ($in['response_note'] ?? '')), 0, 1000) ?: null, 'updated_at' => now()]);
            Audit::event('project', (int) $p->id, 'Client answered', self::TYPES[$s->type] . ($s->revision ? ' ' . $s->revision : '') . ': ' . self::RESPONSES[$response][0]);
            self::latest((int) $p->id);
        });

        return [];
    }

    public static function remove(object $s): void
    {
        DB::transaction(function () use ($s) {
            DB::table('crm_submissions')->where('id', $s->id)->update(['deleted_at' => now()]);
            Audit::event('project', (int) $s->project_id, 'Submission removed', self::TYPES[$s->type] . ($s->revision ? ' ' . $s->revision : ''));
            self::latest((int) $s->project_id);
        });
    }

    /** The latest submission sets the date and the sub-status. */
    private static function latest(int $projectId): void
    {
        $s = DB::table('crm_submissions')->where('project_id', $projectId)->whereNull('deleted_at')->orderByDesc('submitted_on')->orderByDesc('id')->first();
        $set = ['latest_submission' => $s->submitted_on ?? null, 'updated_at' => now()];
        if ($s) {
            $before = DB::table('crm_submissions')->where('project_id', $projectId)->whereNull('deleted_at')->whereIn('type', ['ifc', 'final', 'as_built'])->exists();
            $set['sub_status'] = match (true) {
                in_array($s->response, ['comments', 'rejected'], true) => 'client_comments',
                $s->response === 'approved' && $s->type === 'ifa' => 'ifc_final',
                $s->type === 'revision' => $before ? 'ifc_final' : 'ifa',
                default => self::SUB[$s->type],
            };
        }
        $now = DB::table('crm_project_details')->where('project_id', $projectId)->value('sub_status');
        DB::table('crm_project_details')->where('project_id', $projectId)->update($set);
        Audit::changes('project', $projectId, ['sub_status' => $now], $set, ['sub_status']);
    }

    public static function revisions(int $projectId): int
    {
        return DB::table('crm_submissions')->where('project_id', $projectId)->where('type', 'revision')->whereNull('deleted_at')->count();
    }

    /** Revision cycles in the price: the requirement answers (Tekla #32, Revit #28); null when nothing was agreed. */
    public static function cycles(object $p): ?int
    {
        $v = $p->opportunity_id ? DB::table('crm_opportunity_answers')->where('opportunity_id', $p->opportunity_id)->whereIn('question', ['revision_cycles', 'revisions'])
            ->when($p->service_line, fn ($q) => $q->where('line', $p->service_line))->value('value') : null;

        return is_numeric($v) ? (int) $v : null;
    }

    public static function overCycles(object $p): bool
    {
        $n = self::cycles($p);

        return $n !== null && self::revisions((int) $p->id) > $n;
    }
}

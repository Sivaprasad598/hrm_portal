<?php

namespace AppModules\CrmTenders\Http\Controllers\Api;

use App\Http\Controllers\Api\Mobile\MobileController;
use AppModules\Crm\Services\Approvals;
use AppModules\Crm\Services\Notices;
use AppModules\CrmTenders\Services\Scorecard;
use AppModules\CrmTenders\Services\TenderAccess;
use AppModules\CrmTenders\Services\Tenders;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Tenders in the employee mobile app (/api/mobile/v1/crm/tenders...): my open tenders with their deadline band,
 * the Go/No-Go approvals waiting for me (with the bid / no-bid score), and the decision. Same rules as the web.
 */
class TenderMobileController extends MobileController
{
    protected function out(object $t): array
    {
        [$band, $days] = Tenders::band($t);

        return ['id' => (int) $t->id, 'number' => $t->number, 'title' => $t->title, 'status' => $t->status, 'status_label' => Tenders::STATUSES[$t->status][0] ?? $t->status,
            'authority' => $t->client_name ?: $t->authority, 'deadline_at' => $this->time($t->deadline_at), 'band' => $band, 'days_left' => $days,
            'estimated_value' => $t->estimated_value !== null ? (float) $t->estimated_value : null, 'currency' => $t->currency,
            'score' => $t->scorecard_score !== null ? (int) $t->scorecard_score : null, 'recommendation' => Scorecard::recommendation($t->scorecard_score !== null ? (int) $t->scorecard_score : null),
            'portal_url' => $t->portal_url, 'next_action' => $t->next_action, 'next_action_date' => $t->next_action_date];
    }

    /** Sales marked Coming soon: the tender endpoints answer 403 like the web pages. */
    protected function soon(): ?\Illuminate\Http\JsonResponse
    {
        $module = \App\Services\Access\ComingSoon::blocks('crm.tenders.index');

        return $module ? $this->fail($module . ' is coming soon.', 403) : null;
    }

    public function index()
    {
        if ($fail = $this->soon()) {
            return $fail;
        }

        if (!TenderAccess::canSee()) {
            return $this->fail('Tenders are not switched on for you.', 403);
        }

        $me = (int) $this->me()->id;
        $rows = Tenders::query()->whereIn('t.status', Tenders::OPEN)->where(fn ($q) => $q->where('t.bid_owner_id', $me)->orWhere('t.created_by', $me))
            ->orderBy('t.deadline_at')->limit(100)->get();

        return $this->ok(['items' => $rows->map(fn ($t) => $this->out($t))->values()]);
    }

    public function approvals()
    {
        if ($fail = $this->soon()) {
            return $fail;
        }

        $rows = Approvals::waitingFor($this->me())->where('kind', 'tender_go');
        $items = [];

        foreach ($rows as $a) {
            $t = Tenders::find((int) $a->subject_id);

            if ($t) {
                $items[] = $this->out($t) + ['asked_at' => $this->time($a->requested_at), 'reason' => $a->reason];
            }
        }

        return $this->ok(['items' => $items]);
    }

    public function decide(Request $request, int $tender)
    {
        if ($fail = $this->soon()) {
            return $fail;
        }

        $request->validate(['decision' => 'required|in:approve,reject', 'comment' => 'nullable|string|max:2000']);

        $t = Tenders::find($tender);
        $row = $t ? Approvals::latest('tender_go', 'tender', $tender)->first(fn ($r) => Approvals::canDecide($r)) : null;

        if (!$row) {
            return $this->fail('This Go/No-Go is not waiting for you.', 403);
        }

        $approve = $request->decision === 'approve';

        if (!$approve && trim((string) $request->comment) === '') {
            return $this->fail('Give the reason for a No-Go.', 422, ['comment' => 'Give the reason for a No-Go.']);
        }

        $state = Approvals::decide((int) $row->id, $approve, trim((string) $request->comment) ?: null);
        DB::table('crm_tender_progress')->insert(['tender_id' => $tender, 'from_status' => $t->status, 'to_status' => $t->status,
            'note' => ($approve ? 'Go approved' : 'No-Go') . ' (mobile app)' . ($request->comment ? ': ' . mb_substr((string) $request->comment, 0, 400) : ''),
            'created_by' => $this->me()->id, 'created_at' => now()]);
        Notices::send(array_unique(array_filter([(int) $t->bid_owner_id, (int) $t->created_by])), 'tender_go_decided',
            ($state === 'approved' ? 'Go: ' : ($state === 'rejected' ? 'No-Go: ' : 'Go/No-Go: next level · ')) . $t->number, $t->title, route('crm.tenders.show', $tender));

        return $this->ok(['state' => $state], $state === 'approved' ? 'Approved.' : ($state === 'rejected' ? 'No-Go recorded.' : 'Approved at your level.'));
    }
}

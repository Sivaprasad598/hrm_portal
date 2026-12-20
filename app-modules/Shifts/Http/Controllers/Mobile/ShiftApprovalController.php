<?php

namespace AppModules\Shifts\Http\Controllers\Mobile;

use App\Services\Leaves\LeaveApprovals;
use AppModules\Shifts\Services\ShiftRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * Shift change requests for those who decide them: a manager or division head their team's, HR and admin everybody's.
 * Who may see and decide what is the website's rule (Shift Requests page, ShiftRequests), taken from the person's role
 * and place in the Reporting To chain, so nothing is chosen by the app.
 */
class ShiftApprovalController extends ShiftController
{
    private const DECISIONS = ['approved', 'override', 'rejected'];

    /** The requests, by state: waiting for me (default), pending, approved, rejected, withdrawn, all. */
    public function index()
    {
        $request = request();
        $request->validate([
            'status' => ['nullable', Rule::in(['waiting', 'all', ...array_keys(ShiftRequests::STATUSES)])],
            'decided_by_me' => 'nullable|boolean',
            'search' => 'nullable|string|max:100',
            'per_page' => 'nullable|integer|between:1,100',
            'page' => 'nullable|integer|min:1',
        ]);

        $team = ShiftRequests::team();
        $waiting = ShiftRequests::waitingFor();

        if (!ShiftRequests::isDecider($team, $waiting)) {
            return $this->fail('Only managers and HR can see these requests.', 403);
        }

        $status = $request->status ?: 'waiting';
        $base = ShiftRequests::visible($team, $waiting);
        $counts = (clone $base)->reorder()->select('r.status', DB::raw('count(*) as n'))->groupBy('r.status')->pluck('n', 'status');

        $page = $base->when($status === 'waiting', fn ($q) => $q->whereIn('r.id', $waiting->pluck('id'))->orderBy('r.date_from'))
            ->when(isset(ShiftRequests::STATUSES[$status]), fn ($q) => $q->where('r.status', $status))
            ->when($request->boolean('decided_by_me'), fn ($q) => $q->whereExists(fn ($w) => $w->from('shift_request_steps as m')
                ->whereColumn('m.shift_request_id', 'r.id')->where('m.user_id', $this->me()->id)->whereIn('m.action', self::DECISIONS)))
            ->when(trim((string) $request->search), fn ($q, $s) => $q->where(fn ($w) => $w->where('u.name', 'like', "%$s%")->orWhere('d.employee_card_id', 'like', "%$s%")))
            ->orderByDesc('r.id')->paginate((int) ($request->per_page ?: 20));

        $decisions = $this->decisions(collect($page->items())->pluck('id'));
        $people = $this->people(collect($page->items())->pluck('user_id'));

        return $this->ok([
            'status' => $status,
            'counts' => ['waiting' => $waiting->count()] + collect(ShiftRequests::STATUSES)->map(fn ($s, $key) => (int) ($counts[$key] ?? 0))->all(),
            'requests' => collect($page->items())->map(fn ($r) => $this->row($r, $people, $decisions))->values(),
            'pagination' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show(int $id)
    {
        return $this->ok($this->full($this->seen($id)));
    }

    public function approve(Request $request, int $id)
    {
        return $this->decide($request, $id, fn ($r, $note) => ShiftRequests::approve($r, $note) === 'final'
            ? 'Approved. The shift is changed.' : 'Approved. It moved on to the next step.');
    }

    public function reject(Request $request, int $id)
    {
        return $this->decide($request, $id, function ($r, $note) {
            ShiftRequests::reject($r, $note);

            return 'Request rejected.';
        }, true);
    }

    // ------------------------------------------------------------------ helpers

    private function decide(Request $request, int $id, callable $do, bool $noteNeeded = false)
    {
        $request->validate(['note' => 'nullable|string|max:500']);
        $r = $this->seen($id);

        if ((int) $r->user_id === (int) $this->me()->id) {
            return $this->fail('Your own request is decided by somebody else.', 403);
        }

        if (!$mode = ShiftRequests::canAct($r)) {
            return $r->status === 'pending' ? $this->fail('This request is not waiting for you.', 403) : $this->fail('This request is already ' . $r->status . '.', 409);
        }

        if (($noteNeeded || $mode === 'override') && trim((string) $request->note) === '') {
            $why = $noteNeeded ? 'Give the reason for rejecting it.' : 'Give a note for approving ahead of the ' . LeaveApprovals::label($r->step) . '.';

            return $this->fail($why, 422, ['note' => [$why]]);
        }

        try {
            $message = $do($r, $request->note);
        } catch (RuntimeException $e) {
            return $this->fail($e->getMessage(), 409);      // decided by somebody else meanwhile, or the shift is gone
        }

        return $this->ok($this->full(ShiftRequests::find($id)), $message);
    }

    /** One this person may see: 404 for any other, so that ids tell nothing. */
    private function seen(int $id): object
    {
        $r = ShiftRequests::find($id);
        abort_if(!$r || !ShiftRequests::canView($r), 404);

        return $r;
    }

    private function full(object $r): array
    {
        return $this->row($r, $this->people(collect([$r->user_id])), $this->decisions(collect([$r->id])), true);
    }

    private function row(object $r, Collection $people, Collection $decisions, bool $full = false): array
    {
        $act = ShiftRequests::canAct($r);
        $by = $r->status === 'pending' ? null : $decisions->get($r->id);

        return ['id' => (int) $r->id, 'employee' => $people->get($r->user_id)]
            + array_diff_key($this->request($r, $full), ['can_withdraw' => 1])
            + [
                'can_act' => $act !== null,                                   // show Approve and Reject
                'note_needed_to_approve' => $act === 'override',              // HR, ahead of the manager
                'decided_by' => $by?->name,
                'decided_at' => $this->time($by?->created_at),
                'decision_note' => $by?->note,
            ];
    }

    /** The last decision of each request. */
    private function decisions(Collection $ids): Collection
    {
        return DB::table('shift_request_steps as t')->leftJoin('users as u', 'u.id', '=', 't.user_id')->whereIn('t.shift_request_id', $ids)
            ->whereIn('t.action', self::DECISIONS)->orderBy('t.id')->get(['t.shift_request_id', 't.note', 't.created_at', 'u.name'])->keyBy('shift_request_id');
    }

    private function people(Collection $ids): Collection
    {
        return DB::table('users as u')->leftJoin('employee_details as d', 'd.user_id', '=', 'u.id')->leftJoin('teams as t', 't.id', '=', 'd.department_id')
            ->leftJoin('designations as g', 'g.id', '=', 'd.designation_id')->whereIn('u.id', $ids->unique())
            ->get(['u.id', 'u.name', 'u.image', 'd.employee_card_id', 't.team_name', 'g.name as designation'])
            ->mapWithKeys(fn ($u) => [$u->id => ['id' => (int) $u->id, 'name' => $u->name, 'code' => $u->employee_card_id, 'division' => $u->team_name,
                'designation' => $u->designation, 'photo_url' => $u->image ? $this->publicUrl('avatar/' . $u->image) : null]]);
    }
}

<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\LegacyController;
use App\Http\Controllers\ProbationRequestController;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Probation period requests for HR in the app (2027-01-02): the people whose probation has ended,
 * one request with its messages, and the decision. Approve (confirmed), reject (off-boarded, login
 * off) and message go through the website's ProbationRequestController, so records, history and
 * notices are the website's. Only people who may decide on the website (edit_employees = all).
 */
class ProbationReviewController extends MobileController
{
    use RunsWebStep;

    public function index(Request $request)
    {
        if ($no = $this->refusal()) {
            return $no;
        }

        $request->validate([
            'status' => 'nullable|in:pending,approved,rejected,all',
            'search' => 'nullable|string|max:100',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        LegacyController::checkProbationsNow();   // as the website's page: ended probations show at once

        $status = $request->status ?: 'pending';
        $base = fn () => $this->query()->whereNotNull('ed.probation_review_status');

        $page = $base()
            ->when($status !== 'all', fn ($q) => $q->where('ed.probation_review_status', $status))
            ->when($request->search, fn ($q, $s) => $q->where(fn ($w) => $w->where('u.name', 'like', "%{$s}%")->orWhere('ed.employee_id', 'like', "%{$s}%")))
            ->orderByRaw("ed.probation_review_status = 'pending' desc")->orderByRaw('coalesce(ed.probation_reviewed_at, ed.updated_at) desc')
            ->paginate((int) ($request->per_page ?: 20));

        $counts = $base()->reorder()->selectRaw('ed.probation_review_status as s, count(*) as n')->groupBy('s')->pluck('n', 's');
        $months = $this->months();

        return $this->ok([
            'status' => $status,
            'probation_months' => $months,
            'counts' => [
                'pending' => (int) ($counts['pending'] ?? 0),
                'approved' => (int) ($counts['approved'] ?? 0),
                'rejected' => (int) ($counts['rejected'] ?? 0),
            ],
            'requests' => collect($page->items())->map(fn ($r) => $this->row($r, $months))->values(),
            'pagination' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show($id)
    {
        if ($no = $this->refusal()) {
            return $no;
        }

        $r = $this->find($id);

        return $r ? $this->ok($this->detail($r)) : $this->fail('Probation request not found.', 404);
    }

    /** Optional remark. The employee is confirmed. */
    public function approve(Request $request, $id)
    {
        $request->validate(['remark' => 'nullable|string|max:1000']);

        return $this->web('approve', $request, $id);
    }

    /** remark required. The employee is off-boarded and their login turned off (as on the website). */
    public function reject(Request $request, $id)
    {
        $request->validate(['remark' => 'required|string|max:1000'], ['remark.required' => 'Give the reason for rejecting it.']);

        return $this->web('reject', $request, $id);
    }

    /** message required: goes to the employee's notifications and e-mail; any time. */
    public function message(Request $request, $id)
    {
        $request->validate(['message' => 'required|string|max:1000'], ['message.required' => 'Write the message.']);

        return $this->web('message', $request, $id);
    }

    private function web(string $step, Request $request, $id)
    {
        if ($no = $this->refusal()) {
            return $no;
        }

        $r = $this->find($id);

        if (!$r) {
            return $this->fail('Probation request not found.', 404);
        }

        if ($step !== 'message' && $r->probation_review_status !== 'pending') {
            return $this->fail('This probation request was already ' . $r->probation_review_status . '.', 409);
        }

        [$ok, $message, $status] = $this->runWeb(fn () => app(ProbationRequestController::class)->{$step}($request, (int) $r->id));

        return $ok ? $this->ok($this->detail($this->find($id)), $message) : $this->fail($message ?: 'This could not be saved.', $status);
    }

    // ------------------------------------------------------------------ helpers

    private function refusal()
    {
        return user()->permission('edit_employees') === 'all' ? null : $this->fail('Probation requests are for HR.', 403);
    }

    private function query()
    {
        return DB::table('employee_details as ed')->join('users as u', 'u.id', '=', 'ed.user_id')
            ->leftJoin('teams as t', 't.id', '=', 'ed.department_id')->leftJoin('designations as d', 'd.id', '=', 'ed.designation_id')
            ->leftJoin('users as rv', 'rv.id', '=', 'ed.probation_reviewed_by')
            ->where('ed.company_id', $this->me()->company_id)
            ->select('ed.id', 'ed.user_id', 'ed.employee_id', 'ed.joining_date', 'ed.employment_status', 'ed.probation_review_status',
                'ed.probation_admin_remarks', 'ed.probation_reviewed_at', 'u.name', 'u.email', 'u.image', 'u.status as login_status',
                't.team_name as division', 'd.name as designation', 'rv.name as reviewer');
    }

    private function find($id): ?object
    {
        return $this->query()->whereNotNull('ed.probation_review_status')->where('ed.id', (int) $id)->first();
    }

    private function months(): ?int
    {
        $m = DB::table('probation_period_settings')->where('company_id', $this->me()->company_id)->orderByDesc('id')->value('months');

        return $m !== null ? (int) $m : null;
    }

    private function row(object $r, ?int $months): array
    {
        $joined = $r->joining_date ? Carbon::parse($r->joining_date) : null;

        return [
            'id' => (int) $r->id,
            'employee' => [
                'id' => (int) $r->user_id,
                'name' => $r->name,
                'employee_id' => $r->employee_id,
                'designation' => $r->designation,
                'division' => $r->division,
                'photo_url' => $r->image ? asset_url_local_s3('avatar/' . $r->image) : asset('img/gravatar.png'),
            ],
            'joining_date' => $joined?->toDateString(),
            'completion_date' => $joined && $months !== null ? $joined->copy()->addMonths($months)->toDateString() : null,
            'status' => $r->probation_review_status,
            'employment_status' => $r->employment_status,
            'remarks' => $r->probation_admin_remarks,
            'reviewed_by' => $r->reviewer,
            'reviewed_at' => $this->time($r->probation_reviewed_at),
        ];
    }

    private function detail(object $r): array
    {
        return $this->row($r, $this->months()) + [
            'email' => $r->email,
            'messages' => DB::table('probation_replies as p')->join('users as s', 's.id', '=', 'p.user_id')
                ->where('p.employee_details_id', $r->id)->orderBy('p.created_at')->get(['p.message', 'p.sender_type', 'p.created_at', 's.name'])
                ->map(fn ($m) => ['from' => $m->name, 'sender_type' => $m->sender_type, 'message' => $m->message, 'at' => $this->time($m->created_at)])->values(),
            'can_decide' => $r->probation_review_status === 'pending',
        ];
    }
}

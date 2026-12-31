<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Models\EmployeeDetails;
use App\Models\Resignation;
use App\Models\ResignationReply;
use App\Notifications\NewResignationMessage;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;

/**
 * My resignation in the app (2026-12-31): the same steps as the website's Resignation page
 * (App\Http\Controllers\ResignationController) - submit one, change or withdraw it while HR has
 * not decided, and talk to HR about it. HR is told of a new resignation by the website's own
 * ResignationObserver -> ResignationListener, and of every message like on the website.
 * One live resignation at a time (Resignation::openFor). HR decides in ResignationReviewController.
 */
class ResignationController extends MobileController
{
    public function index()
    {
        $me = $this->me();
        $list = Resignation::where('user_id', $me->id)->with('replies.sender', 'reviewedBy')->orderByDesc('created_at')->get();
        $open = Resignation::openFor((int) $me->id);
        $detail = EmployeeDetails::where('user_id', $me->id)->first();

        return $this->ok([
            'employment_status' => $detail
                ? EmployeeDetails::where('id', $detail->id)->selectRaw(EmployeeDetails::employmentStatusSql() . ' as status')->value('status')
                : 'confirmed',
            'can_submit' => !$open,
            'open_id' => $open?->id,
            'resignations' => $list->map(fn ($r) => self::row($r, true))->values(),
        ]);
    }

    public function show($id)
    {
        $r = Resignation::where('user_id', $this->me()->id)->with('replies.sender', 'reviewedBy')->find($id);

        return $r ? $this->ok(self::row($r, true)) : $this->fail('Resignation not found.', 404);
    }

    public function store(Request $request)
    {
        $me = $this->me();

        if ($open = Resignation::openFor((int) $me->id)) {
            return $this->fail($open->status === 'pending'
                ? 'You already have a resignation request pending HR review.'
                : 'Your resignation has already been approved. Contact HR to change it.', 409);
        }

        $data = $this->validated($request);
        $date = Carbon::parse($data['resignation_date'])->toDateString();

        $r = Resignation::create([
            'user_id' => $me->id,
            'company_id' => $me->company_id,
            'exit_type' => 'resignation',
            'reason' => $data['reason'],
            'resignation_date' => $date,
            'notice_start_date' => $date,
            'notice_served' => $data['notice_served'] ?? null,
            'remarks' => $data['remarks'] ?? null,
            'status' => 'pending',
        ]);

        return $this->ok(self::row($r->fresh(['replies.sender', 'reviewedBy']), true),
            'Your resignation has been submitted successfully. HR will review it shortly.', 201);
    }

    public function update(Request $request, $id)
    {
        $r = Resignation::where('user_id', $this->me()->id)->find($id);

        if (!$r) {
            return $this->fail('Resignation not found.', 404);
        }

        if ($r->status !== 'pending') {
            return $this->fail('This resignation has already been reviewed by HR and can no longer be edited.', 409);
        }

        $data = $this->validated($request);
        $date = Carbon::parse($data['resignation_date'])->toDateString();

        $r->update([
            'reason' => $data['reason'],
            'resignation_date' => $date,
            'notice_start_date' => $date,
            'notice_served' => $data['notice_served'] ?? null,
            'remarks' => $data['remarks'] ?? null,
        ]);

        return $this->ok(self::row($r->fresh(['replies.sender', 'reviewedBy']), true), 'Your resignation request has been updated.');
    }

    /** Withdraw while HR has not decided - removed, as the website does. */
    public function destroy($id)
    {
        $r = Resignation::where('user_id', $this->me()->id)->find($id);

        if (!$r) {
            return $this->fail('Resignation not found.', 404);
        }

        if ($r->status !== 'pending') {
            return $this->fail('This resignation has already been reviewed by HR and can no longer be withdrawn.', 409);
        }

        $r->replies()->delete();
        $r->delete();

        return $this->ok(null, 'Your resignation request has been withdrawn.');
    }

    public function reply(Request $request, $id)
    {
        $request->validate(['message' => 'required|string|max:2000']);
        $r = Resignation::where('user_id', $this->me()->id)->find($id);

        if (!$r) {
            return $this->fail('Resignation not found.', 404);
        }

        ResignationReply::create([
            'resignation_id' => $r->id,
            'user_id' => $this->me()->id,
            'sender_type' => 'employee',
            'message' => $request->message,
        ]);

        Notification::send(Resignation::adminRecipients((int) $r->company_id), new NewResignationMessage($r, $request->message));

        return $this->ok(self::row($r->fresh(['replies.sender', 'reviewedBy']), true), 'Your message has been sent to HR.', 201);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'resignation_date' => 'required|date_format:Y-m-d',
            'reason' => 'required|string|max:255',
            'notice_served' => 'nullable|in:yes,no',
            'remarks' => 'nullable|string|max:1000',
        ]);
    }

    /** pending / rejected / notice_period / completed, as Resignation::effectiveStatusSql. */
    public static function status(Resignation $r): string
    {
        if ($r->status !== 'approved') {
            return (string) $r->status;
        }

        return (!$r->last_working_date || $r->last_working_date->gte(today())) ? 'notice_period' : 'completed';
    }

    /** One resignation for the app; $mine: messages from the employee say "You". */
    public static function row(Resignation $r, bool $mine = false): array
    {
        return [
            'id' => $r->id,
            'status' => self::status($r),
            'resignation_date' => $r->resignation_date?->toDateString(),
            'reason' => $r->reason,
            'notice_served' => $r->notice_served,
            'remarks' => $r->remarks,
            'notice_period' => $r->status === 'approved' ? Resignation::noticePeriodLabel($r->notice_period_id, $r->notice_period_days) : null,
            'notice_start_date' => $r->status === 'approved' ? $r->notice_start_date?->toDateString() : null,
            'last_working_date' => $r->last_working_date?->toDateString(),
            'hr_remarks' => $r->admin_remarks,
            'reviewed_by' => $r->reviewedBy?->name,
            'reviewed_at' => $r->reviewed_at?->toIso8601String(),
            'submitted_at' => $r->created_at?->toIso8601String(),
            'can_edit' => $r->status === 'pending',
            'messages' => $r->relationLoaded('replies') ? $r->replies->map(fn ($m) => [
                'from' => $m->sender_type,
                'name' => ($mine && $m->sender_type === 'employee') ? 'You' : ($m->sender?->name ?? ($m->sender_type === 'admin' ? 'HR' : 'Employee')),
                'message' => $m->message,
                'at' => $m->created_at?->toIso8601String(),
            ])->values() : [],
        ];
    }
}

<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Services\Attendance\CorrectionApprovals;
use App\Services\Leaves\LeaveApprovals;
use AppModules\Shifts\Services\ShiftRequests;
use AppModules\TimePermissions\Services\TimePermissions;
use Carbon\Carbon;

/**
 * "Waiting for you" in the app (2026-12-31): everything this person has to decide, in one call -
 * leave applications, attendance corrections, shift change requests and (for HR) permission
 * requests. The same lists the website's approvers work from; each item says which endpoint
 * opens and decides it. HR area only (CRM approvals stay out while Sales is "Coming soon").
 */
class ApprovalsController extends MobileController
{
    public function index()
    {
        $items = collect()
            ->concat($this->leaves())
            ->concat($this->corrections())
            ->concat($this->shifts())
            ->concat($this->permissions())
            ->concat($this->resignations())
            ->sortBy('date')->values();

        return $this->ok([
            'counts' => self::counts(),
            'items' => $items,
        ]);
    }

    /** How many wait for this person, by kind (also on the dashboard and GET /me). */
    public static function counts(): array
    {
        $count = fn (callable $f) => (int) rescue($f, 0, false);

        $counts = [
            'leaves' => $count(fn () => LeaveApprovals::waitingFor()->groupBy(fn ($l) => $l->unique_id ?: 'id-' . $l->id)->count()),
            'attendance_corrections' => $count(fn () => CorrectionApprovals::waitingFor()->count()),
            'shift_requests' => $count(fn () => class_exists(ShiftRequests::class) ? ShiftRequests::waitingFor()->count() : 0),
            'permissions' => $count(fn () => class_exists(TimePermissions::class) && TimePermissions::isHr()
                ? TimePermissions::query()->where('p.status', 'pending')->where('p.user_id', '!=', (int) auth()->id())->count() : 0),
            'resignations' => $count(fn () => self::decidesResignations()
                ? \App\Models\Resignation::where('company_id', auth()->user()->company_id)->where('status', 'pending')->where('user_id', '!=', (int) auth()->id())->count() : 0),
        ];

        return $counts + ['total' => array_sum($counts)];
    }

    private function leaves()
    {
        return LeaveApprovals::waitingFor()->groupBy(fn ($l) => $l->unique_id ?: 'id-' . $l->id)->map(function ($group) {
            $first = $group->sortBy('leave_date')->first();
            $days = (float) $group->sum(fn ($l) => $l->duration === 'half day' ? 0.5 : 1);

            return [
                'kind' => 'leave',
                'id' => $first->id,
                'employee' => ['id' => (int) $first->user_id, 'name' => $first->user?->name, 'photo_url' => $first->user?->image_url],
                'title' => ($first->type?->type_name ?: 'Leave') . ' · ' . rtrim(rtrim(number_format($days, 1), '0'), '.') . ' day' . ($days == 1 ? '' : 's'),
                'date' => Carbon::parse($first->leave_date)->toDateString(),
                'to_date' => Carbon::parse($group->max('leave_date'))->toDateString(),
                'step' => LeaveApprovals::label($first->approval_step),
                'open' => 'GET /team/leaves/' . $first->id,
            ];
        })->values();
    }

    private function corrections()
    {
        return CorrectionApprovals::waitingFor()->map(fn ($r) => [
            'kind' => 'attendance_correction',
            'id' => $r->id,
            'employee' => ['id' => (int) $r->user_id, 'name' => $r->user?->name, 'photo_url' => $r->user?->image_url],
            'title' => 'Attendance correction',
            'date' => Carbon::parse($r->date)->toDateString(),
            'to_date' => null,
            'step' => CorrectionApprovals::label($r->approval_step ?: 'hr'),
            'open' => 'GET /team/attendance-corrections/' . $r->id,
        ])->values();
    }

    private function shifts()
    {
        if (!class_exists(ShiftRequests::class)) {
            return collect();
        }

        return ShiftRequests::waitingFor()->map(fn ($r) => [
            'kind' => 'shift_request',
            'id' => (int) $r->id,
            'employee' => ['id' => (int) $r->user_id, 'name' => $r->name ?? null, 'photo_url' => null],
            'title' => 'Shift change' . (!empty($r->shift_name) ? ' to ' . $r->shift_name : ''),
            'date' => substr((string) ($r->date_from ?? ''), 0, 10) ?: null,
            'to_date' => isset($r->date_to) ? substr((string) $r->date_to, 0, 10) : null,
            'step' => (string) ($r->step ?? ''),
            'open' => 'GET /shifts/approvals/' . $r->id,
        ])->values();
    }

    /** HR who may approve resignations on the website (edit_employees = all). */
    public static function decidesResignations(): bool
    {
        return (bool) rescue(fn () => user()->permission('edit_employees') === 'all', false, false);
    }

    private function resignations()
    {
        if (!self::decidesResignations()) {
            return collect();
        }

        return \App\Models\Resignation::where('company_id', auth()->user()->company_id)->where('status', 'pending')
            ->where('user_id', '!=', (int) auth()->id())->with('employee')->orderBy('created_at')->limit(50)->get()
            ->map(fn ($r) => [
                'kind' => 'resignation',
                'id' => (int) $r->id,
                'employee' => ['id' => (int) $r->user_id, 'name' => $r->employee?->name, 'photo_url' => $r->employee?->image_url],
                'title' => 'Resignation',
                'date' => $r->resignation_date?->toDateString(),
                'to_date' => null,
                'step' => 'HR',
                'open' => 'GET /hr/resignations/' . $r->id,
            ])->values();
    }

    private function permissions()
    {
        if (!class_exists(TimePermissions::class) || !TimePermissions::isHr()) {
            return collect();
        }

        return TimePermissions::query()->where('p.status', 'pending')->where('p.user_id', '!=', (int) auth()->id())->orderBy('p.start_at')->limit(50)->get()
            ->map(fn ($p) => [
                'kind' => 'permission',
                'id' => (int) $p->id,
                'employee' => ['id' => (int) $p->user_id, 'name' => $p->name ?? null, 'photo_url' => null],
                'title' => 'Permission · ' . substr((string) $p->start_at, 11, 5) . '–' . substr((string) $p->end_at, 11, 5),
                'date' => substr((string) $p->date, 0, 10),
                'to_date' => null,
                'step' => 'HR',
                'open' => 'GET /permissions/approvals/' . $p->id,
            ])->values();
    }
}

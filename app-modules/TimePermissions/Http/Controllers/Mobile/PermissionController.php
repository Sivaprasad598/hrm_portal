<?php

namespace AppModules\TimePermissions\Http\Controllers\Mobile;

use App\Http\Controllers\Api\Mobile\MobileController;
use App\Services\Attendance\ShiftHistory;
use AppModules\TimePermissions\Services\TimePermissions;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/** The employee's own permissions (short time off) in the app. The rules are the website's (TimePermissions). */
class PermissionController extends MobileController
{
    /** How many are used and left in a month (this one, or ?date=), and the requests, newest first. */
    public function index()
    {
        $request = request();
        $request->validate(['status' => ['nullable', Rule::in(array_keys(TimePermissions::STATUSES))], 'date' => 'nullable|date_format:Y-m-d',
            'per_page' => 'nullable|integer|between:1,100', 'page' => 'nullable|integer|min:1']);

        $page = TimePermissions::query()->where('p.user_id', $this->me()->id)->when($request->status, fn ($q, $s) => $q->where('p.status', $s))
            ->orderByDesc('p.start_at')->orderByDesc('p.id')->paginate((int) ($request->per_page ?: 20));

        return $this->ok([
            'limits' => ['max_minutes_per_month' => (int) TimePermissions::limits()->max_minutes, 'max_per_month' => (int) TimePermissions::limits()->max_per_month],
            'earliest_date' => ShiftHistory::today()->toDateString(),
            'usage' => $this->usage((int) $this->me()->id, $request->date),
            // the Approvals screen: HR only
            'can_approve' => TimePermissions::isHr(),
            'waiting_for_me' => TimePermissions::waiting()->count(),
            'permissions' => collect($page->items())->map(fn ($p) => $this->row($p))->values(),
            'pagination' => $this->pages($page),
        ]);
    }

    public function show(int $id)
    {
        return $this->ok($this->row($this->own($id)));
    }

    public function store(Request $request)
    {
        $request->validate(['date' => 'required|date_format:Y-m-d', 'from_time' => 'required|date_format:H:i', 'to_time' => 'required|date_format:H:i', 'reason' => 'required|string|max:500']);

        try {
            $id = TimePermissions::submit($this->me(), $request->date, $request->from_time, $request->to_time, $request->reason);
        } catch (RuntimeException $e) {
            return $this->fail($e->getMessage());
        }

        return $this->ok($this->row($this->own($id)), 'Request sent to HR.', 201);
    }

    public function withdraw(int $id)
    {
        try {
            TimePermissions::withdraw($this->own($id));
        } catch (RuntimeException $e) {
            return $this->fail($e->getMessage(), 409);
        }

        return $this->ok($this->row($this->own($id)), 'Request withdrawn.');
    }

    // ------------------------------------------------------------------ helpers

    private function own(int $id): object
    {
        $p = TimePermissions::find($id);
        abort_if(!$p || (int) $p->user_id !== (int) $this->me()->id, 404);

        return $p;
    }

    /** used, used_minutes and what is left count pending ones too; taken and the overall numbers are approved ones. */
    protected function usage(int $userId, ?string $date = null): array
    {
        $u = TimePermissions::usage($userId, $date);

        return ['month' => $u['month'], 'limit' => $u['limit'], 'used' => $u['used'], 'left' => $u['left'],
            'used_minutes' => $u['used_minutes'], 'left_minutes' => $u['left_minutes'], 'pending' => $u['pending'], 'taken' => $u['taken'],
            'taken_minutes' => $u['minutes'], 'overall_taken' => $u['total'], 'overall_minutes' => $u['total_minutes']];
    }

    protected function row(object $p): array
    {
        return [
            'id' => (int) $p->id,
            'date' => substr((string) $p->date, 0, 10),
            'from_time' => substr((string) $p->start_at, 11, 5),
            'to_time' => substr((string) $p->end_at, 11, 5),
            'minutes' => (int) $p->minutes,
            'time_text' => TimePermissions::hours($p),
            'reason' => $p->reason,
            'status' => $p->status,                                 // pending | approved | rejected | withdrawn
            'status_label' => $p->status === 'pending' ? 'Pending with HR' : TimePermissions::STATUSES[$p->status][0],
            'decided_by' => $p->decided_name,
            'decided_at' => $this->time($p->decided_at),
            'decision_note' => $p->note,
            'can_withdraw' => $p->status === 'pending' && (int) $p->user_id === (int) $this->me()->id,
            'requested_at' => $this->time($p->created_at),
        ];
    }

    protected function pages($page): array
    {
        return ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()];
    }
}

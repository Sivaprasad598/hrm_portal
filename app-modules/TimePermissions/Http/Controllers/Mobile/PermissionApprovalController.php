<?php

namespace AppModules\TimePermissions\Http\Controllers\Mobile;

use AppModules\TimePermissions\Services\TimePermissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Permission requests for HR in the app: who may decide is the website's rule, nothing is chosen by the app. */
class PermissionApprovalController extends PermissionController
{
    /** By state: pending (default), approved, rejected, withdrawn, all. */
    public function index()
    {
        $request = request();
        $request->validate(['status' => ['nullable', Rule::in(['all', ...array_keys(TimePermissions::STATUSES)])], 'search' => 'nullable|string|max:100',
            'per_page' => 'nullable|integer|between:1,100', 'page' => 'nullable|integer|min:1']);

        if (!TimePermissions::isHr()) {
            return $this->fail('Only HR can see these requests.', 403);
        }

        $status = $request->status ?: 'pending';
        $base = TimePermissions::query()->where('p.user_id', '!=', $this->me()->id);
        $counts = (clone $base)->reorder()->select('p.status', DB::raw('count(*) as n'))->groupBy('p.status')->pluck('n', 'status');
        $page = $base->when($status !== 'all', fn ($q) => $q->where('p.status', $status))
            ->when(trim((string) $request->search), fn ($q, $s) => $q->where(fn ($w) => $w->where('u.name', 'like', "%$s%")->orWhere('d.employee_card_id', 'like', "%$s%")))
            ->orderByDesc('p.start_at')->orderByDesc('p.id')->paginate((int) ($request->per_page ?: 20));

        return $this->ok([
            'status' => $status,
            'counts' => collect(TimePermissions::STATUSES)->map(fn ($s, $key) => (int) ($counts[$key] ?? 0))->all(),
            'requests' => collect($page->items())->map(fn ($p) => $this->full($p))->values(),
            'pagination' => $this->pages($page),
        ]);
    }

    /** One request, with how many that person had in its month and overall, and their earlier ones. */
    public function show(int $id)
    {
        $p = $this->seen($id);
        $past = TimePermissions::query()->where('p.user_id', $p->user_id)->where('p.id', '!=', $p->id)->where('p.status', '!=', 'withdrawn')->orderByDesc('p.start_at')->limit(20)->get();

        return $this->ok($this->full($p) + ['earlier' => $past->map(fn ($o) => $this->row($o))->values()]);
    }

    public function approve(Request $request, int $id)
    {
        return $this->decide($request, $id, 'approve', 'Permission approved.');
    }

    public function reject(Request $request, int $id)
    {
        return $this->decide($request, $id, 'reject', 'Request rejected.');
    }

    private function decide(Request $request, int $id, string $what, string $message)
    {
        $request->validate(['note' => ($what === 'reject' ? 'required' : 'nullable') . '|string|max:500'], ['note.required' => 'Give the reason for rejecting it.']);
        $p = $this->seen($id);

        if ((int) $p->user_id === (int) $this->me()->id) {
            return $this->fail('Your own request is decided by somebody else.', 403);
        }

        try {
            TimePermissions::$what($p, $request->note);
        } catch (RuntimeException $e) {
            return $this->fail($e->getMessage(), 409);
        }

        return $this->ok($this->full(TimePermissions::find($id)), $message);
    }

    /** 404 for anybody but HR, so that ids tell nothing. */
    private function seen(int $id): object
    {
        $p = TimePermissions::find($id);
        abort_if(!$p || !TimePermissions::isHr(), 404);

        return $p;
    }

    private function full(object $p): array
    {
        return ['employee' => ['id' => (int) $p->user_id, 'name' => $p->name, 'code' => $p->code]] + $this->row($p)
            + ['can_act' => TimePermissions::canAct($p), 'usage' => $this->usage((int) $p->user_id, (string) $p->date)];
    }
}

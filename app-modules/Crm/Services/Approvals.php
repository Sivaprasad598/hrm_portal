<?php

namespace AppModules\Crm\Services;

use Illuminate\Support\Facades\DB;

/**
 * Approval requests on CRM records (Tender Go/No-Go, quotes, CORs). A request has one or more levels,
 * each held by a role (or one named person). Level 1 is "pending", later levels "waiting"; approving a
 * level opens the next; the request is approved when the last level approves, rejected as soon as any
 * level rejects (a comment is required). Asking again cancels what was still open.
 */
class Approvals
{
    /**
     * @param array<int, string|int> $levels role names (or user ids) in order, e.g. ['bd_master', 'ceo']
     * @return int the id of the level-1 row
     */
    public static function request(string $kind, string $subjectType, int $subjectId, array $levels, ?string $reason = null): int
    {
        $levels = array_values(array_filter($levels, fn ($l) => $l !== null && $l !== ''));

        if (!$levels) {
            throw new \InvalidArgumentException('No approver is set for ' . $kind . ' (CRM Settings -> Approvals).');
        }

        return DB::transaction(function () use ($kind, $subjectType, $subjectId, $levels, $reason) {
            self::cancelOpen($kind, $subjectType, $subjectId);
            $first = 0;

            foreach ($levels as $i => $approver) {
                $id = (int) DB::table('crm_approvals')->insertGetId([
                    'company_id' => company()->id, 'kind' => $kind, 'subject_type' => $subjectType, 'subject_id' => $subjectId,
                    'level' => $i + 1,
                    'approver_role' => is_int($approver) ? null : (string) $approver,
                    'approver_id' => is_int($approver) ? $approver : null,
                    'status' => $i === 0 ? 'pending' : 'waiting', 'reason' => $reason ? mb_substr($reason, 0, 255) : null,
                    'requested_by' => user()->id, 'requested_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);
                $first = $first ?: $id;
            }

            Audit::event($subjectType, $subjectId, 'approval_requested', $kind . ($reason ? ': ' . $reason : ''));

            return $first;
        });
    }

    /** approved / rejected / pending / none - the state of the latest request of that kind on the record. */
    public static function state(string $kind, string $subjectType, int $subjectId): string
    {
        $rows = self::latest($kind, $subjectType, $subjectId);

        if ($rows->isEmpty()) {
            return 'none';
        }

        if ($rows->contains('status', 'rejected')) {
            return 'rejected';
        }

        if ($rows->every(fn ($r) => $r->status === 'approved')) {
            return 'approved';
        }

        return $rows->contains('status', 'cancelled') ? 'none' : 'pending';
    }

    /** The rows of the latest request (all its levels). */
    public static function latest(string $kind, string $subjectType, int $subjectId): \Illuminate\Support\Collection
    {
        $base = DB::table('crm_approvals')->where('company_id', company()->id)->where('kind', $kind)
            ->where('subject_type', $subjectType)->where('subject_id', $subjectId);
        $start = (clone $base)->where('level', 1)->max('id');

        return $start ? (clone $base)->where('id', '>=', $start)->orderBy('level')->get() : collect();
    }

    /** Can this user decide that (pending) row? */
    public static function canDecide(object $row, ?\App\Models\User $user = null): bool
    {
        $user ??= user();

        if (!$user || $row->status !== 'pending') {
            return false;
        }

        if ($row->approver_id) {
            return (int) $row->approver_id === (int) $user->id;
        }

        // strictly the named role: approvals are given by the approvers themselves, not by an admin on their behalf
        $roles = $user->id === user()?->id ? user_roles() : $user->roles()->pluck('name')->all();

        return in_array($row->approver_role, $roles, true);
    }

    /** Approve or reject one pending level. @return string the request's state afterwards */
    public static function decide(int $rowId, bool $approve, ?string $comment = null): string
    {
        return DB::transaction(function () use ($rowId, $approve, $comment) {
            $row = DB::table('crm_approvals')->where('company_id', company()->id)->where('id', $rowId)->lockForUpdate()->first();

            if (!$row || !self::canDecide($row)) {
                throw new \RuntimeException('This approval is not waiting for you.');
            }

            if (!$approve && trim((string) $comment) === '') {
                throw new \InvalidArgumentException('Give the reason for rejecting.');
            }

            DB::table('crm_approvals')->where('id', $row->id)->update([
                'status' => $approve ? 'approved' : 'rejected', 'decided_by' => user()->id, 'decided_at' => now(),
                'comment' => $comment ?: null, 'updated_at' => now(),
            ]);

            $later = DB::table('crm_approvals')->where('company_id', company()->id)->where('kind', $row->kind)
                ->where('subject_type', $row->subject_type)->where('subject_id', $row->subject_id)
                ->where('id', '>', $row->id)->where('status', 'waiting')->orderBy('level');

            if ($approve) {
                $next = (clone $later)->first();

                if ($next) {
                    DB::table('crm_approvals')->where('id', $next->id)->update(['status' => 'pending', 'updated_at' => now()]);
                }
            } else {
                (clone $later)->update(['status' => 'cancelled', 'updated_at' => now()]);
            }

            Audit::event($row->subject_type, (int) $row->subject_id, $approve ? 'approval_given' : 'approval_rejected',
                $row->kind . ' level ' . $row->level . ($comment ? ': ' . $comment : ''));

            return self::state($row->kind, $row->subject_type, (int) $row->subject_id);
        });
    }

    /** Open requests waiting for this user (their roles, or them by name). */
    public static function waitingFor(?\App\Models\User $user = null): \Illuminate\Support\Collection
    {
        $user ??= user();
        $roles = user_roles();

        return DB::table('crm_approvals')->where('company_id', company()->id)->where('status', 'pending')
            ->where(fn ($q) => $q->whereIn('approver_role', $roles)->orWhere('approver_id', $user->id))
            ->orderBy('requested_at')->get();
    }

    protected static function cancelOpen(string $kind, string $subjectType, int $subjectId): void
    {
        DB::table('crm_approvals')->where('company_id', company()->id)->where('kind', $kind)
            ->where('subject_type', $subjectType)->where('subject_id', $subjectId)->whereIn('status', ['pending', 'waiting'])
            ->update(['status' => 'cancelled', 'updated_at' => now()]);
    }
}

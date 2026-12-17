<?php

namespace AppModules\Crm\Services;

use AppModules\Crm\Support\Options;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** Calls, meetings, emails ... logged on a CRM record; the account sees the activities of all its records. */
class Activities
{
    /** @return array{0: array, 1: array<string, string>} clean values, errors */
    public static function validate(array $in): array
    {
        $errors = [];
        $v = [
            'type' => trim((string) ($in['type'] ?? '')),
            'summary' => trim((string) ($in['summary'] ?? '')),
            'outcome' => trim((string) ($in['outcome'] ?? '')) ?: null,
            'outcome_note' => mb_substr(trim((string) ($in['outcome_note'] ?? '')), 0, 191) ?: null,
            'next_action' => mb_substr(trim((string) ($in['next_action'] ?? '')), 0, 191) ?: null,
            'next_action_date' => null,
            'happened_at' => null,
        ];

        if (!Options::valid('activity_type', $v['type'])) {
            $errors['type'] = 'Choose the activity type.';
        }

        if ($v['summary'] === '') {
            $errors['summary'] = 'Write what was discussed.';
        }

        if ($v['outcome'] !== null && !Options::valid('activity_outcome', $v['outcome'])) {
            $errors['outcome'] = 'Choose an outcome from the list.';
        }

        try {
            $when = Carbon::parse(trim(($in['date'] ?? '') . ' ' . ($in['time'] ?? '')), company()->timezone);
            $v['happened_at'] = $when->copy()->setTimezone(config('app.timezone'));

            if ($when->isAfter(now(company()->timezone)->addMinutes(5)) ) {
                $errors['date'] = 'An activity is logged after it happened: the date cannot be in the future.';
            }
        } catch (\Throwable $e) {
            $errors['date'] = 'Give the date and time.';
        }

        if (!empty($in['next_action_date'])) {
            try {
                $next = Carbon::parse($in['next_action_date'], company()->timezone)->startOfDay();

                if ($next->lt(now(company()->timezone)->startOfDay())) {
                    $errors['next_action_date'] = 'The next follow-up cannot be in the past.';
                }

                $v['next_action_date'] = $next->toDateString();
            } catch (\Throwable $e) {
                $errors['next_action_date'] = 'Give a valid date.';
            }

            if ($v['next_action'] === null) {
                $errors['next_action'] = 'Say what the next action is.';
            }
        } elseif ($v['next_action'] !== null) {
            $errors['next_action_date'] = 'Give the date of the next action.';
        }

        $v['contact_ids'] = array_values(array_filter(array_map('intval', (array) ($in['contact_ids'] ?? []))));

        return [$v, $errors];
    }

    public static function add(string $subjectType, int $subjectId, ?int $clientId, array $values): int
    {
        $values['contact_ids'] = $values['contact_ids'] ? json_encode($values['contact_ids']) : null;

        // an account review held: the next one in 90 days
        if ($clientId && ($values['type'] ?? '') === 'account_review') {
            DB::table('client_details')->where('user_id', $clientId)->update(['next_review_date' => now(company()->timezone)->addDays(Accounts::REVIEW_DAYS)->toDateString(), 'updated_at' => now()]);
        }

        return (int) DB::table('crm_activities')->insertGetId($values + [
            'company_id' => company()->id, 'subject_type' => $subjectType, 'subject_id' => $subjectId, 'client_id' => $clientId,
            'created_by' => user()?->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** The timeline of a record; for an account, every activity of the account. */
    public static function for(string $subjectType, int $subjectId, int $limit = 50): \Illuminate\Support\Collection
    {
        return DB::table('crm_activities as a')->leftJoin('users as u', 'u.id', '=', 'a.created_by')
            ->where('a.company_id', company()->id)->whereNull('a.deleted_at')
            ->when($subjectType === 'account',
                fn ($q) => $q->where(fn ($w) => $w->where('a.client_id', $subjectId)->orWhere(fn ($x) => $x->where('a.subject_type', 'account')->where('a.subject_id', $subjectId))),
                fn ($q) => $q->where('a.subject_type', $subjectType)->where('a.subject_id', $subjectId))
            ->orderByDesc('a.happened_at')->orderByDesc('a.id')->limit($limit)
            ->get(['a.*', 'u.name as by_name']);
    }

    /** The latest activity and the next open action of each account, for the accounts list. */
    public static function lastAndNext(array $clientIds): array
    {
        if (!$clientIds) {
            return [];
        }

        $rows = DB::table('crm_activities')->where('company_id', company()->id)->whereNull('deleted_at')->whereIn('client_id', $clientIds)
            ->groupBy('client_id')
            ->selectRaw('client_id, MAX(happened_at) as last_at, MIN(CASE WHEN next_action_date >= ? THEN next_action_date END) as next_at', [now(company()->timezone)->toDateString()])
            ->get();

        return $rows->keyBy('client_id')->all();
    }

    /** Only the person who logged it (or someone who can edit every account) removes an activity, on the same day. */
    public static function canRemove(object $activity): bool
    {
        return (int) $activity->created_by === (int) user()->id || CrmAccess::accounts('edit') === 'all';
    }
}

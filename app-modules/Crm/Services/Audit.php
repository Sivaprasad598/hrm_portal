<?php

namespace AppModules\Crm\Services;

use Illuminate\Support\Facades\DB;

/** The audit trail: old -> new value of the watched fields of a CRM record, who and when (append only). */
class Audit
{
    /**
     * Compare before / after and write one row per changed field among $watched.
     *
     * @param array|object $before
     * @param array|object $after
     * @return int rows written
     */
    public static function changes(string $subjectType, int $subjectId, $before, $after, array $watched, ?string $note = null): int
    {
        $before = (array) $before;
        $after = (array) $after;
        $rows = [];

        foreach ($watched as $field) {
            if (!array_key_exists($field, $after)) {
                continue;
            }

            $old = self::text($before[$field] ?? null);
            $new = self::text($after[$field]);

            if ($old !== $new) {
                $rows[] = self::row($subjectType, $subjectId, $field, $old, $new, $note);
            }
        }

        if ($rows) {
            DB::table('crm_audits')->insert($rows);
        }

        return count($rows);
    }

    /** One event that is not a field change ("created", "converted", "approved" ...). */
    public static function event(string $subjectType, int $subjectId, string $event, ?string $note = null): void
    {
        DB::table('crm_audits')->insert(self::row($subjectType, $subjectId, $event, null, null, $note));
    }

    public static function history(string $subjectType, int $subjectId, int $limit = 100): \Illuminate\Support\Collection
    {
        return DB::table('crm_audits as a')->leftJoin('users as u', 'u.id', '=', 'a.user_id')
            ->where('a.company_id', company()->id)->where('a.subject_type', $subjectType)->where('a.subject_id', $subjectId)
            ->orderByDesc('a.id')->limit($limit)->get(['a.*', 'u.name as user_name']);
    }

    protected static function row(string $subjectType, int $subjectId, string $field, ?string $old, ?string $new, ?string $note): array
    {
        return [
            'company_id' => company()->id, 'subject_type' => $subjectType, 'subject_id' => $subjectId, 'field' => $field,
            'old_value' => $old, 'new_value' => $new, 'note' => $note ? mb_substr($note, 0, 255) : null,
            'user_id' => user()?->id, 'created_at' => now(),
        ];
    }

    protected static function text($value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        if (is_float($value) || (is_string($value) && is_numeric($value) && str_contains($value, '.'))) {
            return rtrim(rtrim(number_format((float) $value, 4, '.', ''), '0'), '.');
        }

        return is_scalar($value) ? (string) $value : json_encode($value);
    }
}

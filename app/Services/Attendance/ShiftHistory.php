<?php

namespace App\Services\Attendance;

use App\Models\EmployeeShift;
use App\Support\SchemaCache;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What keeps the past as it was:
 *
 *   versions   editing a shift's name, times or working days counts from today; the days before keep
 *              what the shift was then (employee_shift_versions, read by ShiftResolver)
 *   log        every change of somebody's shift: which days, from what to what, who and why
 *              (shift_change_logs)
 *
 * The pay rules on a shift (late minutes, least hours) are not versioned: they are settings that count
 * for the whole open period, as before.
 */
class ShiftHistory
{
    /** What a version keeps of a shift. */
    public const FIELDS = ['shift_name', 'shift_short_code', 'color', 'shift_type', 'office_start_time', 'office_end_time', 'halfday_mark_time',
        'office_open_days', 'flexible_total_hours', 'flexible_half_day_hours'];

    protected const TIMES = ['office_start_time', 'office_end_time', 'halfday_mark_time'];

    /** Changes to a colour or a code alone do not make a version. */
    protected const COUNTS = ['shift_name', 'shift_type', 'office_start_time', 'office_end_time', 'halfday_mark_time', 'office_open_days', 'flexible_total_hours', 'flexible_half_day_hours'];

    /** A shift was edited (EmployeeShift "updated"): keep how it was until yesterday. */
    public static function shiftEdited(EmployeeShift $shift): void
    {
        $was = $now = [];

        foreach (self::FIELDS as $field) {
            $was[$field] = self::plain($field, $shift->getRawOriginal($field));
            $now[$field] = self::plain($field, $shift->getAttributes()[$field] ?? null);
        }

        if (!array_filter(self::COUNTS, fn ($f) => $was[$f] !== $now[$f])) {
            return;
        }

        // edited twice on one day: the first edit has what counted until yesterday
        DB::table('employee_shift_versions')->insertOrIgnore(['company_id' => $shift->company_id, 'employee_shift_id' => $shift->id,
            'valid_to' => self::today()->subDay()->toDateString(), 'data' => json_encode($was), 'changed_by' => user()?->id, 'created_at' => now()]);

        ShiftResolver::reset();
    }

    /** One way of writing a value, so 09:30:00 and a full date with that time are the same. */
    protected static function plain(string $field, $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (in_array($field, self::TIMES, true)) {
            return Carbon::parse($value)->format('H:i:s');
        }

        if ($field === 'office_open_days') {
            $days = array_map('intval', json_decode((string) $value, true) ?: []);
            sort($days);

            return json_encode(array_map('strval', $days));
        }

        return is_numeric($value) ? (string) (float) $value : (string) $value;
    }

    /** Every version by shift, oldest first (for ShiftResolver). @return array<int, array<int, object>> */
    public static function versions(): array
    {
        if (!SchemaCache::hasTable('employee_shift_versions')) {
            return [];
        }

        $out = [];

        foreach (DB::table('employee_shift_versions')->orderBy('valid_to')->get(['id', 'employee_shift_id', 'valid_to', 'data']) as $v) {
            $out[(int) $v->employee_shift_id][] = (object) ['id' => (int) $v->id, 'valid_to' => substr((string) $v->valid_to, 0, 10), 'data' => json_decode($v->data, true) ?: []];
        }

        return $out;
    }

    /**
     * Log a change of somebody's shift. Days changed one after another in the same go become one line.
     *
     * @param ?string $to null: from $from on
     */
    public static function log(int $userId, string $from, ?string $to, ?int $oldShiftId, ?int $newShiftId, string $kind, ?int $by = null, ?string $note = null, ?int $requestId = null, array $replaced = []): void
    {
        if ($oldShiftId === $newShiftId || !SchemaCache::hasTable('shift_change_logs')) {
            return;
        }

        if ($to !== null && !$requestId) {
            $last = DB::table('shift_change_logs')->where('user_id', $userId)->orderByDesc('id')->first();

            if ($last && $last->kind === $kind && (int) $last->changed_by === (int) $by && $last->date_to === Carbon::parse($from)->subDay()->toDateString()
                && (int) $last->new_shift_id === (int) $newShiftId && (int) $last->old_shift_id === (int) $oldShiftId && Carbon::parse($last->created_at)->gt(now()->subMinutes(5))) {
                DB::table('shift_change_logs')->where('id', $last->id)->update(['date_to' => $to]);

                return;
            }
        }

        $names = DB::table('employee_shifts')->whereIn('id', array_filter([$oldShiftId, $newShiftId]))->pluck('shift_name', 'id');

        DB::table('shift_change_logs')->insert(['company_id' => DB::table('users')->where('id', $userId)->value('company_id'), 'user_id' => $userId, 'date_from' => $from, 'date_to' => $to,
            'old_shift_id' => $oldShiftId, 'old_shift' => $names[$oldShiftId] ?? null, 'new_shift_id' => $newShiftId, 'new_shift' => $names[$newShiftId] ?? null,
            'kind' => $kind, 'shift_request_id' => $requestId, 'changed_by' => $by, 'note' => $note !== null && $note !== '' ? mb_substr($note, 0, 500) : null,
            'replaced' => $replaced ? json_encode($replaced) : null, 'created_at' => now()]);
    }

    /** The shift a day has when nobody rostered it by hand: the assignment, else the company default. */
    public static function usualShiftId(int $userId, string $date): ?int
    {
        $id = app(ShiftAssignments::class)->current($userId, $date)?->employee_shift_id
            ?? DB::table('attendance_settings')->where('company_id', DB::table('users')->where('id', $userId)->value('company_id'))->value('default_employee_shift');

        return $id ? (int) $id : null;
    }

    public static function today(): Carbon
    {
        return now(company()?->timezone ?: (DB::table('companies')->value('timezone') ?: 'Asia/Kolkata'))->startOfDay();
    }
}

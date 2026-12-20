<?php

namespace App\Services\Attendance;

use Carbon\Carbon;

/** An employee's shift on a day, as the screens show it (dashboard, My Attendance, My Shifts). */
class ShiftView
{
    /** @return array{name: string, code: string, hours: ?string, off: bool, color: string, id: int}|null */
    public static function day(int $userId, string $date): ?array
    {
        $shift = ShiftResolver::shared((int) (company()?->id) ?: null)->shiftOn($userId, $date);

        if (!$shift) {
            return null;
        }

        return ['id' => (int) $shift->id, 'name' => $shift->shift_name, 'code' => $shift->shift_short_code ?: mb_strtoupper(mb_substr($shift->shift_name, 0, 2)),
            'hours' => self::hours($shift), 'off' => !ShiftResolver::worksOn($shift, $date), 'color' => $shift->color ?: '#98a2b3'];
    }

    /** "09:30 am – 06:30 pm", in the company's time format; a flexible shift by its length. */
    public static function hours(?object $shift): ?string
    {
        if (!$shift || ShiftResolver::isDayOff($shift)) {
            return null;
        }

        if (($shift->shift_type ?? '') === 'flexible') {
            return rtrim(rtrim(number_format((float) $shift->flexible_total_hours, 1), '0'), '.') . ' h';
        }

        $format = company()?->time_format ?: 'h:i a';

        return $shift->office_start_time ? Carbon::parse($shift->office_start_time)->format($format) . ' – ' . Carbon::parse($shift->office_end_time)->format($format) : null;
    }
}

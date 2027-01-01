<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** "Source" in the leave list: the attendance sheet a leave came in with, or applied in the portal. */
class LeaveSource
{
    /** @var array<int, ?string> upload id => file name */
    protected static array $files = [];

    public static function cell(?int $importId, ?int $leaveId = null): string
    {
        if (!$importId) {
            return '<span class="ms-muted">' . e(__('Applied here')) . '</span>';
        }

        if (!array_key_exists($importId, self::$files)) {
            self::$files[$importId] = DB::table('attendance_imports')->where('id', $importId)->value('file_name');
        }

        $label = '<i class="fa fa-file-excel text-success mr-1"></i>' . e(__('Excel upload (by system)'));
        $file = (string) self::$files[$importId];

        // an L of the sheet that HR covered with overtime (OtCover)
        if ($hours = $leaveId ? \App\Services\Payroll\OtCover::ofLeaves([$leaveId])[$leaveId] ?? null : null) {
            $label .= '<div class="f-11 text-success">' . e(__('Covered by OT (:v1 h)', ['v1' => \App\Services\Payroll\OtBank::fmt($hours)])) . '</div>';
        }

        // the upload opens for those who may see the upload log (Super Admin and Admin, 2027-01-02)
        if (\App\Http\Controllers\AttendanceImportController::seesHistory()) {
            return '<a href="' . e(route('attendance-import.show', $importId)) . '" class="openRightModal text-darkest-grey" title="' . e($file) . '">' . $label . '</a>'
                . ($file !== '' ? '<div class="f-11 text-lightest text-truncate" style="max-width: 170px">' . e($file) . '</div>' : '');
        }

        return '<span>' . $label . '</span>';
    }
}

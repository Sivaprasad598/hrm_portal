<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Branch attendance fixes for the December 2026 register upload (2026-12-31).
 *
 *  - branch_attendance_profiles.probation_sick_days: Sick leave a person in probation may take in a pay month
 *    (0.5 = a half day only); set to 0.5 for every branch, changeable in Settings > Branch Attendance.
 *  - Mumbai: only the 2nd and 4th Saturday off (plus every Sunday), as the December register shows.
 *  - the branch rules start on 21 Nov 2026, the first day of the "December - 2026" pay period (21 Nov - 20 Dec).
 *  - joining dates saved day/month swapped by the 22 Dec bulk import: ACPL0726 and ACPL0727 joined on 1 Dec 2026,
 *    ACPL0728 on 4 Dec 2026. Each is changed only while it still holds the wrong date.
 *
 * Safe to run again: each step checks first.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('branch_attendance_profiles')) {
            if (!Schema::hasColumn('branch_attendance_profiles', 'probation_sick_days')) {
                Schema::table('branch_attendance_profiles', fn (Blueprint $t) => $t->decimal('probation_sick_days', 3, 1)->nullable()->after('radius'));
                DB::table('branch_attendance_profiles')->update(['probation_sick_days' => 0.5]);
            }

            DB::table('branch_attendance_profiles')->where('effective_from', '2026-12-01')->update(['effective_from' => '2026-11-21']);

            $mumbai = DB::table('branches')->whereRaw('lower(trim(branch_name)) = ?', ['mumbai'])->pluck('id');
            foreach (DB::table('branch_attendance_profiles')->whereIn('branch_id', $mumbai)->get(['id', 'week_offs']) as $p) {
                $rule = json_decode((string) $p->week_offs, true);

                if ($rule === ['6' => 'all', '7' => 'all']) {   // still the first setting: change it, never a later HR choice
                    DB::table('branch_attendance_profiles')->where('id', $p->id)->update(['week_offs' => json_encode(['6' => [2, 4], '7' => 'all']), 'updated_at' => now()]);
                }
            }

            \App\Services\Attendance\BranchCalendar::reset();
        }

        foreach ([['ACPL0726', '2026-01-12', '2026-12-01'], ['ACPL0727', '2026-01-12', '2026-12-01'], ['ACPL0728', '2026-04-12', '2026-12-04']] as [$code, $wrong, $right]) {
            DB::table('employee_details')->where('employee_id', $code)->whereDate('joining_date', $wrong)
                ->update(['joining_date' => DB::raw("concat('" . $right . " ', time(joining_date))")]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('branch_attendance_profiles', 'probation_sick_days')) {
            Schema::table('branch_attendance_profiles', fn (Blueprint $t) => $t->dropColumn('probation_sick_days'));
        }
    }
};

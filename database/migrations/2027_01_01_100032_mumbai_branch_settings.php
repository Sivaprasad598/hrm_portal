<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mumbai branch settings (2027-01-01), as the Mumbai December register shows them.
 *
 * Already set by migrations 100028 / 100030: week offs 2nd + 4th Saturday and every Sunday, rules from
 * 21 Nov 2026, Sick leave in probation 0.5 day a month. This one adds:
 *  - branch office = the Mumbai (Thane) office in Settings > Business Address, so clock-in location and distance
 *    are measured from Mumbai, not Visakhapatnam;
 *  - default shift = General Shift (09:30 - 18:30), the shift all Mumbai staff are on;
 *  - Mumbai staff whose own office is still the Visakhapatnam (default) address get the Mumbai office.
 * Clock-in photo / location / distance stay as Attendance Settings (empty = company rules).
 *
 * Each value is set only while it is still empty (or still the default office), so a later HR choice is kept
 * and a second run changes nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('branch_attendance_profiles')) {
            return;
        }

        foreach (DB::table('branches')->whereRaw('lower(trim(branch_name)) = ?', ['mumbai'])->get(['id', 'company_id']) as $b) {
            $office = DB::table('company_addresses')->where('company_id', $b->company_id)
                ->where(fn ($q) => $q->whereRaw('lower(trim(location)) = ?', ['mumbai'])->orWhere('address', 'like', '%Maharashtra%'))
                ->orderBy('id')->value('id');
            $shift = DB::table('employee_shifts')->where('company_id', $b->company_id)->where('shift_name', 'General Shift')->value('id');
            $profile = DB::table('branch_attendance_profiles')->where('branch_id', $b->id)->first();

            if ($profile) {
                $set = array_filter([
                    'company_address_id' => !$profile->company_address_id && $office ? $office : null,
                    'default_shift_id' => !$profile->default_shift_id && $shift ? $shift : null,
                ]);

                if ($set) {
                    DB::table('branch_attendance_profiles')->where('id', $profile->id)->update($set + ['updated_at' => now()]);
                }
            }

            $default = DB::table('company_addresses')->where('company_id', $b->company_id)->where('is_default', 1)->value('id');

            if ($office && $default && $office !== $default) {
                DB::table('employee_details')->where('branch_id', $b->id)
                    ->where(fn ($q) => $q->whereNull('company_address_id')->orWhere('company_address_id', $default))
                    ->update(['company_address_id' => $office]);
            }
        }

        \App\Services\Attendance\BranchCalendar::reset();
    }

    public function down(): void
    {
        // settings stay; HR changes them in Settings > Branch Attendance
    }
};

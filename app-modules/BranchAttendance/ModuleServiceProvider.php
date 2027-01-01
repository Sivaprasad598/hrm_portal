<?php

namespace AppModules\BranchAttendance;

use App\Models\EmployeeDetails;
use App\Models\Holiday;
use App\Services\Attendance\BranchCalendar;
use App\Services\Attendance\ShiftResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

/**
 * Branch-wise attendance (2026-12-31): Settings > Branch Attendance (each branch's default shift and week offs
 * from a date), holidays for some branches only, and a branch history per employee so a transfer uses the old
 * branch's rules before and the new one's after. The rules themselves are read by BranchCalendar / ShiftResolver.
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__ . '/routes.php');
        $this->loadViewsFrom(__DIR__ . '/views/branchattendance', 'branchattendance');

        // the holiday form's Branches field (branchattendance::holiday-branches): none ticked = every branch
        Holiday::saving(function (Holiday $holiday) {
            if (!BranchCalendar::holidaysHaveBranches() || !request()->has('branch_form')) {
                return;
            }

            $ids = DB::table('branches')->whereIn('id', array_map('intval', (array) request('branch_ids', [])))->pluck('id')->map(fn ($id) => (string) $id)->values()->all();
            $holiday->branch_id_json = $ids ? json_encode($ids) : null;
        });

        // a change of branch: the new branch's rules from today, the old one's before
        EmployeeDetails::saved(function (EmployeeDetails $e) {
            if (!BranchCalendar::ready() || !$e->user_id || ($e->wasRecentlyCreated ? !$e->branch_id : !$e->wasChanged('branch_id'))) {
                return;
            }

            rescue(function () use ($e) {
                $old = $e->getOriginal('branch_id');

                if (!$e->wasRecentlyCreated && $old && !DB::table('employee_branch_history')->where('user_id', $e->user_id)->exists()) {
                    DB::table('employee_branch_history')->insert(['user_id' => $e->user_id, 'branch_id' => $old, 'from_date' => '2000-01-01', 'created_at' => now(), 'updated_at' => now()]);
                }

                $from = $e->wasRecentlyCreated ? '2000-01-01' : now(company()?->timezone ?: 'Asia/Kolkata')->toDateString();
                DB::table('employee_branch_history')->updateOrInsert(['user_id' => $e->user_id, 'from_date' => $from],
                    ['branch_id' => $e->branch_id, 'added_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);

                ShiftResolver::reset();
            });
        });
    }
}

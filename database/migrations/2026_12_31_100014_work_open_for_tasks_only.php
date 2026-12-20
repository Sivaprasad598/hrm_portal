<?php

use App\Services\Access\ComingSoon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Asked for 2026-12-20: Work is open for its task pages only (Tasks, Task Board, Timesheet, Weekly Timesheets -
 * the timer in a task uses the timesheets); its other pages are Coming soon. My Work in My Space stays open.
 * Safe to run more than once; only menus are touched.
 */
return new class extends Migration {

    private const OPEN = ['work', 'tasks-index', 'taskboards', 'timelogs-index', 'weekly-timesheets'];

    public function up(): void
    {
        $this->mark(true);
    }

    public function down(): void
    {
        $this->mark(false);
    }

    private function mark(bool $soon): void
    {
        if (!Schema::hasTable('sidebar_menus') || !Schema::hasColumn('sidebar_menus', 'coming_soon')) {
            return;
        }

        ComingSoon::markWith('work', $soon);
        DB::table('sidebar_menus')->whereIn('slug', self::OPEN)->update(['coming_soon' => 0, 'updated_at' => now()]);

        ComingSoon::forget();
        \App\Models\User::forgetAllMenuCaches();
    }

};

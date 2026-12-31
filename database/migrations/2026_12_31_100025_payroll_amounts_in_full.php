<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Payslip amounts in full, to the paisa (asked 2026-12-30): PF, ESI, LTA and the net pay are no
 * longer rounded (ESI was rounded up to the next rupee, PF and the net to the nearest rupee).
 * The round_net setting goes off, on every row and as the default for new rows, so the payroll
 * run, the Letter Generator payslip, settlements and returns all show exact figures.
 * Payslips already saved keep their figures. Safe to run again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('payroll_calculations') || !Schema::hasColumn('payroll_calculations', 'round_net')) {
            return;
        }

        DB::table('payroll_calculations')->where('round_net', '<>', 0)->update(['round_net' => 0]);

        rescue(fn () => DB::statement('ALTER TABLE payroll_calculations ALTER round_net SET DEFAULT 0'), null, false);
    }

    public function down(): void
    {
        // Not undone: turning rupee rounding back on is a payroll decision, not a rollback.
    }
};

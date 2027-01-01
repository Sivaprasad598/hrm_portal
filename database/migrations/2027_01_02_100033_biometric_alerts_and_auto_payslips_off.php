<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Settings -> Biometric Settings, as asked on 2027-01-02:
 *  - "Tell employees about their own exceptions" off: no absent / missing-exit / short-hours alerts to employees
 *    for now (branches without devices were told "absent" every day). HR and admins keep the daily summary.
 *  - "Generate draft payslips when a pay cycle ends" off: HR checks attendance and generates payslips on Payroll Run.
 * Both can be ticked again on that page. Runs once (the migrations table); a second run would only switch them off again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('iapp_settings')) {
            return;
        }

        $off = [];

        foreach (['notify_employees', 'auto_generate_payslips'] as $column) {
            if (Schema::hasColumn('iapp_settings', $column)) {
                $off[$column] = 0;
            }
        }

        if ($off) {
            DB::table('iapp_settings')->update($off + ['updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // left as they are: switched back on in Settings -> Biometric Settings
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where a payslip's days came from, and how they split (printed on the payslip):
 *  - days_source: 'system' (ERP attendance) | 'import' (an uploaded sheet) | NULL (issued before this, or by hand)
 *  - day_breakdown: system - worked, paid leave, week offs, holidays, absent / LOP; import - days, present, LOP as uploaded.
 * Idempotent.
 */
return new class extends Migration {

    public function up(): void
    {
        Schema::table('payslips', function (Blueprint $table) {
            if (!Schema::hasColumn('payslips', 'days_source')) {
                $table->string('days_source', 10)->nullable();
            }
            if (!Schema::hasColumn('payslips', 'day_breakdown')) {
                $table->text('day_breakdown')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('payslips', function (Blueprint $table) {
            foreach (['days_source', 'day_breakdown'] as $column) {
                if (Schema::hasColumn('payslips', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }

};

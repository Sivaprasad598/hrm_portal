<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An "L" day of the attendance sheet covered by overtime (Attendance Import): the OT hours it uses
 * point at its leave, so they are held from the day it is saved. Safe to run more than once.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ot_ledger') && !Schema::hasColumn('ot_ledger', 'leave_id')) {
            Schema::table('ot_ledger', function (Blueprint $table) {
                $table->unsignedBigInteger('leave_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ot_ledger') && Schema::hasColumn('ot_ledger', 'leave_id')) {
            Schema::table('ot_ledger', function (Blueprint $table) {
                $table->dropColumn('leave_id');
            });
        }
    }
};

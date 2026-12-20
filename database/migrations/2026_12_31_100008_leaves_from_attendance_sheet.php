<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Leave that came in with an attendance sheet (Attendance Import, Arowana format) points at the
 * upload it came from, so the leave list can say "Excel upload". Safe to run more than once.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('leaves') && !Schema::hasColumn('leaves', 'attendance_import_id')) {
            Schema::table('leaves', function (Blueprint $table) {
                $table->unsignedBigInteger('attendance_import_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('leaves') && Schema::hasColumn('leaves', 'attendance_import_id')) {
            Schema::table('leaves', function (Blueprint $table) {
                $table->dropColumn('attendance_import_id');
            });
        }
    }
};

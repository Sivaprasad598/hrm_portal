<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Attendance Import and Payroll Import keep the sheet that was uploaded, so it can be
 * downloaded again from the upload history (App\Services\Imports\UploadedSheets).
 * Idempotent: a column already there is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['attendance_imports', 'payroll_imports'] as $table) {
            if (Schema::hasTable($table) && !Schema::hasColumn($table, 'stored_file')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->string('stored_file', 255)->nullable()->after('file_name');
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['attendance_imports', 'payroll_imports'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'stored_file')) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn('stored_file'));
            }
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Branch-wise attendance, phase 2 (2026-12-31): which branches an HR person looks after.
 *
 * No rows for a person = every branch (today one HR team covers all). Rows = only those branches in the
 * employee, attendance, leave and regularisation lists, and only those people's leaves to approve.
 * Set in Settings > Branch Attendance > HR branch access.
 *
 * Safe to run again: it checks first.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hr_branch_access')) {
            Schema::create('hr_branch_access', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('user_id')->index();
                $t->unsignedBigInteger('branch_id');
                $t->unsignedInteger('added_by')->nullable();
                $t->timestamps();
                $t->unique(['user_id', 'branch_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_branch_access');
    }
};

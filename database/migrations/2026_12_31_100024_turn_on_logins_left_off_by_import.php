<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Turn sign-in on for the employees the Excel master import left with login off (asked 2026-12-30).
 * The first load (2026-10-18) created people without an email with login off; the re-import
 * (2026-11-25..28) filled in their email but never turned login on, so they saw "Login has been
 * disabled by your administrator".
 *
 * Only these Employee IDs, and only while the person is still active, still has login off and has
 * an email. Nobody who has left, nobody without an email, and no duplicate record is touched.
 * Safe to run again: a second run finds nothing to change.
 */
return new class extends Migration
{
    private const EMPLOYEE_IDS = [
        'ACPL0011', 'ACPL0022', 'ACPL0024', 'ACPL0029', 'ACPL0034', 'ACPL0037', 'ACPL0041', 'ACPL0064',
        'ACPL0083', 'ACPL0084', 'ACPL0092', 'ACPL0110', 'ACPL0123', 'ACPL0128', 'ACPL0136', 'ACPL0142',
        'ACPL0143', 'ACPL0146', 'ACPL0179', 'ACPL0205', 'ACPL0208', 'ACPL0268', 'ACPL0292', 'ACPL0333',
        'ACPL0374', 'ACPL0377', 'ACPL0387', 'ACPL0401', 'ACPL0402', 'ACPL0409', 'ACPL0419', 'ACPL0437',
        'ACPL0442', 'ACPL0561', 'ACPL0563', 'ACPL0654', 'ACPL0655', 'ACPL0657', 'ACPL0670',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('users') || !Schema::hasTable('employee_details') || !Schema::hasColumn('users', 'login')) {
            return;
        }

        $userIds = DB::table('employee_details')->whereIn('employee_id', self::EMPLOYEE_IDS)->pluck('user_id');

        DB::table('users')
            ->whereIn('id', $userIds)
            ->where('status', 'active')
            ->where('login', 'disable')
            ->whereNotNull('email')
            ->where('email', '<>', '')
            ->update(['login' => 'enable', 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Not undone: turning these logins off again would lock the people out a second time.
    }
};

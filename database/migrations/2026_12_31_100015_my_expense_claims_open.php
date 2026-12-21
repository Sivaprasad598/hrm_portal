<?php

use App\Services\Access\ComingSoon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * My Space -> My Expense Claims is open (asked for 2026-12-20): Expenses is open, and claims are part of it.
 * Safe to run more than once; only the menu mark changes.
 */
return new class extends Migration {

    public function up(): void
    {
        $this->mark(0);
    }

    public function down(): void
    {
        $this->mark(1);
    }

    private function mark(int $soon): void
    {
        if (!Schema::hasTable('sidebar_menus') || !Schema::hasColumn('sidebar_menus', 'coming_soon')) {
            return;
        }

        DB::table('sidebar_menus')->where('slug', 'my-expense-claims')->update(['coming_soon' => $soon, 'updated_at' => now()]);
        ComingSoon::forget();
        \App\Models\User::forgetAllMenuCaches();
    }

};

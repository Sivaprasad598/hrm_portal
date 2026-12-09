<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Work, Finance and Clients opened to everyone again (asked for 2026-12-08): the "Coming soon" mark set by
 * 2026_11_23_100016_work_finance_clients_coming_soon comes off their top-level menus. Who sees them is
 * still decided by each role's Menu Access and permissions. Safe to run more than once; down() marks
 * them Coming soon again.
 */
return new class extends Migration {

    private const SLUGS = ['work', 'finance', 'clients-index'];

    public function up(): void
    {
        $this->mark(false);
    }

    public function down(): void
    {
        $this->mark(true);
    }

    private function mark(bool $soon): void
    {
        if (!Schema::hasTable('sidebar_menus') || !Schema::hasColumn('sidebar_menus', 'coming_soon')) {
            return;
        }

        DB::table('sidebar_menus')->whereNull('parent_id')->whereIn('slug', self::SLUGS)
            ->update(['coming_soon' => $soon, 'updated_at' => now()]);

        if (class_exists(\App\Services\Access\ComingSoon::class)) {
            \App\Services\Access\ComingSoon::forget();
        }

        if (method_exists(\App\Models\User::class, 'forgetAllMenuCaches')) {
            \App\Models\User::forgetAllMenuCaches();
        }
    }

};

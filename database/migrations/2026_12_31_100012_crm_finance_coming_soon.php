<?php

use App\Services\Access\ComingSoon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CRM (Sales, Leads, Clients) and Finance are marked Coming soon for everyone (asked for 2026-12-20): the menus stay
 * with a "Soon" tag, the pages show the Coming soon page to everybody but the Super Admin. Their entries in My Space and
 * Reports go with them (ComingSoon::WITH). Settings -> Menu Access -> Modules opens them again one at a time.
 * Safe to run more than once; no data is touched.
 */
return new class extends Migration {

    private const SLUGS = ['sales', 'leads', 'clients-index', 'finance'];

    public function up(): void
    {
        $this->mark(true);
    }

    public function down(): void
    {
        $this->mark(false);
    }

    private function mark(bool $soon): void
    {
        if (!Schema::hasTable('sidebar_menus') || !Schema::hasColumn('sidebar_menus', 'coming_soon')) {
            return;
        }

        DB::table('sidebar_menus')->whereNull('parent_id')->whereIn('slug', self::SLUGS)->update(['coming_soon' => $soon, 'updated_at' => now()]);

        foreach (self::SLUGS as $slug) {
            ComingSoon::markWith($slug, $soon);
        }

        ComingSoon::forget();
        \App\Models\User::forgetAllMenuCaches();
    }

};

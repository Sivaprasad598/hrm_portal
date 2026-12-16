<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menu Access -> Give Access: a menu can be marked Coming soon for one role (App\Services\Access\ComingSoon).
 * sidebar_menus.coming_soon stays what it was: Coming soon for everyone (the Modules tab). Safe to run again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('role_menus') && !Schema::hasColumn('role_menus', 'coming_soon')) {
            Schema::table('role_menus', fn (Blueprint $t) => $t->boolean('coming_soon')->default(false)->index());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('role_menus', 'coming_soon')) {
            Schema::table('role_menus', fn (Blueprint $t) => $t->dropColumn('coming_soon'));
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Telugu next to English: the top-bar switch (app-modules/Language) and Profile settings list the enabled languages.
 * Texts: resources/lang/te (missing ones fall back to English). Safe to run again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('language_settings')) {
            return;
        }

        $row = ['language_name' => 'Telugu', 'status' => 'enabled', 'updated_at' => now()];

        if (Schema::hasColumn('language_settings', 'flag_code')) {
            $row['flag_code'] = 'in';
        }

        if (DB::table('language_settings')->where('language_code', 'te')->exists()) {
            DB::table('language_settings')->where('language_code', 'te')->update($row);
        } else {
            DB::table('language_settings')->insert($row + ['language_code' => 'te', 'created_at' => now()]);
        }

        // English must stay on: it is the language every text falls back to
        DB::table('language_settings')->where('language_code', 'en')->update(['status' => 'enabled']);
    }

    public function down(): void
    {
        if (Schema::hasTable('language_settings')) {
            DB::table('language_settings')->where('language_code', 'te')->update(['status' => 'disabled']);
            DB::table('users')->where('locale', 'te')->update(['locale' => 'en']);
        }
    }
};

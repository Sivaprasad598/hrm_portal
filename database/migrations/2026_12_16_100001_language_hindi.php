<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Hindi next to English and Telugu: the top-bar switch (app-modules/Language) and Profile settings list the enabled languages.
 * Texts: resources/lang/hi and resources/lang/hi.json (missing ones fall back to English). Safe to run again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('language_settings')) {
            return;
        }

        $row = ['language_name' => 'Hindi', 'status' => 'enabled', 'updated_at' => now()];

        if (Schema::hasColumn('language_settings', 'flag_code')) {
            $row['flag_code'] = 'in';
        }

        if (DB::table('language_settings')->where('language_code', 'hi')->exists()) {
            DB::table('language_settings')->where('language_code', 'hi')->update($row);
        } else {
            DB::table('language_settings')->insert($row + ['language_code' => 'hi', 'created_at' => now()]);
        }

        DB::table('language_settings')->where('language_code', 'en')->update(['status' => 'enabled']);
        \Illuminate\Support\Facades\Cache::forget('language-switch-enabled');
    }

    public function down(): void
    {
        if (Schema::hasTable('language_settings')) {
            DB::table('language_settings')->where('language_code', 'hi')->update(['status' => 'disabled']);
            DB::table('users')->where('locale', 'hi')->update(['locale' => 'en']);
            \Illuminate\Support\Facades\Cache::forget('language-switch-enabled');
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Clear all asset data (asked for 2026-12-31, local and server): assets, their history, Asset Logs,
 * assignments, reminders, renewals and services. Asset types (settings) stay. Uploaded asset files
 * are not touched.
 *
 * Every table is first copied to backup_20261231_<table> in the same database, so the data can be
 * put back (INSERT INTO <table> SELECT * FROM backup_20261231_<table>, assets first). The copy is
 * made once: a second run neither overwrites the backup nor deletes anything new
 * (it stops when the backup of `assets` already exists). Drop the backup tables when no longer needed.
 */
return new class extends Migration
{
    /** Children first, `assets` last (the others point at it). */
    private const TABLES = ['asset_logs', 'asset_services', 'asset_renewals', 'asset_reminders', 'asset_assignments', 'asset_histories', 'assets'];

    private const PREFIX = 'backup_20261231_';

    public function up(): void
    {
        if (!Schema::hasTable('assets') || Schema::hasTable(self::PREFIX . 'assets')) {
            return;   // nothing to clear, or already done once
        }

        $tables = array_values(array_filter(self::TABLES, fn ($t) => Schema::hasTable($t)));

        // 1. Backup copies (assets last, so its backup marks the whole copy as finished)
        foreach ($tables as $table) {
            $backup = self::PREFIX . $table;

            // Left over from a run that stopped half-way (the assets backup is missing): copy again
            DB::statement("DROP TABLE IF EXISTS `{$backup}`");
            DB::statement("CREATE TABLE `{$backup}` LIKE `{$table}`");
            DB::statement("INSERT INTO `{$backup}` SELECT * FROM `{$table}`");
        }

        // 2. Delete, children first; small tables, so plain deletes in one transaction
        DB::transaction(function () use ($tables) {
            foreach ($tables as $table) {
                DB::table($table)->delete();
            }
        });

        // 3. Ids start again from 1 (asset codes restart at AST-0001)
        foreach ($tables as $table) {
            DB::statement("ALTER TABLE `{$table}` AUTO_INCREMENT = 1");
        }
    }

    public function down(): void
    {
        // Data deletion is not undone automatically; restore from the backup_20261231_ tables by hand.
    }
};

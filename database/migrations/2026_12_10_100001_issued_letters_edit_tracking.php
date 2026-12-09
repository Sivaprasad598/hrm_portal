<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Issued letters can be corrected after they are generated (Issued Letters & Payslips -> Edit): who changed a letter
 * last and when, shown beside it. Safe to run more than once.
 */
return new class extends Migration {

    public function up(): void
    {
        foreach (['offer_letters', 'relieving_letters'] as $table) {
            if (Schema::hasTable($table) && !Schema::hasColumn($table, 'edited_at')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->unsignedInteger('edited_by')->nullable();
                    $t->timestamp('edited_at')->nullable();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['offer_letters', 'relieving_letters'] as $table) {
            if (Schema::hasColumn($table, 'edited_at')) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn(['edited_by', 'edited_at']));
            }
        }
    }
};

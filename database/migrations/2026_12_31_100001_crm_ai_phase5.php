<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** CRM AI phase 5: the last reading of a tender's documents (eligibility, documents to submit, key dates). */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('crm_tenders') && !Schema::hasColumn('crm_tenders', 'ai_reading')) {
            Schema::table('crm_tenders', function (Blueprint $t) {
                $t->longText('ai_reading')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('crm_tenders', 'ai_reading')) {
            Schema::table('crm_tenders', fn (Blueprint $t) => $t->dropColumn('ai_reading'));
        }
    }
};

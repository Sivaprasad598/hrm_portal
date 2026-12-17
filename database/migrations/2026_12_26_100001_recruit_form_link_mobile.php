<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The mobile number of the person a form link is for, so the link can also go on WhatsApp. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('recruit_form_links') && !Schema::hasColumn('recruit_form_links', 'mobile')) {
            Schema::table('recruit_form_links', fn (Blueprint $t) => $t->string('mobile', 30)->nullable()->after('email'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('recruit_form_links', 'mobile')) {
            Schema::table('recruit_form_links', fn (Blueprint $t) => $t->dropColumn('mobile'));
        }
    }
};

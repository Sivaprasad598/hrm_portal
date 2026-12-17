<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What the client answered on WhatsApp about a meeting: confirmed, change (another time) or call. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('crm_meetings') && !Schema::hasColumn('crm_meetings', 'client_reply')) {
            Schema::table('crm_meetings', function (Blueprint $t) {
                $t->string('client_reply', 12)->nullable()->after('status');
                $t->timestamp('client_replied_at')->nullable()->after('client_reply');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('crm_meetings', 'client_reply')) {
            Schema::table('crm_meetings', fn (Blueprint $t) => $t->dropColumn(['client_reply', 'client_replied_at']));
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Calendar sync with Microsoft 365 (2026-12-17): the Outlook events made for a CRM meeting, and the Outlook meetings already logged. */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('crm_meetings') && !Schema::hasColumn('crm_meetings', 'cal_events')) {
            Schema::table('crm_meetings', function (Blueprint $t) {
                $t->text('cal_events')->nullable();          // {"user id": "Outlook event id"}
                $t->dateTime('cal_synced_at')->nullable();
            });
        }
        if (!Schema::hasTable('crm_calendar_seen')) {
            Schema::create('crm_calendar_seen', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id');
                $t->unsignedInteger('user_id');
                $t->string('event_id', 191);
                $t->unsignedBigInteger('activity_id')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->unique(['user_id', 'event_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_calendar_seen');
        if (Schema::hasColumn('crm_meetings', 'cal_events')) {
            Schema::table('crm_meetings', fn (Blueprint $t) => $t->dropColumn(['cal_events', 'cal_synced_at']));
        }
    }
};

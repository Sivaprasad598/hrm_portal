<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Work -> Schedule & Map -> Alerts (app-modules/WorkSchedule): per person and alert, when they marked it as seen and
 * when it went to their bell, so an alert is sent once and a seen one stays hidden until it changes (its key changes).
 * Idempotent; down() drops it.
 */
return new class extends Migration {

    public function up(): void
    {
        if (!Schema::hasTable('tracker_alert_states')) {
            Schema::create('tracker_alert_states', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('company_id')->index();
                $table->unsignedInteger('user_id');
                $table->string('alert_key', 120);
                $table->timestamp('seen_at')->nullable();
                $table->timestamp('notified_at')->nullable();
                $table->timestamps();
                $table->unique(['user_id', 'alert_key']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tracker_alert_states');
    }
};

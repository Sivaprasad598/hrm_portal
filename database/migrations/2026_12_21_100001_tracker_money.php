<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Project money additions (app-modules/WorkSchedule, 2026-12-14):
 *   tracker_bill_milestones  what the client is billed and when: a share of the contract, tied to an Epic (ready to bill
 *                            when the Epic is delivered) or marked delivered by hand; the invoice raised for it
 *   tracker_cost_rates       an hourly rate for a person (contractor, freelancer) that replaces the salary-based cost
 *   project_tracker_settings margin_alert (alert below this % margin at completion; null = off), ot_cost (count paid overtime)
 * Idempotent; down() drops them.
 */
return new class extends Migration {

    public function up(): void
    {
        if (!Schema::hasTable('tracker_bill_milestones')) {
            Schema::create('tracker_bill_milestones', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('company_id')->index();
                $table->unsignedInteger('project_id')->index();
                $table->unsignedInteger('epic_id')->nullable();
                $table->string('name', 191);
                $table->decimal('amount', 14, 2)->default(0);
                $table->date('due_on')->nullable();
                $table->timestamp('delivered_at')->nullable();
                $table->unsignedInteger('invoice_id')->nullable()->index();
                $table->unsignedInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('tracker_cost_rates')) {
            Schema::create('tracker_cost_rates', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('company_id')->index();
                $table->unsignedInteger('user_id')->index();
                $table->decimal('hourly_rate', 10, 2);
                $table->date('from_date');
                $table->date('to_date')->nullable();
                $table->string('note', 191)->nullable();
                $table->unsignedInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('project_tracker_settings')) {
            Schema::table('project_tracker_settings', function (Blueprint $table) {
                if (!Schema::hasColumn('project_tracker_settings', 'margin_alert')) {
                    $table->decimal('margin_alert', 5, 1)->nullable()->default(10);
                }
                if (!Schema::hasColumn('project_tracker_settings', 'ot_cost')) {
                    $table->boolean('ot_cost')->default(true);
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tracker_bill_milestones');
        Schema::dropIfExists('tracker_cost_rates');
        foreach (['margin_alert', 'ot_cost'] as $column) {
            if (Schema::hasColumn('project_tracker_settings', $column)) {
                Schema::table('project_tracker_settings', fn (Blueprint $t) => $t->dropColumn($column));
            }
        }
    }
};

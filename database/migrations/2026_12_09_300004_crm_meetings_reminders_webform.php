<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CRM additions taken from the remote module branches (rule 2026-12-09):
 *
 *   crm_meetings       meetings on a lead / account (from hrms-portal-crm-meetings: customer_meetings - mode, link,
 *                      attendees, 15-minute reminder, result, follow-up)
 *   crm_notices_sent   which reminder went to whom, so the scheduled reminders (crm:reminders, from the leads branch's
 *                      send-auto-followup-reminder) never repeat themselves
 *   crm_settings       the website enquiry form (from the leads branch's lead custom form): off until a Sales Manager
 *                      switches it on; its secret link key
 *   sidebar            Sales -> Meetings
 *
 * Safe to run more than once.
 */
return new class extends Migration {

    public function up(): void
    {
        if (!Schema::hasTable('crm_meetings')) {
            Schema::create('crm_meetings', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->string('subject_type', 30);
                $t->unsignedBigInteger('subject_id');
                $t->unsignedInteger('client_id')->nullable()->index();
                $t->string('title', 191);
                $t->string('purpose', 60)->nullable();
                $t->string('mode', 10)->default('online');          // online / offline
                $t->dateTime('starts_at')->index();
                $t->dateTime('ends_at');
                $t->string('location', 255)->nullable();
                $t->string('meeting_link', 500)->nullable();
                $t->text('attendee_ids')->nullable();               // json: staff invited
                $t->string('client_attendees', 255)->nullable();    // who from the client side
                $t->text('agenda')->nullable();
                $t->string('status', 20)->default('planned');      // planned / done / cancelled
                $t->string('outcome', 30)->nullable();
                $t->text('result_notes')->nullable();
                $t->string('cancel_reason', 255)->nullable();
                $t->dateTime('reminder_sent_at')->nullable();
                $t->unsignedBigInteger('activity_id')->nullable();  // the activity logged with the result
                $t->unsignedInteger('organiser_id')->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['subject_type', 'subject_id']);
            });
        }

        if (!Schema::hasTable('crm_notices_sent')) {
            Schema::create('crm_notices_sent', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('user_id');
                $t->string('kind', 40);
                $t->string('ref', 60);
                $t->date('day');
                $t->timestamp('created_at')->nullable();
                $t->unique(['user_id', 'kind', 'ref', 'day']);
            });
        }

        foreach (DB::table('companies')->pluck('id') as $companyId) {
            foreach (['webform.enabled' => '0', 'webform.key' => \Illuminate\Support\Str::random(32), 'webform.owner_id' => '',
                'webform.title' => 'Tell us about your project', 'meeting.reminder_minutes' => '15'] as $key => $value) {
                DB::table('crm_settings')->insertOrIgnore(['company_id' => $companyId, 'key' => $key, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
            }

            DB::table('crm_options')->insertOrIgnore(array_map(fn ($p, $i) => [
                'company_id' => $companyId, 'list' => 'meeting_purpose', 'value' => \Illuminate\Support\Str::slug($p, '_'), 'label' => $p, 'sort_order' => $i + 1,
                'is_active' => 1, 'is_system' => 0, 'created_at' => now(), 'updated_at' => now(),
            ], $purposes = ['Introduction', 'Discovery', 'Requirement discussion', 'Technical review', 'Proposal walkthrough', 'Negotiation', 'Account review', 'Other'], array_keys($purposes)));
        }

        $sales = DB::table('sidebar_menus')->where('slug', 'sales')->whereNull('parent_id')->first();

        if ($sales && !DB::table('sidebar_menus')->where('slug', 'crm-meetings-index')->exists()) {
            $menuId = DB::table('sidebar_menus')->insertGetId([
                'company_id' => $sales->company_id, 'parent_id' => $sales->id, 'name' => 'Meetings', 'slug' => 'crm-meetings-index',
                'route' => 'crm.meetings.index', 'level' => 1, 'sort_order' => 30, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);

            foreach (DB::table('roles')->whereIn('name', ['admin', 'manager_admin', 'ceo', 'vice_president', 'bd_master', 'bd_sales'])->pluck('id') as $roleId) {
                DB::table('role_menus')->insertOrIgnore(['role_id' => $roleId, 'menu_id' => $menuId, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        if (method_exists(\App\Models\User::class, 'forgetAllMenuCaches')) {
            \App\Models\User::forgetAllMenuCaches();
        }
    }

    public function down(): void
    {
        $ids = DB::table('sidebar_menus')->where('slug', 'crm-meetings-index')->pluck('id');
        DB::table('role_menus')->whereIn('menu_id', $ids)->delete();
        DB::table('sidebar_menus')->whereIn('id', $ids)->delete();
        DB::table('crm_settings')->where('key', 'like', 'webform.%')->orWhere('key', 'meeting.reminder_minutes')->delete();
        DB::table('crm_options')->where('list', 'meeting_purpose')->delete();
        Schema::dropIfExists('crm_notices_sent');
        Schema::dropIfExists('crm_meetings');
    }
};

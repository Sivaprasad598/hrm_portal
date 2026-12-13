<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CRM AI, phases 2 and 3 (2026-12-13): the AI desk.
 *  - crm_ai_suggestions: tonight's suggested next step per open lead / deal, and deals at risk (accept / change / dismiss)
 *  - crm_ai_inbox: enquiry e-mails read from the sales mailbox, with what was found in them, waiting to become leads
 *  - crm_ai_actions: changes Arowana Assist prepared, waiting for the person's Confirm
 *  - crm_ai_reviews: the monthly sales review (figures + the written summary), company-wide (owner 0) and per person
 *  - Sales -> AI desk menu (by role, like Tenders).
 * Idempotent: every step checks first.
 */
return new class extends Migration {
    private const ROUTE = 'crm-ai.desk';

    private const ROLES = ['admin', 'manager_admin', 'ceo', 'vice_president', 'cfo', 'bd_master', 'bd_sales', 'bd_sdr'];

    public function up(): void
    {
        if (!Schema::hasTable('crm_ai_suggestions')) {
            Schema::create('crm_ai_suggestions', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->unsignedInteger('user_id')->nullable()->index();          // who it is for (the owner)
                $t->string('subject_type', 20);                               // lead / opportunity
                $t->unsignedBigInteger('subject_id');
                $t->string('kind', 20);                                       // next_step / risk
                $t->string('text', 255);                                      // the suggested next step, or the risk headline
                $t->date('due_date')->nullable();
                $t->string('reason', 1000)->nullable();                       // why (risk reasons joined by "; ")
                $t->unsignedTinyInteger('score')->nullable();                 // risk 0-100
                $t->string('mode', 10)->default('basic');                     // ai / basic
                $t->string('status', 12)->default('open')->index();           // open / done / dismissed
                $t->date('for_date');
                $t->unsignedInteger('handled_by')->nullable();
                $t->timestamp('handled_at')->nullable();
                $t->timestamps();
                $t->unique(['subject_type', 'subject_id', 'kind', 'for_date'], 'crm_ai_sugg_unique');
            });
        }

        if (!Schema::hasTable('crm_ai_inbox')) {
            Schema::create('crm_ai_inbox', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->string('message_id', 191);
                $t->string('from_email', 191)->nullable();
                $t->string('from_name', 191)->nullable();
                $t->string('subject', 255)->nullable();
                $t->mediumText('body')->nullable();
                $t->timestamp('received_at')->nullable();
                $t->text('fields')->nullable();                               // JSON: the lead form fields found
                $t->string('mode', 10)->default('basic');
                $t->string('status', 12)->default('new')->index();            // new / lead / ignored / duplicate
                $t->unsignedBigInteger('lead_id')->nullable();
                $t->unsignedInteger('handled_by')->nullable();
                $t->timestamp('handled_at')->nullable();
                $t->timestamps();
                $t->unique(['company_id', 'message_id']);
            });
        }

        if (!Schema::hasTable('crm_ai_actions')) {
            Schema::create('crm_ai_actions', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->unsignedInteger('user_id')->index();
                $t->string('kind', 30);                                       // next_step / log_note / reassign
                $t->string('subject_type', 20);
                $t->unsignedBigInteger('subject_id');
                $t->text('payload');
                $t->string('summary', 500);
                $t->string('status', 12)->default('pending');                 // pending / done / cancelled
                $t->string('result', 500)->nullable();
                $t->timestamp('done_at')->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('crm_ai_reviews')) {
            Schema::create('crm_ai_reviews', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->char('month', 7);                                         // 2026-11
                $t->unsignedInteger('owner_id')->default(0);                  // 0 = the whole company
                $t->mediumText('data');                                       // JSON figures
                $t->text('summary')->nullable();                              // JSON: headline, went_well, watch, actions
                $t->string('mode', 10)->default('basic');
                $t->string('locale', 5)->default('en');
                $t->timestamps();
                $t->unique(['company_id', 'month', 'owner_id', 'locale']);
            });
        }

        $this->menu();
    }

    private function menu(): void
    {
        if (!Schema::hasTable('sidebar_menus') || !Schema::hasTable('role_menus')) {
            return;
        }

        foreach (DB::table('sidebar_menus')->whereNull('parent_id')->where('slug', 'sales')->get() as $sales) {
            $id = DB::table('sidebar_menus')->where('route', self::ROUTE)->where('company_id', $sales->company_id)->value('id')
                ?: DB::table('sidebar_menus')->insertGetId([
                    'company_id' => $sales->company_id, 'parent_id' => $sales->id, 'name' => 'AI desk', 'slug' => 'crm-ai-desk',
                    'route' => self::ROUTE, 'icon' => null, 'level' => 1, 'sort_order' => 12, 'is_active' => 1,
                    'created_at' => now(), 'updated_at' => now(),
                ]);

            $roles = DB::table('roles')->whereIn('name', self::ROLES)
                ->when($sales->company_id, fn ($q) => $q->where('company_id', $sales->company_id))->pluck('id');

            foreach ($roles as $roleId) {
                foreach ([$sales->id, $id] as $menuId) {
                    if (!DB::table('role_menus')->where('role_id', $roleId)->where('menu_id', $menuId)->exists()) {
                        DB::table('role_menus')->insert(['role_id' => $roleId, 'menu_id' => $menuId, 'created_at' => now(), 'updated_at' => now()]);
                    }
                }
            }
        }

        if (method_exists(\App\Models\User::class, 'forgetAllMenuCaches')) {
            \App\Models\User::forgetAllMenuCaches();
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sidebar_menus')) {
            $ids = DB::table('sidebar_menus')->where('route', self::ROUTE)->pluck('id');
            DB::table('role_menus')->whereIn('menu_id', $ids)->delete();
            DB::table('sidebar_menus')->whereIn('id', $ids)->delete();
        }

        Schema::dropIfExists('crm_ai_reviews');
        Schema::dropIfExists('crm_ai_actions');
        Schema::dropIfExists('crm_ai_inbox');
        Schema::dropIfExists('crm_ai_suggestions');
    }
};

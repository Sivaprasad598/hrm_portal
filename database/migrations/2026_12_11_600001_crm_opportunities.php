<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CRM phase 4: Opportunities, technical review and Quotes (docs/crm/CRM_BUILD_SPEC.md 6.3 / 6.4, ARO-CRM-SRS-001 5.1-5.4,
 * 5.16-5.18 AC-5.10 - AC-5.12).
 *
 *   crm_opportunities         one row per opportunity: account, contacts, line, stage, value, probability, dates, outcome
 *   crm_opportunity_answers   the requirement answers (copied from the lead, editable)
 *   crm_opportunity_progress  each stage change (from, to, note, who, when)
 *   crm_technical_reviews     the Solve review: outcome, man-hours, risks, assumptions ... (one per opportunity, latest counts)
 *   crm_quotes                each quote version (QT-26-0042-v2): money, tax split, cost / margin, terms, status, approval
 *   crm_quote_lines           its line items
 *
 * Lists: opportunity types, opportunity loss reasons, delivery terms. Settings: stage probabilities, stale-deal days,
 * quote validity / reminder days, the technical reviewer per service line. Permissions: view / add / edit opportunities,
 * view_crm_margins (cost and margin). Sidebar: Sales -> Pipeline, Sales -> Quotes (by role).
 * Leads converted and tenders awarded before this phase stay "opportunity pending" until made from their panel.
 * Safe to run more than once.
 */
return new class extends Migration {

    private const ALL = 4;
    private const OWNED = 2;
    private const NONE = 5;

    private const PERMISSIONS = [
        'view_crm_opportunities' => ['View Opportunities & Quotes', 'See opportunities and their quotes (their own, or all).', '{"all":4, "owned":2, "none":5}',
            ['admin' => self::ALL, 'manager_admin' => self::ALL, 'ceo' => self::ALL, 'vice_president' => self::ALL, 'bd_master' => self::ALL, 'cfo' => self::ALL,
                'bd_sales' => self::OWNED, 'bd_sdr' => self::OWNED]],
        'add_crm_opportunities' => ['Add Opportunities', 'Create opportunities (also made by converting a lead or awarding a tender).', '{"all":4, "none":5}',
            ['admin' => self::ALL, 'manager_admin' => self::ALL, 'bd_master' => self::ALL, 'bd_sales' => self::ALL]],
        'edit_crm_opportunities' => ['Edit Opportunities & Quotes', 'Change opportunities, move stages, prepare quotes.', '{"all":4, "owned":2, "none":5}',
            ['admin' => self::ALL, 'manager_admin' => self::ALL, 'bd_master' => self::ALL, 'bd_sales' => self::OWNED]],
        'view_crm_margins' => ['See cost & margin', 'Quote cost, margin % and the internal estimate.', '{"all":4, "none":5}',
            ['admin' => self::ALL, 'manager_admin' => self::ALL, 'ceo' => self::ALL, 'vice_president' => self::ALL, 'bd_master' => self::ALL, 'cfo' => self::ALL]],
    ];

    public function up(): void
    {
        if (!Schema::hasTable('crm_opportunities')) {
            Schema::create('crm_opportunities', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->string('number', 20);
                $t->string('name', 255);
                $t->text('description')->nullable();
                $t->string('location', 191)->nullable();
                $t->unsignedInteger('client_id')->nullable()->index();          // the account
                $t->unsignedBigInteger('contact_id')->nullable();               // primary contact (client_contacts)
                $t->unsignedBigInteger('decision_maker_id')->nullable();        // a client contact
                $t->string('other_contact_ids', 255)->nullable();               // comma list
                $t->string('service_line', 20)->nullable();
                $t->string('opp_type', 30)->default('new_business');
                $t->string('procurement_type', 30)->nullable();
                $t->unsignedBigInteger('lead_id')->nullable()->index();
                $t->unsignedBigInteger('tender_id')->nullable()->index();
                $t->unsignedBigInteger('parent_id')->nullable()->index();       // expansion / change order of
                $t->unsignedInteger('owner_id')->nullable()->index();
                $t->unsignedInteger('followup_owner_id')->nullable()->index();
                $t->unsignedInteger('reviewer_id')->nullable()->index();        // technical reviewer
                $t->string('stage', 20)->default('discover')->index();
                $t->decimal('estimated_value', 15, 2)->nullable();
                $t->char('currency', 3)->default('INR');
                $t->decimal('exchange_rate', 12, 4)->nullable();               // to INR, entered by hand (D15)
                $t->string('budget_status', 30)->nullable();
                $t->unsignedTinyInteger('probability')->default(20);
                $t->date('expected_close_date')->nullable()->index();
                $t->date('expected_start_date')->nullable();
                $t->string('next_step', 191)->nullable();
                $t->date('next_step_date')->nullable()->index();
                $t->string('competitor', 191)->nullable();
                // outcome
                $t->string('loss_reason', 40)->nullable();
                $t->string('loss_note', 500)->nullable();
                $t->date('reengage_date')->nullable();
                $t->string('award_reference', 191)->nullable();                // PO / LOA / written commitment (phase 5 adds the PO)
                $t->unsignedInteger('handoff_owner_id')->nullable();
                $t->dateTime('closed_at')->nullable();
                $t->boolean('pending_po')->default(false);                     // Closed Won before Purchase Orders (phase 5)
                $t->unsignedInteger('created_by')->nullable();
                $t->unsignedInteger('updated_by')->nullable();
                $t->timestamps();
                $t->softDeletes();
                $t->unique(['company_id', 'number']);
            });
        }

        if (!Schema::hasTable('crm_opportunity_answers')) {
            Schema::create('crm_opportunity_answers', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('opportunity_id')->index();
                $t->string('line', 20);
                $t->string('question', 60);
                $t->text('value')->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('crm_opportunity_progress')) {
            Schema::create('crm_opportunity_progress', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('opportunity_id')->index();
                $t->string('from_stage', 20)->nullable();
                $t->string('to_stage', 20);
                $t->string('note', 500)->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamp('created_at')->nullable();
            });
        }

        if (!Schema::hasTable('crm_technical_reviews')) {
            Schema::create('crm_technical_reviews', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->unsignedBigInteger('opportunity_id')->index();
                $t->unsignedInteger('reviewer_id')->nullable()->index();
                $t->string('status', 20)->default('pending');                  // pending / done
                $t->string('outcome', 20)->nullable();                         // feasible / conditional / not_feasible
                $t->text('scope')->nullable();                                 // scope and deliverables
                $t->text('input_data')->nullable();                            // input data received
                $t->string('accuracy', 255)->nullable();                       // accuracy / LOD / level of detail
                $t->string('software', 191)->nullable();                       // software and version
                $t->text('line_notes')->nullable();                            // Tekla loads / Revit BEP / GIS data security
                $t->decimal('man_hours', 10, 1)->nullable();
                $t->string('capacity', 500)->nullable();                       // team capacity
                $t->boolean('outsourcing')->default(false);
                $t->string('outsourcing_note', 500)->nullable();
                $t->text('risks')->nullable();
                $t->text('assumptions')->nullable();
                $t->text('conditions')->nullable();                            // when feasible with conditions
                $t->dateTime('reviewed_at')->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('crm_quotes')) {
            Schema::create('crm_quotes', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->unsignedBigInteger('opportunity_id')->index();
                $t->string('base_number', 20);                                 // QT-26-0042
                $t->unsignedSmallInteger('version')->default(1);
                $t->string('number', 30);                                      // QT-26-0042-v2
                $t->boolean('is_latest')->default(true);
                $t->string('revision_reason', 1000)->nullable();
                $t->unsignedInteger('prepared_by')->nullable();
                $t->string('status', 20)->default('draft')->index();
                $t->char('currency', 3)->default('INR');
                $t->decimal('exchange_rate', 12, 4)->nullable();
                $t->decimal('sub_total', 15, 2)->default(0);                    // sum of lines
                $t->decimal('discount_pct', 5, 2)->default(0);
                $t->decimal('discount_amount', 15, 2)->default(0);
                $t->decimal('value', 15, 2)->default(0);                        // before tax
                $t->decimal('tax_pct', 5, 2)->default(18);
                $t->boolean('export_lut')->default(false);
                $t->string('lut_reference', 120)->nullable();
                $t->string('place_of_supply', 2)->nullable();
                $t->string('supply_type', 10)->nullable();                     // intra / inter / export
                $t->decimal('cgst', 15, 2)->default(0);
                $t->decimal('sgst', 15, 2)->default(0);
                $t->decimal('igst', 15, 2)->default(0);
                $t->decimal('tax_amount', 15, 2)->default(0);
                $t->decimal('total', 15, 2)->default(0);
                $t->decimal('cost_internal', 15, 2)->nullable();
                $t->decimal('cost_outsource', 15, 2)->nullable();
                $t->decimal('margin_pct', 7, 2)->nullable();
                $t->date('validity_date')->nullable()->index();
                $t->string('payment_terms', 40)->nullable();
                $t->string('delivery_terms', 500)->nullable();
                $t->text('intro')->nullable();
                $t->text('notes')->nullable();
                $t->string('approval_reasons', 500)->nullable();               // why it needed approval
                $t->unsignedInteger('approved_by')->nullable();
                $t->dateTime('approved_at')->nullable();
                $t->string('approval_comments', 1000)->nullable();
                $t->date('sent_at')->nullable();
                $t->date('decision_date')->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->unsignedInteger('updated_by')->nullable();
                $t->timestamps();
                $t->softDeletes();
                $t->unique(['company_id', 'number']);
            });
        }

        if (!Schema::hasTable('crm_quote_lines')) {
            Schema::create('crm_quote_lines', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('quote_id')->index();
                $t->unsignedSmallInteger('sort_order')->default(0);
                $t->string('service', 191);
                $t->text('description')->nullable();
                $t->string('sac', 20)->nullable();
                $t->string('unit', 30)->nullable();
                $t->decimal('qty', 12, 3)->default(1);
                $t->decimal('rate', 15, 2)->default(0);
                $t->decimal('amount', 15, 2)->default(0);
            });
        }

        foreach (DB::table('companies')->pluck('id') as $companyId) {
            $this->options((int) $companyId);
            $settings = ['stage.discover' => '20', 'stage.solve' => '40', 'stage.propose' => '60', 'stage.negotiate' => '80',
                'opportunity.stale_days' => '14', 'quote.validity_days' => '30', 'quote.reminder_days' => '5', 'quote.sac' => '998313',
                'quote.margin_to_preparer' => '0'];

            foreach ($settings as $key => $value) {
                DB::table('crm_settings')->insertOrIgnore(['company_id' => $companyId, 'key' => $key, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        $this->permissions();
        $this->sidebar();

        if (method_exists(\App\Models\User::class, 'forgetAllMenuCaches')) {
            \App\Models\User::forgetAllMenuCaches();
        }
    }

    private function options(int $companyId): void
    {
        $lists = [
            'opportunity_type' => ['new_business' => 'New business', 'repeat' => 'Repeat', 'expansion' => 'Expansion (upsell / cross-sell)', 'change_order' => 'Change order', 'tender' => 'Tender'],
            'opportunity_loss_reason' => ['price' => 'Price', 'budget' => 'Budget', 'scope' => 'Scope', 'timeline' => 'Timeline', 'lost_to_competitor' => 'Lost to competitor',
                'no_requirement' => 'No requirement', 'no_decision' => 'No decision', 'client_cancelled' => 'Client cancelled', 'disqualified' => 'Disqualified'],
            'delivery_terms' => ['phased' => 'Phased delivery as per schedule', 'single' => 'Single delivery on completion', 'milestone' => 'Per milestone submissions'],
        ];

        foreach ($lists as $list => $items) {
            $i = 0;

            foreach ($items as $value => $label) {
                DB::table('crm_options')->insertOrIgnore([
                    'company_id' => $companyId, 'list' => $list, 'value' => $value, 'label' => $label, 'sort_order' => ++$i,
                    'is_active' => 1, 'is_system' => $list === 'opportunity_type' ? 1 : 0, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    private function permissions(): void
    {
        $moduleId = DB::table('modules')->where('module_name', 'sales')->value('id') ?: DB::table('modules')->where('module_name', 'leads')->value('id');
        $roles = DB::table('roles')->get(['id', 'name']);
        $rank = fn ($l) => [self::ALL => 3, self::OWNED => 2, self::NONE => 0][$l] ?? 0;

        foreach (self::PERMISSIONS as $name => [$label, $description, $allowed, $levels]) {
            $permissionId = DB::table('permissions')->where('name', $name)->value('id') ?: DB::table('permissions')->insertGetId([
                'name' => $name, 'display_name' => $label, 'description' => $description, 'module_id' => $moduleId,
                'is_custom' => 1, 'allowed_permissions' => $allowed, 'created_at' => now(), 'updated_at' => now(),
            ]);

            foreach ($roles as $role) {
                DB::table('permission_role')->insertOrIgnore(['role_id' => $role->id, 'permission_id' => $permissionId,
                    'permission_type_id' => $levels[$role->name] ?? self::NONE]);
            }

            $byUser = [];

            foreach (DB::table('role_user as ru')->join('roles as r', 'r.id', '=', 'ru.role_id')->get(['ru.user_id', 'r.name']) as $row) {
                $level = $levels[$row->name] ?? self::NONE;
                $byUser[$row->user_id] = $rank($level) > $rank($byUser[$row->user_id] ?? self::NONE) ? $level : ($byUser[$row->user_id] ?? self::NONE);
            }

            $rows = DB::table('users')->pluck('id')->map(fn ($userId) => ['user_id' => $userId, 'permission_id' => $permissionId,
                'permission_type_id' => $byUser[$userId] ?? self::NONE])->all();

            foreach (array_chunk($rows, 200) as $chunk) {
                DB::table('user_permissions')->insertOrIgnore($chunk);
            }
        }
    }

    private function sidebar(): void
    {
        $sales = DB::table('sidebar_menus')->where('slug', 'sales')->whereNull('parent_id')->first();

        if (!$sales) {
            return;
        }

        $items = [
            'crm-pipeline' => ['Pipeline', 'crm.opportunities.board', 26],
            'crm-quotes' => ['Quotes', 'crm.quotes.index', 27],
        ];

        foreach ($items as $slug => [$name, $route, $sort]) {
            $menuId = DB::table('sidebar_menus')->where('slug', $slug)->value('id') ?: DB::table('sidebar_menus')->insertGetId([
                'company_id' => $sales->company_id, 'parent_id' => $sales->id, 'name' => $name, 'slug' => $slug,
                'route' => $route, 'level' => 1, 'sort_order' => $sort, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);

            foreach (DB::table('roles')->whereIn('name', ['admin', 'manager_admin', 'ceo', 'vice_president', 'cfo', 'bd_master', 'bd_sales', 'bd_sdr'])->pluck('id') as $roleId) {
                foreach ([$sales->id, $menuId] as $id) {
                    DB::table('role_menus')->insertOrIgnore(['role_id' => $roleId, 'menu_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        }
    }

    public function down(): void
    {
        $menuIds = DB::table('sidebar_menus')->whereIn('slug', ['crm-pipeline', 'crm-quotes'])->pluck('id');
        DB::table('role_menus')->whereIn('menu_id', $menuIds)->delete();
        DB::table('sidebar_menus')->whereIn('id', $menuIds)->delete();

        foreach (array_keys(self::PERMISSIONS) as $name) {
            if ($id = DB::table('permissions')->where('name', $name)->value('id')) {
                DB::table('user_permissions')->where('permission_id', $id)->delete();
                DB::table('permission_role')->where('permission_id', $id)->delete();
                DB::table('permissions')->where('id', $id)->delete();
            }
        }

        DB::table('crm_options')->whereIn('list', ['opportunity_type', 'opportunity_loss_reason', 'delivery_terms'])->delete();

        foreach (['crm_quote_lines', 'crm_quotes', 'crm_technical_reviews', 'crm_opportunity_progress', 'crm_opportunity_answers', 'crm_opportunities'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

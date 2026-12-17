<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Project delivery (ARO-CRM-SRS-001 5.6, 5.8 - 5.10, 5.15): the CRM side of a project gets its delivery fields, and
 * change orders, the submissions log and the client's feedback get their tables.
 *
 * Lists: office locations, software versions, environments / standards. Permissions: view / edit projects, approve change
 * orders. Sidebar: Sales -> Project Delivery. Safe to run more than once.
 */
return new class extends Migration {

    private const ALL = 4;
    private const OWNED = 2;
    private const NONE = 5;

    private const PERMISSIONS = [
        'view_crm_projects' => ['View Project Delivery', 'See the project register (their own projects, or all).', '{"all":4, "owned":2, "none":5}',
            ['admin' => 4, 'manager_admin' => 4, 'ceo' => 4, 'vice_president' => 4, 'cfo' => 4, 'bd_master' => 4, 'manager' => 4, 'bd_sales' => 2, 'team_lead' => 2]],
        'edit_crm_projects' => ['Edit Project Delivery', 'Change status, dates, submissions and change orders (their own projects, or all).', '{"all":4, "owned":2, "none":5}',
            ['admin' => 4, 'manager_admin' => 4, 'bd_master' => 4, 'manager' => 4, 'team_lead' => 2]],
        'approve_crm_change_orders' => ['Approve change orders', 'Approve a change order before it goes to the client.', '{"all":4, "none":5}',
            ['admin' => 4, 'manager_admin' => 4, 'ceo' => 4, 'vice_president' => 4, 'bd_master' => 4]],
    ];

    public function up(): void
    {
        if (!Schema::hasTable('crm_project_details')) {
            return;   // Purchase Orders are not here
        }

        $add = function (string $table, array $columns) {
            $new = array_filter($columns, fn ($name) => !Schema::hasColumn($table, $name), ARRAY_FILTER_USE_KEY);
            if ($new) {
                Schema::table($table, function (Blueprint $t) use ($new) {
                    foreach ($new as $name => $make) {
                        $make($t, $name);
                    }
                });
            }
        };

        $date = fn (Blueprint $t, $n) => $t->date($n)->nullable();
        $note = fn (Blueprint $t, $n) => $t->string($n, 1000)->nullable();
        $short = fn (Blueprint $t, $n) => $t->string($n, 60)->nullable();
        $add('crm_project_details', [
            'currency' => fn (Blueprint $t, $n) => $t->char($n, 3)->nullable(),                        // of the awarded amount
            'exchange_rate' => fn (Blueprint $t, $n) => $t->decimal($n, 12, 4)->nullable(),            // INR for one unit
            'sub_status' => $short,                                                                    // modelling / ifa / client_comments / ifc_final
            'software_version' => $short, 'environment' => $short, 'office' => $short,
            'security_level' => fn (Blueprint $t, $n) => $t->string($n, 20)->nullable(),               // public / internal / confidential / restricted
            'outsourced' => fn (Blueprint $t, $n) => $t->boolean($n)->default(false),
            'vendor' => fn (Blueprint $t, $n) => $t->string($n, 191)->nullable(),
            'outsource_cost' => fn (Blueprint $t, $n) => $t->decimal($n, 15, 2)->nullable(),           // INR
            'per_client' => fn (Blueprint $t, $n) => $t->boolean($n)->default(false),                  // no scheduled date: as the client asks
            'actual_start' => $date, 'latest_submission' => $date, 'delivery_date' => $date, 'completion_date' => $date,
            'delay_reason' => $note, 'hold_reason' => $note, 'resume_date' => $date, 'cancel_reason' => $note,
            'billable_to_date' => fn (Blueprint $t, $n) => $t->decimal($n, 15, 2)->nullable(),         // recorded when cancelled
            'closed_at' => fn (Blueprint $t, $n) => $t->dateTime($n)->nullable(),
            'remarks' => fn (Blueprint $t, $n) => $t->text($n)->nullable(),
            'quote_ref' => fn (Blueprint $t, $n) => $t->string($n, 120)->nullable(),                   // of a project from the old register
            'po_ref' => fn (Blueprint $t, $n) => $t->string($n, 120)->nullable(),
            'to_complete' => fn (Blueprint $t, $n) => $t->string($n, 255)->nullable(),                 // what the old register did not have
        ]);
        $add('crm_po_milestones', ['reached_at' => fn (Blueprint $t, $n) => $t->dateTime($n)->nullable()]);

        // the project's currency and rate: from its PO
        DB::table('crm_project_details as d')->join('crm_purchase_orders as p', 'p.id', '=', 'd.po_id')->whereNull('d.currency')
            ->update(['d.currency' => DB::raw('p.currency'), 'd.exchange_rate' => DB::raw('p.exchange_rate')]);

        if (!Schema::hasTable('crm_change_orders')) {
            Schema::create('crm_change_orders', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->unsignedInteger('project_id')->index();
                $t->unsignedSmallInteger('seq');
                $t->string('number', 60);                                       // ARO-TK26-487-COR-01
                $t->string('change_type', 20);                                  // scope / cost / timeline / technical
                $t->text('description');
                $t->unsignedBigInteger('requested_contact_id')->nullable();     // by the client's contact ...
                $t->unsignedInteger('requested_user_id')->nullable();           // ... or one of us
                $t->date('requested_date');
                $t->decimal('amount', 15, 2)->default(0);                       // + or -, before tax
                $t->char('currency', 3)->default('INR');
                $t->integer('schedule_days')->default(0);
                $t->decimal('revised_value', 15, 2)->nullable();                // the contract value after it (set at approval)
                $t->date('revised_date')->nullable();
                $t->unsignedInteger('approver_id')->nullable();
                $t->date('internal_date')->nullable();
                $t->date('sent_date')->nullable();
                $t->date('client_date')->nullable();
                $t->unsignedBigInteger('document_id')->nullable();              // crm_files: the approved document
                $t->string('status', 20)->default('draft')->index();            // draft / internal / submitted / approved / rejected
                $t->string('reject_reason', 1000)->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->unsignedInteger('updated_by')->nullable();
                $t->timestamps();
                $t->softDeletes();
                $t->unique(['project_id', 'seq']);
            });
        }

        if (!Schema::hasTable('crm_submissions')) {
            Schema::create('crm_submissions', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->unsignedInteger('project_id')->index();
                $t->string('type', 20);                                         // model_review / ifa / ifc / revision / final / as_built
                $t->string('revision', 20)->nullable();
                $t->date('submitted_on');
                $t->string('transmittal', 500)->nullable();                     // a link or a transmittal number
                $t->json('file_ids')->nullable();
                $t->string('note', 1000)->nullable();
                $t->string('response', 20)->nullable();                         // approved / comments / rejected
                $t->date('response_date')->nullable();
                $t->string('response_note', 1000)->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->softDeletes();
            });
        }

        if (!Schema::hasTable('crm_project_feedback')) {
            Schema::create('crm_project_feedback', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->unsignedInteger('project_id')->unique();
                $t->string('token', 64)->unique();                              // the client's page
                $t->unsignedTinyInteger('rating')->nullable();                  // 1 - 5
                $t->text('comments')->nullable();
                $t->string('given_by', 120)->nullable();
                $t->dateTime('given_at')->nullable();
                $t->unsignedInteger('recorded_by')->nullable();                 // empty: the client filled it in
                $t->timestamps();
            });
        }

        $this->lists();
        $this->permissions();
        $this->sidebar();

        if (method_exists(\App\Models\User::class, 'forgetAllMenuCaches')) {
            \App\Models\User::forgetAllMenuCaches();
        }
    }

    private function lists(): void
    {
        $lists = [
            'office_location' => ['vizag' => 'Vizag', 'remote' => 'Remote', 'client_site' => 'Client site'],
            'software_version' => ['tekla_2022' => 'Tekla Structures 2022', 'tekla_2023' => 'Tekla Structures 2023', 'tekla_2024' => 'Tekla Structures 2024',
                'tekla_2025' => 'Tekla Structures 2025', 'tekla_2026' => 'Tekla Structures 2026', 'revit_2022' => 'Revit 2022', 'revit_2023' => 'Revit 2023', 'revit_2024' => 'Revit 2024',
                'revit_2025' => 'Revit 2025', 'revit_2026' => 'Revit 2026', 'arcgis_pro' => 'ArcGIS Pro', 'arcgis_desktop' => 'ArcGIS Desktop', 'qgis' => 'QGIS',
                'global_mapper' => 'Global Mapper', 'autocad_map' => 'AutoCAD Map 3D'],
            'environment_standard' => ['default' => 'Default', 'uk' => 'UK', 'australasia' => 'Australasia', 'us' => 'US', 'india' => 'India', 'iso_19650' => 'ISO 19650', 'other' => 'Other'],
        ];

        foreach (DB::table('companies')->pluck('id') as $companyId) {
            foreach ($lists as $list => $items) {
                $i = 0;
                foreach ($items as $value => $label) {
                    DB::table('crm_options')->insertOrIgnore(['company_id' => $companyId, 'list' => $list, 'value' => $value, 'label' => $label,
                        'sort_order' => ++$i, 'is_active' => 1, 'is_system' => 0, 'created_at' => now(), 'updated_at' => now()]);
                }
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

        $menuId = DB::table('sidebar_menus')->where('slug', 'crm-delivery')->value('id') ?: DB::table('sidebar_menus')->insertGetId([
            'company_id' => $sales->company_id, 'parent_id' => $sales->id, 'name' => 'Project Delivery', 'slug' => 'crm-delivery',
            'route' => 'crm.delivery.index', 'level' => 1, 'sort_order' => 29, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach (DB::table('roles')->whereIn('name', ['admin', 'manager_admin', 'ceo', 'vice_president', 'cfo', 'bd_master', 'bd_sales', 'manager', 'team_lead'])->pluck('id') as $roleId) {
            foreach ([$sales->id, $menuId] as $id) {
                DB::table('role_menus')->insertOrIgnore(['role_id' => $roleId, 'menu_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        $menuIds = DB::table('sidebar_menus')->where('slug', 'crm-delivery')->pluck('id');
        DB::table('role_menus')->whereIn('menu_id', $menuIds)->delete();
        DB::table('sidebar_menus')->whereIn('id', $menuIds)->delete();

        foreach (array_keys(self::PERMISSIONS) as $name) {
            if ($id = DB::table('permissions')->where('name', $name)->value('id')) {
                DB::table('user_permissions')->where('permission_id', $id)->delete();
                DB::table('permission_role')->where('permission_id', $id)->delete();
                DB::table('permissions')->where('id', $id)->delete();
            }
        }

        foreach (['crm_project_feedback', 'crm_submissions', 'crm_change_orders'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

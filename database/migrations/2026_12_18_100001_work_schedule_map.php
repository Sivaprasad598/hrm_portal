<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Project tracker phases 3 and 4 (app-modules/WorkSchedule):
 *  - tracker_baselines: a project's plan saved at a moment (dates, units, hours of every work item), to compare against;
 *  - tracker_map_layers / tracker_map_links: GeoJSON, KML or Shapefile layers on a project, their features linked to
 *    work items by one attribute, so the map shows the progress;
 *  - menu Work -> Schedule & Map, right after Project Dashboard, for the roles that have the Resource Planner.
 * Idempotent; down() removes all of it.
 */
return new class extends Migration {

    public function up(): void
    {
        if (!Schema::hasTable('tracker_baselines')) {
            Schema::create('tracker_baselines', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('company_id')->index();
                $table->unsignedInteger('project_id')->index();
                $table->string('name', 120);
                $table->longText('snapshot');                       // json: project + every epic / work item / task
                $table->unsignedInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('tracker_map_layers')) {
            Schema::create('tracker_map_layers', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('company_id')->index();
                $table->unsignedInteger('project_id')->index();
                $table->string('name', 120);
                $table->string('format', 12);                       // geojson | kml | shapefile
                $table->string('geometry', 20)->nullable();         // point | line | polygon | mixed
                $table->boolean('geographic')->default(true);       // lon / lat, else projected metres
                $table->string('crs', 191)->nullable();
                $table->longText('features');                       // json: [{g, c, p}]
                $table->unsignedInteger('feature_count')->default(0);
                $table->json('fields')->nullable();                  // attribute names
                $table->json('bbox')->nullable();
                $table->string('link_field', 100)->nullable();       // the attribute that names the work item
                $table->string('label_field', 100)->nullable();
                $table->string('color', 20)->nullable();
                $table->unsignedSmallInteger('sort')->default(0);
                $table->unsignedInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('tracker_map_links')) {
            Schema::create('tracker_map_links', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('layer_id')->index();
                $table->string('value', 191);
                $table->unsignedInteger('task_id')->index();
                $table->timestamps();
                $table->unique(['layer_id', 'value']);
            });
        }

        $this->menu();
    }

    public function down(): void
    {
        Schema::dropIfExists('tracker_map_links');
        Schema::dropIfExists('tracker_map_layers');
        Schema::dropIfExists('tracker_baselines');

        if (Schema::hasTable('sidebar_menus')) {
            $ids = DB::table('sidebar_menus')->where('route', 'work-schedule.index')->pluck('id');
            if (Schema::hasTable('role_menus')) {
                DB::table('role_menus')->whereIn('menu_id', $ids)->delete();
            }
            DB::table('sidebar_menus')->whereIn('id', $ids)->delete();
            $this->forget();
        }
    }

    /** Work -> Schedule & Map, after Project Dashboard; the same roles as the Project Dashboard. */
    private function menu(): void
    {
        if (!Schema::hasTable('sidebar_menus') || !Schema::hasTable('role_menus')) {
            return;
        }

        foreach (DB::table('sidebar_menus')->where('route', 'project-tracker.dashboard')->get() as $dash) {
            if (DB::table('sidebar_menus')->where('parent_id', $dash->parent_id)->where('route', 'work-schedule.index')->exists()) {
                continue;
            }
            DB::table('sidebar_menus')->where('parent_id', $dash->parent_id)->where('sort_order', '>', $dash->sort_order)->increment('sort_order');
            $id = DB::table('sidebar_menus')->insertGetId(array_filter([
                'company_id' => $dash->company_id, 'parent_id' => $dash->parent_id, 'name' => 'Schedule & Map', 'slug' => 'work-schedule',
                'route' => 'work-schedule.index', 'level' => $dash->level, 'sort_order' => $dash->sort_order + 1, 'is_active' => 1,
                'permission_key' => Schema::hasColumn('sidebar_menus', 'permission_key') ? $dash->permission_key : null,
                'permission_rule' => Schema::hasColumn('sidebar_menus', 'permission_rule') ? $dash->permission_rule : null,
                'created_at' => now(), 'updated_at' => now(),
            ], fn ($v) => $v !== null) + ['icon' => null]);

            // the Resource Planner's roles (the Project Dashboard also has the CFO, for its money card only)
            $planner = DB::table('sidebar_menus')->where('route', 'project-tracker.planner')->where('parent_id', $dash->parent_id)->value('id') ?? $dash->id;
            foreach (DB::table('role_menus')->where('menu_id', $planner)->pluck('role_id')->unique() as $roleId) {
                DB::table('role_menus')->insert(['role_id' => $roleId, 'menu_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        $this->forget();
    }

    private function forget(): void
    {
        if (method_exists(\App\Models\User::class, 'forgetAllMenuCaches')) {
            \App\Models\User::forgetAllMenuCaches();
        }
    }
};

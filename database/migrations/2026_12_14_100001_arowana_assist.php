<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Arowana Assist (app-modules/ArowanaAssist): the chat assistant for the leadership (asked for 2026-12-11).
 *
 *  - Dashboard -> Arowana Assist, a menu entry like any other: Settings -> Assign Menus decides which
 *    roles have it, and only people holding it see the assistant (its page and the button on the
 *    Executive Dashboard). Granted at first to the Executive Dashboard roles; the Super Admin has
 *    every entry.
 *  - arowana_assist_chats: one conversation, with the messages exactly as sent to Claude.
 *  - arowana_assist_questions: every question asked, its answer and cost (the log, and the daily limit).
 *
 * Safe to run more than once; down() takes it all out.
 */
return new class extends Migration {

    private const ROUTE = 'arowana-assist.index';
    private const ROLES = ['admin', 'manager_admin', 'ceo', 'vice_president', 'cfo'];

    public function up(): void
    {
        if (!Schema::hasTable('arowana_assist_chats')) {
            Schema::create('arowana_assist_chats', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('company_id')->nullable()->index();
                $table->unsignedInteger('user_id')->index();
                $table->string('title', 190)->nullable();
                $table->longText('messages')->nullable();
                $table->unsignedInteger('questions')->default(0);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('arowana_assist_questions')) {
            Schema::create('arowana_assist_questions', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('company_id')->nullable()->index();
                $table->unsignedInteger('user_id')->index();
                $table->unsignedBigInteger('chat_id')->nullable()->index();
                $table->text('question');
                $table->longText('answer')->nullable();
                $table->string('status', 20)->default('ok');   // ok / error
                $table->text('error')->nullable();
                $table->string('model', 60)->nullable();
                $table->string('tools', 500)->nullable();
                $table->unsignedInteger('input_tokens')->default(0);
                $table->unsignedInteger('output_tokens')->default(0);
                $table->unsignedInteger('ms')->default(0);
                $table->timestamp('created_at')->nullable()->index();
            });
        }

        if (!Schema::hasTable('sidebar_menus') || !Schema::hasTable('role_menus')) {
            return;
        }

        foreach (DB::table('sidebar_menus')->whereNull('parent_id')->where('slug', 'dashboard')->get() as $dashboard) {
            $id = DB::table('sidebar_menus')->where('route', self::ROUTE)->where('company_id', $dashboard->company_id)->value('id');

            if (!$id) {
                $row = [
                    'company_id' => $dashboard->company_id, 'parent_id' => $dashboard->id, 'name' => 'Arowana Assist',
                    'slug' => 'arowana-assist', 'route' => self::ROUTE, 'icon' => 'bi bi-chat-dots', 'level' => 1,
                    'sort_order' => (int) DB::table('sidebar_menus')->where('parent_id', $dashboard->id)->max('sort_order') + 1,
                    'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
                ];

                // no permission key: holding the entry (Assign Menus) is all it takes
                $id = DB::table('sidebar_menus')->insertGetId($row);

                $roles = DB::table('roles')->whereIn('name', self::ROLES)
                    ->when($dashboard->company_id, fn ($q) => $q->where('company_id', $dashboard->company_id))->pluck('id');

                foreach ($roles as $roleId) {
                    if (!DB::table('role_menus')->where('role_id', $roleId)->where('menu_id', $id)->exists()) {
                        DB::table('role_menus')->insert(['role_id' => $roleId, 'menu_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
                    }
                }
            }
        }

        $this->forget();
    }

    public function down(): void
    {
        if (Schema::hasTable('sidebar_menus')) {
            $ids = DB::table('sidebar_menus')->where('route', self::ROUTE)->pluck('id');
            DB::table('role_menus')->whereIn('menu_id', $ids)->delete();
            DB::table('sidebar_menus')->whereIn('id', $ids)->delete();
        }

        Schema::dropIfExists('arowana_assist_questions');
        Schema::dropIfExists('arowana_assist_chats');

        $this->forget();
    }

    private function forget(): void
    {
        if (method_exists(\App\Models\User::class, 'forgetAllMenuCaches')) {
            \App\Models\User::forgetAllMenuCaches();
        }
    }

};

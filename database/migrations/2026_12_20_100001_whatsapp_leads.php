<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * WhatsApp business cards -> CRM leads (app-modules/WhatsappLeads). Safe to run again.
 *
 *   whatsapp_settings   one row per company: the WhatsApp Cloud API number, its token and app secret (encrypted),
 *                       the webhook's secret key and verify token, the service line new leads get, reply on / off
 *   whatsapp_messages   every message the webhook receives: who sent it (matched to an employee by mobile number),
 *                       the card, what was read from it, and the lead it became (or why not)
 *
 * Also: the lead source "WhatsApp business card" for every company that has the CRM, and the menu entry
 * Sales -> WhatsApp Leads (Sales Managers: permission manage_crm_settings = all, like CRM Settings).
 */
return new class extends Migration
{
    private const ROUTE = 'whatsapp-leads.index';
    private const ROLES = ['admin', 'manager_admin', 'bd_master'];

    public function up(): void
    {
        if (!Schema::hasTable('whatsapp_settings')) {
            Schema::create('whatsapp_settings', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->unique();
                $t->boolean('enabled')->default(false);
                $t->string('phone_number_id', 60)->nullable();      // Cloud API: the number's id (not the number)
                $t->string('business_account_id', 60)->nullable();
                $t->string('display_number', 30)->nullable();       // the number people send to, for the page
                $t->text('access_token')->nullable();               // encrypted
                $t->text('app_secret')->nullable();                 // encrypted; checks each webhook call is from Meta
                $t->string('verify_token', 64)->nullable();         // Meta sends it back once when the webhook is set up
                $t->string('webhook_key', 40)->unique();            // the secret part of the webhook URL
                $t->string('api_version', 10)->default('v21.0');
                $t->string('service_line', 60)->nullable();         // new leads get this one (else the first in the list)
                $t->boolean('reply_enabled')->default(false);       // answer the employee on WhatsApp
                $t->timestamp('last_webhook_at')->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('whatsapp_messages')) {
            Schema::create('whatsapp_messages', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->string('wa_message_id', 191)->nullable();       // Meta's id: the same message is never handled twice
                $t->string('from_number', 30);
                $t->string('sender_name', 150)->nullable();         // the WhatsApp profile name
                $t->unsignedInteger('user_id')->nullable()->index(); // the employee with that mobile number
                $t->string('type', 20);                             // image / document / contacts / text / ...
                $t->string('media_id', 191)->nullable();
                $t->string('mime', 120)->nullable();
                $t->string('file_path', 255)->nullable();           // under storage/app (private)
                $t->text('body')->nullable();                       // caption or text
                $t->string('status', 20)->default('received')->index();
                $t->unsignedBigInteger('lead_id')->nullable()->index();
                $t->json('details')->nullable();                    // what was read from the card
                $t->string('note', 500)->nullable();                // why it did not become a lead
                $t->boolean('is_sample')->default(false);
                $t->timestamp('received_at')->nullable();
                $t->timestamp('processed_at')->nullable();
                $t->timestamps();
                $t->unique(['company_id', 'wa_message_id']);
            });
        }

        $this->leadSource();
        $this->menu();
    }

    private function leadSource(): void
    {
        if (!Schema::hasTable('crm_options')) {
            return;
        }

        foreach (DB::table('crm_options')->where('list', 'lead_source')->distinct()->pluck('company_id') as $cid) {
            if (DB::table('crm_options')->where(['company_id' => $cid, 'list' => 'lead_source', 'value' => 'whatsapp_card'])->exists()) {
                continue;
            }

            DB::table('crm_options')->insert([
                'company_id' => $cid, 'list' => 'lead_source', 'value' => 'whatsapp_card', 'label' => 'WhatsApp business card', 'meta' => null,
                'sort_order' => (int) DB::table('crm_options')->where(['company_id' => $cid, 'list' => 'lead_source'])->max('sort_order') + 1,
                'is_active' => 1, 'is_system' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        if (class_exists(\AppModules\Crm\Support\Options::class)) {
            \AppModules\Crm\Support\Options::forget();
        }
    }

    private function menu(): void
    {
        if (!Schema::hasTable('sidebar_menus') || !Schema::hasTable('role_menus')) {
            return;
        }

        foreach (DB::table('sidebar_menus')->whereNull('parent_id')->where('slug', 'sales')->get() as $sales) {
            if (DB::table('sidebar_menus')->where('route', self::ROUTE)->where('company_id', $sales->company_id)->exists()) {
                continue;
            }

            // just before CRM Settings (90)
            $id = DB::table('sidebar_menus')->insertGetId([
                'company_id' => $sales->company_id, 'parent_id' => $sales->id, 'name' => 'WhatsApp Leads', 'slug' => 'whatsapp-leads',
                'route' => self::ROUTE, 'icon' => null, 'level' => 1, 'sort_order' => 85, 'is_active' => 1,
                'permission_key' => 'manage_crm_settings', 'permission_rule' => 'setting_all',
                'created_at' => now(), 'updated_at' => now(),
            ]);

            $roles = DB::table('roles')->whereIn('name', self::ROLES)
                ->when($sales->company_id, fn ($q) => $q->where('company_id', $sales->company_id))->pluck('id');

            foreach ($roles as $roleId) {
                if (!DB::table('role_menus')->where('role_id', $roleId)->where('menu_id', $id)->exists()) {
                    DB::table('role_menus')->insert(['role_id' => $roleId, 'menu_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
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

        Schema::dropIfExists('whatsapp_messages');
        Schema::dropIfExists('whatsapp_settings');
    }
};

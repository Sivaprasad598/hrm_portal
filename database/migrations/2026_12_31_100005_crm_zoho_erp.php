<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Zoho CRM import (which Zoho record became which CRM record) and the ERP link's log (2026-12-17). */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('crm_zoho_links')) {
            Schema::create('crm_zoho_links', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id');
                $t->string('module', 30);
                $t->string('zoho_id', 40);
                $t->string('local_type', 30);
                $t->unsignedBigInteger('local_id');
                $t->timestamp('created_at')->nullable();
                $t->unique(['company_id', 'module', 'zoho_id']);
            });
        }
        if (!Schema::hasTable('crm_erp_log')) {
            Schema::create('crm_erp_log', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->string('direction', 3);          // out / in
                $t->string('event', 60);
                $t->string('ref', 120)->nullable();
                $t->boolean('ok')->default(false);
                $t->string('note', 500)->nullable();
                $t->timestamp('created_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_zoho_links');
        Schema::dropIfExists('crm_erp_log');
    }
};

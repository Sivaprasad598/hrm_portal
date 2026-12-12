<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM AI helpers (app-modules/CrmAi): one row per AI call - who, which helper, provider / model, tokens, ok or the
 * error - for the daily limit per person and the use shown on CRM Settings -> AI helpers. Idempotent; down() drops it.
 */
return new class extends Migration {

    public function up(): void
    {
        if (!Schema::hasTable('crm_ai_calls')) {
            Schema::create('crm_ai_calls', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('company_id')->index();
                $table->unsignedInteger('user_id')->nullable();
                $table->string('helper', 20);
                $table->string('provider', 20)->nullable();
                $table->string('model', 80)->nullable();
                $table->unsignedInteger('input_tokens')->default(0);
                $table->unsignedInteger('output_tokens')->default(0);
                $table->boolean('ok')->default(true);
                $table->string('error', 255)->nullable();
                $table->timestamp('created_at')->nullable();
                $table->index(['user_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_ai_calls');
    }
};

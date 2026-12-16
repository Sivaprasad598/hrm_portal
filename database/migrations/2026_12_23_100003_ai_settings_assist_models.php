<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Settings -> AI Settings: Arowana Assist can use another model than the AI helpers, per provider.
 * Empty = as before (Claude: AROWANA_ASSIST_MODEL or Claude Opus 5.5; OpenAI: the helpers' model).
 */
return new class extends Migration
{
    private const COLUMNS = ['openai_assist_model', 'anthropic_assist_model'];

    public function up(): void
    {
        foreach (self::COLUMNS as $column) {
            if (Schema::hasTable('ai_settings') && !Schema::hasColumn('ai_settings', $column)) {
                Schema::table('ai_settings', fn (Blueprint $t) => $t->string($column, 100)->nullable());
            }
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $column) {
            if (Schema::hasColumn('ai_settings', $column)) {
                Schema::table('ai_settings', fn (Blueprint $t) => $t->dropColumn($column));
            }
        }
    }
};

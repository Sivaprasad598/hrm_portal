<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Email settings: Microsoft 365 sending with OAuth 2.0 (client credentials, SMTP XOAUTH2).
 * Mail driver "microsoft" uses these; the values are entered in Settings -> Notification Settings -> Email.
 * Nothing is filled in here: the tenant ID, client ID and secret come from the settings page.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('smtp_settings')) {
            return;
        }

        Schema::table('smtp_settings', function (Blueprint $table) {
            if (!Schema::hasColumn('smtp_settings', 'ms_tenant_id')) {
                $table->string('ms_tenant_id', 100)->nullable()->after('mail_encryption');
            }

            if (!Schema::hasColumn('smtp_settings', 'ms_client_id')) {
                $table->string('ms_client_id', 100)->nullable()->after('ms_tenant_id');
            }

            if (!Schema::hasColumn('smtp_settings', 'ms_client_secret')) {
                $table->text('ms_client_secret')->nullable()->after('ms_client_id');   // encrypted
            }

            if (!Schema::hasColumn('smtp_settings', 'mail_oauth_scope')) {
                $table->string('mail_oauth_scope', 191)->nullable()->after('ms_client_secret');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('smtp_settings')) {
            return;
        }

        foreach (['mail_oauth_scope', 'ms_client_secret', 'ms_client_id', 'ms_tenant_id'] as $column) {
            if (Schema::hasColumn('smtp_settings', $column)) {
                Schema::table('smtp_settings', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};

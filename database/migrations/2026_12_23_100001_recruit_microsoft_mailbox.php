<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Careers mailbox on Microsoft 365 (app-modules/RecruitPlus/Services/GraphMailbox): how the mailbox is read
 * (imap = address and password, microsoft = the app registered in Microsoft Entra) and the app's details.
 * The secret is kept encrypted. Safe to run again.
 */
return new class extends Migration
{
    private const COLUMNS = ['mail_provider', 'ms_tenant_id', 'ms_client_id', 'ms_client_secret'];

    public function up(): void
    {
        if (!Schema::hasTable('recruit_settings')) {
            return;
        }

        foreach (self::COLUMNS as $col) {
            if (!Schema::hasColumn('recruit_settings', $col)) {
                Schema::table('recruit_settings', function (Blueprint $t) use ($col) {
                    match ($col) {
                        'mail_provider' => $t->string($col, 20)->default('imap'),
                        'ms_client_secret' => $t->text($col)->nullable(),
                        default => $t->string($col, 100)->nullable(),
                    };
                });
            }
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $col) {
            if (Schema::hasColumn('recruit_settings', $col)) {
                Schema::table('recruit_settings', fn (Blueprint $t) => $t->dropColumn($col));
            }
        }
    }
};

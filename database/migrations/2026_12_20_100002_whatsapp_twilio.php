<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * WhatsApp Leads: Twilio as a second way in, next to Meta's WhatsApp Cloud API. Safe to run again.
 * Testing uses the Twilio sandbox number; going live is a settings change (a Twilio sender or Meta), no code change.
 *
 *   whatsapp_settings.provider            meta / twilio
 *   whatsapp_settings.twilio_account_sid  AC...
 *   whatsapp_settings.twilio_auth_token   encrypted; checks each webhook call (X-Twilio-Signature) and signs API calls
 *   whatsapp_settings.twilio_number       the WhatsApp number Twilio sends from (the sandbox: +1 415 523 8886)
 *   whatsapp_messages.provider            which way the message came in (its media is fetched the same way)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('whatsapp_settings')) {
            Schema::table('whatsapp_settings', function (Blueprint $t) {
                if (!Schema::hasColumn('whatsapp_settings', 'provider')) {
                    $t->string('provider', 10)->default('meta')->after('enabled');
                }
                if (!Schema::hasColumn('whatsapp_settings', 'twilio_account_sid')) {
                    $t->string('twilio_account_sid', 64)->nullable()->after('app_secret');
                }
                if (!Schema::hasColumn('whatsapp_settings', 'twilio_auth_token')) {
                    $t->text('twilio_auth_token')->nullable()->after('twilio_account_sid');
                }
                if (!Schema::hasColumn('whatsapp_settings', 'twilio_number')) {
                    $t->string('twilio_number', 30)->nullable()->after('twilio_auth_token');
                }
            });
        }

        if (Schema::hasTable('whatsapp_messages') && !Schema::hasColumn('whatsapp_messages', 'provider')) {
            Schema::table('whatsapp_messages', function (Blueprint $t) {
                $t->string('provider', 10)->default('meta')->after('company_id');
            });
        }

        // Twilio media addresses are longer than Meta's media ids
        if (Schema::hasTable('whatsapp_messages') && Schema::hasColumn('whatsapp_messages', 'media_id')) {
            Schema::table('whatsapp_messages', function (Blueprint $t) {
                $t->string('media_id', 500)->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        // kept: dropping the columns would lose the saved connection
    }
};

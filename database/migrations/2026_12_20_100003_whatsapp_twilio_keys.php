<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * WhatsApp Leads, Twilio settings finished. Safe to run again.
 *
 *   twilio_api_key            SK... (optional): API calls sign in with an API key instead of the account's auth token
 *   twilio_api_secret         its secret, encrypted
 *   twilio_messaging_service  MG... (optional): replies go through a Messaging Service instead of a From number
 *   public_url                the portal's public address (live domain or a tunnel while testing); the callback URL
 *                             is built on it, and Twilio's signature is checked against it
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('whatsapp_settings')) {
            return;
        }

        Schema::table('whatsapp_settings', function (Blueprint $t) {
            if (!Schema::hasColumn('whatsapp_settings', 'twilio_api_key')) {
                $t->string('twilio_api_key', 64)->nullable()->after('twilio_number');
            }
            if (!Schema::hasColumn('whatsapp_settings', 'twilio_api_secret')) {
                $t->text('twilio_api_secret')->nullable()->after('twilio_api_key');
            }
            if (!Schema::hasColumn('whatsapp_settings', 'twilio_messaging_service')) {
                $t->string('twilio_messaging_service', 64)->nullable()->after('twilio_api_secret');
            }
            if (!Schema::hasColumn('whatsapp_settings', 'public_url')) {
                $t->string('public_url', 255)->nullable()->after('webhook_key');
            }
        });
    }

    public function down(): void
    {
        // kept: dropping the columns would lose the saved connection
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Client messages in the CRM. Everything stays off until it is switched on in the settings. Safe to run again.
 *
 *   whatsapp_chats      WhatsApp messages between the company and its clients, both ways, with their delivery status
 *   whatsapp_templates  messages WhatsApp has approved (needed when the client has not written in the last 24 hours)
 *   whatsapp_optouts    numbers that answered STOP: nothing is sent to them
 *   crm_saved_mails     client e-mails already saved on a lead / account, so none is saved twice
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('whatsapp_chats')) {
            Schema::create('whatsapp_chats', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id');
                $t->string('direction', 3);                          // in / out
                $t->string('number', 30);                            // the client's, digits with country code
                $t->string('name', 150)->nullable();
                $t->string('subject_type', 30)->nullable();          // lead / account
                $t->unsignedBigInteger('subject_id')->nullable();
                $t->unsignedInteger('client_id')->nullable();
                $t->text('body')->nullable();
                $t->unsignedBigInteger('template_id')->nullable();
                $t->string('auto_key', 120)->nullable();             // an automatic message: the same one never goes twice
                $t->string('provider', 10);
                $t->string('provider_id', 191)->nullable();
                $t->string('status', 20);                            // sending / sent / delivered / read / failed / received
                $t->string('error', 500)->nullable();
                $t->unsignedInteger('user_id')->nullable();          // who sent it; empty = automatic, or the client
                $t->timestamps();
                $t->unique(['company_id', 'provider_id']);
                $t->unique(['company_id', 'auto_key']);
                $t->index(['company_id', 'number', 'created_at']);
            });
        }

        if (!Schema::hasTable('whatsapp_templates')) {
            Schema::create('whatsapp_templates', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->string('name', 100);
                $t->text('body');                                    // as approved, with {fields} where WhatsApp has {{1}}, {{2}} ...
                $t->string('meta_name', 191)->nullable();
                $t->string('meta_language', 15)->default('en');
                $t->string('twilio_sid', 40)->nullable();
                $t->boolean('is_active')->default(true);
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('whatsapp_optouts')) {
            Schema::create('whatsapp_optouts', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id');
                $t->string('number', 30);
                $t->timestamp('created_at')->nullable();
                $t->unique(['company_id', 'number']);
            });
        }

        if (!Schema::hasTable('crm_saved_mails')) {
            Schema::create('crm_saved_mails', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id');
                $t->string('message_id', 191);
                $t->string('mailbox', 191)->nullable();
                $t->string('direction', 3);
                $t->timestamp('created_at')->nullable();
                $t->unique(['company_id', 'message_id']);
            });
        }
    }

    public function down(): void
    {
        foreach (['whatsapp_chats', 'whatsapp_templates', 'whatsapp_optouts', 'crm_saved_mails'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The link to the GST e-invoice portal (IRP, NIC API or a GSP using it): one per billing company (null = the main one). Secrets encrypted. */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('finance_irp_settings')) {
            Schema::create('finance_irp_settings', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->unsignedBigInteger('billing_entity_id')->nullable();
                $t->boolean('enabled')->default(false);
                $t->string('base_url', 191)->default('https://einv-apisandbox.nic.in');
                $t->string('client_id', 191)->nullable();
                $t->text('client_secret')->nullable();
                $t->string('username', 120)->nullable();
                $t->text('password')->nullable();
                $t->text('public_key')->nullable();
                $t->text('token')->nullable();
                $t->text('sek')->nullable();
                $t->dateTime('token_expires_at')->nullable();
                $t->string('last_error', 500)->nullable();
                $t->timestamps();
            });
        }
        if (Schema::hasTable('invoices') && !Schema::hasColumn('invoices', 'irn_cancelled_at')) {
            Schema::table('invoices', function (Blueprint $t) {
                $t->dateTime('irn_cancelled_at')->nullable();
                $t->string('irn_cancelled', 64)->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_irp_settings');
        if (Schema::hasColumn('invoices', 'irn_cancelled_at')) {
            Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn(['irn_cancelled_at', 'irn_cancelled']));
        }
    }
};
